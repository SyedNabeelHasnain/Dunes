<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        // Viewer role: strict read-only and blocked from sensitive config/RBAC/firewall modules.
        if ($user->normalizedRole() === 'viewer' && $isMutation) {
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
            'admin/whatsapp-settings*' => ['security.manage', 'seo.manage'],
            'admin/settings/seo-templates*' => ['seo.templates', 'seo.manage'],
            'admin/settings/robots*' => ['robots.request_approval', 'robots.publish', 'seo.manage'],
            'admin/settings/keywords*' => ['seo.view', 'keywords.manage', 'seo.manage'],
            'admin/settings/redirects*' => ['redirects.manage'],
            'admin/api/redirects*' => ['redirects.manage'],
            'admin/api/visitors/quick-block*' => ['security.manage'],
            'admin/api/visitors/quick-ignore*' => ['security.manage'],
            'admin/quick-payment*' => ['security.manage'],
            'admin/bookings/*/payment-link*' => ['security.manage'],
            'admin/campaigns/*/send*' => ['content.publish', 'security.manage'],
            'admin/analytics/recordings/purge*' => ['security.manage', 'privacy.manage'],
            'admin/analytics/recordings/settings*' => ['security.manage', 'privacy.manage'],
            'admin/analytics/heatmaps/purge*' => ['security.manage', 'privacy.manage'],
            'admin/analytics/heatmaps/settings*' => ['security.manage', 'privacy.manage'],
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
            'admin/health*' => ['system_health.view', 'performance.manage'],
            'admin/ai-visibility*' => ['ai_visibility.manage', 'seo.view'],
            'admin/seo/crawl-analytics*' => ['seo.view', 'seo.manage', 'system_health.view'],
        ];

        foreach ($rules as $pattern => $requiredPermissions) {
            $matched = $pattern === 'admin/settings'
                ? ($path === 'admin/settings')
                : $request->is($pattern);
            if ($matched && ! $user->hasAnyPermission($requiredPermissions)) {
                return $this->deny($request, 'Your role does not grant access to this CMS capability.');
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
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        abort(403, $message);
    }
}
