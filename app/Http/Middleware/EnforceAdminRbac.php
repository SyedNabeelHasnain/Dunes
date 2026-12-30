<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Governance\ConfigAuditService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Central RBAC enforcement across all CMS /admin/* routes.
 * Default users with 'super_admin' pass immediately; narrower roles
 * ('seo_manager', 'editor', 'developer', 'viewer') are restricted
 * to their least-privilege domain boundaries.
 */
class EnforceAdminRbac
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if (isset($user->is_active) && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Account deactivated.'], 403);
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Your staff account has been deactivated.',
            ]);
        }

        if (is_object($user) && (! method_exists($user, 'isSuperAdmin') || $user->isSuperAdmin())) {
            return $next($request);
        }

        $path = trim($request->path(), '/');
        $isMutation = ! $request->isMethodSafe();

        // Active staff can manage their own second factor regardless of CMS editing permissions.
        if ($request->routeIs('admin.security.mfa.show', 'admin.security.mfa.enable', 'admin.security.mfa.disable')) {
            return $next($request);
        }

        // Viewer role: strict read-only and blocked from sensitive config/RBAC/firewall modules
        // (read-only POST query to admin.copilot.ask is permitted so domain-level intent RBAC evaluates cleanly).
        if ($user->normalizedRole() === 'viewer' && $isMutation && ! $request->routeIs('admin.copilot.ask')) {
            return $this->deny($request, 'Read-only Viewer accounts cannot modify CMS data or settings.');
        }

        // POST /admin/audit/run triggers sitewide scan (audit.run); GET /admin/audit/run/{id} inspects a report (audit.view).
        if ($request->is('admin/audit/run*') && $isMutation && ! $user->hasAnyPermission(['audit.run'])) {
            return $this->deny($request, 'Your role does not grant permission to launch sitewide audits.');
        }

        $rules = [
            'admin/governance/users*' => ['governance.rbac'],
            'admin/governance/approvals/*' => ['governance.approve'],
            'admin/governance/logs/*' => ['governance.audit_logs'],
            'admin/governance*' => ['governance.audit_logs', 'governance.approve', 'governance.rbac'],
            'admin/platform/webhooks*' => ['security.manage'],
            'admin/platform/api-keys*' => ['security.manage'],
            'admin/platform/webhook-deliveries*' => ['security.manage'],
            'admin/copilot/send-briefing*' => ['bookings.manage', 'security.manage'],
            'admin/copilot*' => ['bookings.view', 'bookings.manage', 'crm.view', 'crm.manage', 'analytics.view', 'system_health.view', 'audit.view'],
            'admin/api/copilot*' => ['bookings.view', 'bookings.manage', 'crm.view', 'crm.manage', 'analytics.view', 'system_health.view', 'audit.view'],
            'admin/security*' => ['security.manage'],
            'admin/run-migrations*' => ['security.manage'],
            'admin/clear-cache*' => ['security.manage', 'performance.manage', 'seo.manage'],
            'admin/settings' => ['security.manage', 'seo.manage'],
            'admin/settings/seo*' => ['seo.view', 'seo.manage', 'security.manage'],
            'admin/settings/privacy*' => ['privacy.manage'],
            'admin/settings/mail*' => ['security.manage'],
            'admin/settings/notifications*' => ['security.manage'],
            'admin/settings/translations*' => ['security.manage', 'seo.manage'],
            'admin/settings/languages*' => ['security.manage', 'seo.manage'],
            'admin/settings/currency*' => ['seo.manage', 'security.manage'],
            'admin/settings/general*' => ['security.manage', 'seo.manage'],
            'admin/settings/google*' => ['seo.manage', 'security.manage'],
            'admin/settings/gttd*' => ['seo.manage', 'security.manage'],
            'admin/settings/meta*' => ['seo.manage', 'security.manage'],
            'admin/settings/indexnow*' => ['seo.manage', 'security.manage'],
            'admin/settings/sync-currency*' => ['seo.manage', 'security.manage'],
            'admin/settings/marketing*' => ['seo.manage', 'security.manage', 'cro.manage'],
            'admin/whatsapp-settings*' => ['security.manage', 'seo.manage'],
            'admin/whatsapp-cloud/accounts*' => ['security.manage'],
            'admin/whatsapp-cloud/templates*' => $isMutation ? ['crm.manage', 'security.manage'] : ['crm.view', 'crm.manage', 'security.manage'],
            'admin/whatsapp-cloud/automations*' => $isMutation ? ['crm.manage', 'security.manage'] : ['crm.view', 'crm.manage', 'security.manage'],
            'admin/whatsapp-cloud/inbox*' => $isMutation ? ['crm.manage', 'bookings.manage'] : ['crm.view', 'crm.manage', 'bookings.view', 'bookings.manage'],
            'admin/whatsapp-cloud/send*' => ['crm.manage', 'bookings.manage'],
            'admin/whatsapp-cloud*' => ['crm.view', 'crm.manage', 'bookings.view', 'bookings.manage', 'security.manage'],
            'admin/settings/seo-templates*' => ['seo.templates', 'seo.manage'],
            'admin/settings/robots*' => ['robots.request_approval', 'robots.publish', 'seo.manage'],
            'admin/settings/keywords*' => ['seo.view', 'keywords.manage', 'seo.manage'],
            'admin/settings/redirects*' => ['redirects.manage'],
            'admin/api/redirects*' => ['redirects.manage'],
            'admin/api/visitors/quick-block*' => ['security.manage'],
            'admin/api/visitors/quick-ignore*' => ['security.manage'],
            'admin/api/visitor-journey*' => ['analytics.view', 'security.manage'],
            'admin/api/translate*' => ['content.edit', 'seo.manage'],
            'admin/api/kpis*' => ['analytics.view', 'bookings.view'],
            'admin/api/bookings-stats' => ['bookings.view', 'bookings.manage'],
            'admin/quick-payment*' => ['commerce.manage', 'security.manage'],
            'admin/bookings/*/payment-link*' => ['commerce.manage', 'bookings.manage'],
            'admin/bookings*' => $isMutation ? ['bookings.manage'] : ['bookings.view', 'bookings.manage'],
            'admin/operations*' => $isMutation ? ['bookings.manage'] : ['bookings.view', 'bookings.manage'],
            'admin/drivers*' => $isMutation ? ['bookings.manage'] : ['bookings.view', 'bookings.manage'],
            'admin/vehicles*' => $isMutation ? ['bookings.manage'] : ['bookings.view', 'bookings.manage'],
            'admin/inquiries*' => $isMutation ? ['crm.manage'] : ['crm.view', 'crm.manage'],
            'admin/whatsapp-leads*' => $isMutation ? ['crm.manage'] : ['crm.view', 'crm.manage'],
            'admin/whatsapp' => ['crm.view', 'crm.manage'],
            'admin/whatsapp/leads' => ['crm.view', 'crm.manage'],
            'admin/crm/customers*' => ['crm.view', 'crm.manage', 'bookings.view', 'bookings.manage'],
            'admin/crm/whatsapp-leads*' => ['crm.manage', 'bookings.manage'],
            'admin/crm/whatsapp-templates*' => ['crm.manage', 'bookings.manage'],
            'admin/marketing/customer-match/connections*' => ['crm.manage', 'bookings.manage'],
            'admin/marketing/customer-match/suppressions*' => ['crm.manage', 'bookings.manage', 'privacy.manage'],
            'admin/marketing/customer-match*' => ['bookings.view', 'bookings.manage', 'crm.view', 'crm.manage'],
            'admin/partners*' => $isMutation ? ['commerce.manage', 'bookings.manage'] : ['commerce.manage', 'bookings.view', 'bookings.manage', 'crm.view', 'crm.manage'],
            'admin/inventory*' => $isMutation ? ['commerce.manage', 'content.publish'] : ['commerce.manage', 'content.edit', 'bookings.view', 'bookings.manage'],
            'admin/finance*' => $isMutation ? ['commerce.manage', 'bookings.manage'] : ['commerce.manage', 'bookings.view', 'bookings.manage'],
            'admin/subscribers*' => $isMutation ? ['crm.manage'] : ['crm.view', 'crm.manage'],
            'admin/subscriber-groups*' => $isMutation ? ['crm.manage'] : ['crm.view', 'crm.manage'],
            'admin/email-templates*' => ['crm.manage', 'security.manage'],
            'admin/campaigns/*/send*' => ['crm.manage', 'content.publish', 'security.manage'],
            'admin/campaigns*' => $isMutation ? ['crm.manage'] : ['crm.view', 'crm.manage'],
            'admin/coupons*' => ['commerce.manage'],
            'admin/tiers*' => ['commerce.manage', 'content.edit'],
            'admin/addons*' => ['commerce.manage', 'content.edit'],
            'admin/tour-badges*' => $isMutation ? ['content.edit', 'content.publish', 'commerce.manage'] : ['content.edit', 'seo.view', 'commerce.manage'],
            'admin/pricing*' => ['commerce.manage'],
            'admin/reports*' => ['analytics.view', 'bookings.view'],
            'admin/cro*' => $isMutation ? ['cro.manage', 'seo.manage'] : ['cro.manage', 'analytics.view', 'seo.view'],
            'admin/tours*' => $isMutation ? ['content.edit', 'content.publish'] : ['content.edit', 'seo.view'],
            'admin/itinerary/*' => ['content.edit', 'content.publish'],
            'admin/content-items/*' => ['content.edit', 'content.publish'],
            'admin/categories/*' => ['content.edit', 'content.publish'],
            'admin/blogs*' => $isMutation ? ['content.edit', 'content.publish'] : ['content.edit', 'seo.view'],
            'admin/blog-categories*' => $isMutation ? ['content.edit', 'content.publish'] : ['content.edit', 'seo.view'],
            'admin/blog-tags*' => ['content.edit', 'content.publish'],
            'admin/wiki*' => $isMutation ? ['content.edit', 'content.publish'] : ['content.edit', 'seo.view'],
            'admin/pages*' => $isMutation ? ['content.edit', 'content.publish'] : ['content.edit', 'seo.view'],
            'admin/menus*' => ['content.edit', 'seo.manage'],
            'admin/legal-pages*' => ['privacy.manage', 'security.manage', 'content.publish'],
            'admin/faqs*' => $isMutation ? ['content.edit', 'content.publish'] : ['content.edit', 'seo.view'],
            'admin/reviews*' => $isMutation ? ['content.edit', 'content.publish'] : ['content.edit', 'seo.view', 'analytics.view'],
            'admin/video-reviews*' => $isMutation ? ['media.manage', 'content.edit'] : ['media.manage', 'content.edit', 'seo.view'],
            'admin/media*' => ['media.manage', 'content.edit'],
            'admin/backlinks*' => $isMutation ? ['seo.manage', 'keywords.manage'] : ['seo.view', 'seo.manage'],
            'admin/analytics/recordings/purge*' => ['security.manage', 'privacy.manage'],
            'admin/analytics/recordings/settings*' => ['security.manage', 'privacy.manage'],
            'admin/analytics/recordings*' => ['analytics.view', 'privacy.manage'],
            'admin/analytics/heatmaps/purge*' => ['security.manage', 'privacy.manage'],
            'admin/analytics/heatmaps/settings*' => ['security.manage', 'privacy.manage'],
            'admin/analytics*' => ['analytics.view', 'seo.view'],
            'admin/audit/page*' => ['audit.page_view', 'audit.run'],
            'admin/audit/issues*' => ['audit.manage'],
            'admin/audit/export*' => ['audit.manage', 'audit.view'],
            'admin/audit*' => ['audit.view', 'audit.run'],
            'admin/qa-simulator/run*' => ['audit.run', 'system_health.view'],
            'admin/qa-simulator/settings*' => ['security.manage', 'system_health.view'],
            'admin/qa-simulator/cleanup-all*' => ['security.manage', 'audit.manage'],
            'admin/qa-simulator/runs/*/cleanup*' => ['security.manage', 'audit.manage'],
            'admin/qa-simulator*' => ['audit.view', 'system_health.view', 'audit.run'],
            'admin/blog-automation/settings*' => ['seo.manage', 'security.manage'],
            'admin/blog-automation/toggle-master*' => ['seo.manage', 'content.publish', 'security.manage'],
            'admin/blog-automation/runs/*/approve*' => ['content.publish', 'governance.approve', 'seo.manage'],
            'admin/blog-automation/run*' => ['content.publish', 'seo.manage'],
            'admin/blog-automation*' => ['seo.view', 'seo.manage', 'content.publish'],
            'admin/editorial/*' => ['seo.item_edit', 'content.edit', 'content.publish'],
            'admin/health*' => ['system_health.view', 'performance.manage'],
            'admin/ai-visibility*' => ['ai_visibility.manage', 'seo.view'],
            'admin/seo/crawl-analytics*' => ['seo.view', 'seo.manage', 'system_health.view'],
        ];

        // Block CSV/run-sheet PII exports for viewer accounts lacking explicit bookings/crm view rights
        if ($request->is('admin/*/export*') || $request->is('admin/finance/export-csv*') || $request->is('admin/finance/bookings/*/tax-invoice*') || $request->is('admin/marketing/customer-match/export*') || $request->is('admin/marketing/customer-match/preview-csv*') || $request->is('admin/bookings/drafts/export*') || $request->is('admin/drivers/*/run-sheet*')) {
            if (! $user->hasAnyPermission(['bookings.view', 'bookings.manage', 'crm.view', 'crm.manage', 'commerce.manage', 'governance.audit_logs', 'audit.manage'])) {
                return $this->deny($request, 'Your role does not permit exporting customer PII records.');
            }
        }

        // Enforce content.publish for explicit publish / status-toggle endpoints
        if ($isMutation && ($request->is('admin/tours/*/toggle*') || $request->is('admin/blogs/*/toggle*') || $request->is('admin/pages/*/toggle*') || $request->is('admin/reviews/*/approve*') || $request->is('admin/video-reviews/*/toggle*'))) {
            if (! $user->hasAnyPermission(['content.publish', 'seo.manage'])) {
                return $this->deny($request, 'Publishing or toggling live visibility requires content.publish permission.');
            }
        }

        foreach ($rules as $pattern => $requiredPermissions) {
            $matched = $pattern === 'admin/settings'
                ? ($path === 'admin/settings')
                : $request->is($pattern);
            if ($matched) {
                if (! $user->hasAnyPermission($requiredPermissions)) {
                    return $this->deny($request, 'Your role does not grant access to this CMS capability.');
                }
                break;
            }
        }

        if ($request->is('admin/settings/update') || ($path === 'admin/settings' && $isMutation)) {
            if (! $user->hasAnyPermission(['seo.manage', 'security.manage', 'privacy.manage'])) {
                return $this->deny($request, 'Only authorized administrators or SEO/security leads may update platform settings.');
            }
        }

        return $next($request);
    }

    private function deny(Request $request, string $message): Response
    {
        try {
            $actor = $request->user();
            app(ConfigAuditService::class)->log(
                section: 'security',
                action: 'rbac_denied',
                settingKey: mb_substr(trim($request->path(), '/'), 0, 120),
                oldValue: null,
                newValue: ['method' => $request->method(), 'path' => $request->path(), 'role' => method_exists($actor, 'normalizedRole') ? $actor->normalizedRole() : 'unknown'],
                summary: "RBAC 403 denied on {$request->method()} /{$request->path()}",
                actor: $actor instanceof User ? $actor : null,
            );
        } catch (\Throwable $e) {
            Log::warning('EnforceAdminRbac security audit logging failed', ['path' => $request->path(), 'error' => $e->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        abort(403, $message);
    }
}
