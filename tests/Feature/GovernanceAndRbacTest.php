<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ChangeApproval;
use App\Models\ConfigAuditLog;
use App\Models\Contact;
use App\Models\Setting;
use App\Models\User;
use App\Services\Governance\ApprovalWorkflowService;
use App\Services\Governance\ConfigAuditService;
use App\Services\Security\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GovernanceAndRbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_approval_rechecks_the_saved_state_before_applying_a_decision(): void
    {
        $reviewer = User::factory()->create(['role' => 'super_admin']);
        $workflow = app(ApprovalWorkflowService::class);
        $proposal = $workflow->propose('seo_global', 'seo_default_title', 'Test title change', [
            'seo_default_title' => 'Proposed title',
        ]);
        $staleProposal = $proposal->fresh();
        $workflow->reject($proposal, $reviewer);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('is not pending review');
        $workflow->approveAndApply($staleProposal, $reviewer);
    }

    public function test_viewer_is_blocked_from_mutations_and_security_routes(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true]);

        $this->actingAs($viewer)->get(route('admin.audit.index'))->assertStatus(200);
        $this->actingAs($viewer)->get(route('admin.governance.users.index'))->assertStatus(403);
        $this->actingAs($viewer)->post(route('admin.settings.update'), ['seo_home_title' => 'Hacked'])->assertStatus(403);
        $this->actingAs($viewer)->post(route('admin.audit.run'))->assertStatus(403);
    }

    public function test_editor_cannot_edit_global_security_or_rbac_but_can_access_governance_view_if_permitted(): void
    {
        $editor = User::factory()->create(['role' => 'editor', 'is_active' => true]);

        $this->actingAs($editor)->get(route('admin.security.ip-rules'))->assertStatus(403);
        $this->actingAs($editor)->get(route('admin.governance.users.index'))->assertStatus(403);
        $this->actingAs($editor)->post(route('admin.settings.update'), ['seo_default_title' => 'Blocked'])->assertStatus(403);
    }

    public function test_deactivated_user_is_logged_out_and_blocked(): void
    {
        $staff = User::factory()->create(['role' => 'seo_manager', 'is_active' => false]);

        $response = $this->actingAs($staff)->get(route('admin.audit.index'));
        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_viewer_can_manage_their_own_mfa(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'remember_token' => 'legacy-browser-token']);

        $this->actingAs($viewer)->get(route('admin.security.mfa.show'))->assertOk();
        $secret = session('mfa_pending_secret');
        $code = app(TotpService::class)->generateCode($secret);
        $this->post(route('admin.security.mfa.enable'), ['code' => $code])->assertRedirect(route('admin.security.mfa.show'));
        $this->assertTrue($viewer->fresh()->hasTwoFactorEnabled());
        $this->assertNull($viewer->fresh()->remember_token);

        $this->post(route('admin.security.mfa.disable'), ['current_password' => 'password'])
            ->assertRedirect(route('admin.security.mfa.show'));
        $this->assertFalse($viewer->fresh()->hasTwoFactorEnabled());
    }

    public function test_all_whatsapp_lead_views_require_crm_permissions(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $crmReader = User::factory()->create(['role' => 'viewer', 'permissions' => ['crm.view']]);

        foreach (['admin.whatsapp.leads', 'admin.whatsapp.index', 'admin.whatsapp.leads.alias'] as $route) {
            $this->actingAs($viewer)->get(route($route))->assertForbidden();
            $this->actingAs($crmReader)->get(route($route))->assertOk();
        }
    }

    public function test_dashboard_only_shows_recent_customer_records_to_booking_readers(): void
    {
        $booking = Booking::create([
            'reference' => 'DT-TEST-DASHBOARD',
            'tour_name' => 'Dashboard Test Tour',
            'tier_name' => 'Standard',
            'tour_date' => now()->addDay()->toDateString(),
            'name' => 'Dashboard Test Customer',
            'email' => 'dashboard-customer@example.com',
            'phone' => '+1 202 555 0145',
            'subtotal' => 149,
            'total' => 149,
            'status' => 'confirmed',
        ]);
        $viewer = User::factory()->create(['role' => 'viewer']);
        $bookingReader = User::factory()->create(['role' => 'viewer', 'permissions' => ['bookings.view']]);

        $this->actingAs($viewer)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee($booking->name)->assertDontSee($booking->phone);
        $this->actingAs($bookingReader)->get(route('admin.dashboard'))->assertOk()
            ->assertSee($booking->name)->assertSee($booking->phone);
    }

    public function test_catalogue_support_routes_require_the_parent_content_permissions(): void
    {
        $developer = User::factory()->create(['role' => 'developer']);
        $editor = User::factory()->create(['role' => 'editor']);
        $routes = [
            'admin.tours.itinerary.update' => [1],
            'admin.tours.content-items.create' => [],
            'admin.categories.create' => [],
            'admin.blog-categories.store' => [],
            'admin.blog-tags.store' => [],
        ];

        foreach ($routes as $route => $arguments) {
            $this->actingAs($developer)->post(route($route, $arguments))->assertForbidden();
        }

        $this->actingAs($developer)->getJson(route('admin.api.bookings.stats'))->assertForbidden();
        $this->actingAs($editor)->postJson(route('admin.categories.create'))->assertUnprocessable();
    }

    public function test_viewing_an_inquiry_preserves_its_status_until_a_crm_manager_changes_it(): void
    {
        $inquiry = Contact::create([
            'name' => 'Sample Customer',
            'email' => 'inquiry-status@example.com',
            'subject' => 'Schedule',
            'message' => 'Is this date available?',
            'status' => 'new',
        ]);
        $reader = User::factory()->create(['role' => 'viewer', 'permissions' => ['crm.view']]);
        $manager = User::factory()->create(['role' => 'editor', 'permissions' => ['crm.manage']]);
        $show = route('admin.inquiries.show', $inquiry->id);
        $update = route('admin.inquiries.status', $inquiry->id);

        $this->actingAs($reader)->get($show)->assertOk();
        $this->post($update, ['status' => 'read'])->assertForbidden();
        $this->assertSame('new', $inquiry->fresh()->status);

        $this->actingAs($manager)->get($show)->assertOk()->assertSee('Mark as Read');
        $this->post($update, ['status' => 'read'])->assertRedirect(route('admin.inquiries.index'));
        $this->assertSame('read', $inquiry->fresh()->status);
    }

    public function test_config_audit_service_redacts_secrets_and_logs_diffs(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        app(ConfigAuditService::class)->log(
            section: 'security',
            action: 'updated',
            settingKey: 'ziina_access_token',
            oldValue: 'old-secret-1234',
            newValue: 'new-secret-5678',
            actor: $admin,
        );

        $log = ConfigAuditLog::latest()->first();
        $this->assertNotNull($log);
        $this->assertSame('[REDACTED]', $log->old_value);
        $this->assertSame('[REDACTED]', $log->new_value);
    }

    public function test_seo_manager_global_seo_update_routes_through_approval_workflow_until_super_admin_approves(): void
    {
        $seoManager = User::factory()->create(['role' => 'seo_manager', 'is_active' => true]);
        $superAdmin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        Setting::setVal('seo_default_title', 'Original Title', 'seo');

        $response = $this->actingAs($seoManager)->post(route('admin.settings.update'), [
            'seo_default_title' => 'Proposed New Global Title',
        ]);
        $response->assertRedirect();

        // Live setting must remain unchanged while awaiting peer approval
        $this->assertSame('Original Title', Setting::getVal('seo_default_title'));

        $approval = ChangeApproval::where('status', 'pending_review')->latest()->first();
        $this->assertNotNull($approval);

        // SEO manager cannot self-approve
        $this->actingAs($seoManager)->post(route('admin.governance.approvals.approve', $approval->id))->assertStatus(403);

        // Super admin approves and publishes
        $this->actingAs($superAdmin)->post(route('admin.governance.approvals.approve', $approval->id))->assertRedirect();
        $this->assertSame('Proposed New Global Title', Setting::getVal('seo_default_title'));
    }

    public function test_super_admin_can_render_governance_hub_and_manage_staff_roles(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($superAdmin)->get(route('admin.governance.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('admin.governance.users.index'))->assertStatus(200);

        $this->actingAs($superAdmin)->post(route('admin.governance.users.store'), [
            'name' => 'Lead Editor',
            'email' => 'editor@dunesdiscoverytourism.com',
            'password' => 'StrongPass#2026',
            'role' => 'editor',
        ])->assertRedirect();

        $created = User::where('email', 'editor@dunesdiscoverytourism.com')->first();
        $this->assertNotNull($created);
        $this->assertSame('editor', $created->role);
        $this->assertTrue($created->hasPermission('content.edit'));
        $this->assertFalse($created->hasPermission('security.manage'));
    }
}
