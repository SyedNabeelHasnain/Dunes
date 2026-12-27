<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Tour;
use App\Models\User;
use App\Models\WhatsappInquiry;
use App\Models\WhatsappMessageTemplate;
use App\Services\CrmCustomer360Service;
use App\Services\Governance\ConfigAuditService;
use App\Support\SchemaCache;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AdminCustomer360Controller extends Controller
{
    public function __construct(
        protected CrmCustomer360Service $crm,
        protected ConfigAuditService $audit,
    ) {}

    /**
     * Unified Customer 360° Directory, WhatsApp Sales Pipeline & SLAs, and Smart WhatsApp Templates Hub.
     */
    public function index(Request $request)
    {
        $activeTab = in_array((string) $request->input('tab', 'directory'), ['directory', 'pipeline', 'templates'], true)
            ? (string) $request->input('tab', 'directory')
            : 'directory';

        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'lifecycle_stage' => trim((string) $request->input('lifecycle_stage', '')),
            'only_vip' => $request->boolean('only_vip'),
            'only_gclid' => $request->boolean('only_gclid'),
            'from_date' => $request->input('from_date'),
            'to_date' => $request->input('to_date'),
            'tour_id' => $request->input('tour_id'),
        ];

        $directory = $this->crm->listCustomers($filters);

        $perPage = 25;
        $page = max(1, (int) $request->input('page', 1));
        $allCustomers = $directory['customers'];
        $customersPaginator = new LengthAwarePaginator(
            array_slice($allCustomers, ($page - 1) * $perPage, $perPage),
            count($allCustomers),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $slaMinutes = max(1, min(240, (int) $request->input('sla_minutes', 15)));
        $pipeline = $this->crm->getSalesPipelineAndSlas($slaMinutes);

        $templates = SchemaCache::hasTable('whatsapp_message_templates')
            ? WhatsappMessageTemplate::query()->orderBy('category')->orderBy('name')->get()
            : collect();

        $tours = SchemaCache::hasTable('tours')
            ? Tour::with('tiers')->where('status', 'active')->orderBy('priority')->orderBy('id')->get()
            : collect();

        $staffUsers = SchemaCache::hasTable('users')
            ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role'])
            : collect();

        return view('admin.crm.customers', [
            'activeTab' => $activeTab,
            'customers' => $customersPaginator,
            'kpis' => $directory['kpis'],
            'filters' => $directory['filters'],
            'lifecycleStages' => CrmCustomer360Service::LIFECYCLE_STAGES,
            'pipeline' => $pipeline,
            'templates' => $templates,
            'tours' => $tours,
            'staffUsers' => $staffUsers,
        ]);
    }

    /**
     * Customer 360° Unified Timeline & Direct WhatsApp Action Desk.
     */
    public function show(Request $request, string $clusterKey)
    {
        $profile = $this->crm->getCustomerTimeline($clusterKey);
        if ($profile === null) {
            abort(404, 'Unified Customer 360° profile not found.');
        }

        $tours = SchemaCache::hasTable('tours')
            ? Tour::with('tiers')->where('status', 'active')->orderBy('priority')->orderBy('id')->get()
            : collect();

        $staffUsers = SchemaCache::hasTable('users')
            ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role'])
            : collect();

        return view('admin.crm.customer-show', [
            'customer' => $profile['customer'],
            'bookings' => $profile['bookings'],
            'whatsappLeads' => $profile['whatsapp_leads'],
            'contacts' => $profile['contacts'],
            'subscribers' => $profile['subscribers'],
            'recordings' => $profile['recordings'],
            'timeline' => $profile['timeline'],
            'whatsappTemplates' => $profile['whatsapp_templates'],
            'tours' => $tours,
            'staffUsers' => $staffUsers,
        ]);
    }

    /**
     * Stamp response SLA timestamp, assignee, follow-up schedule, internal notes, and status on a WhatsApp lead.
     */
    public function respond(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $lead = WhatsappInquiry::findOrFail($id);

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:new,read,replied,contacted,follow_up,converted,closed'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'follow_up_at' => ['nullable', 'date'],
            'internal_notes' => ['nullable', 'string', 'max:4000'],
        ]);

        $newStatus = ! empty($validated['status'])
            ? (string) $validated['status']
            : ($lead->status === 'converted' ? 'converted' : 'replied');

        $lead->update([
            'first_responded_at' => $lead->first_responded_at ?: now(),
            'is_read' => true,
            'read_at' => $lead->read_at ?: now(),
            'assigned_to' => array_key_exists('assigned_to', $validated) && $validated['assigned_to'] !== null
                ? (int) $validated['assigned_to']
                : ($lead->assigned_to ?: Auth::id()),
            'follow_up_at' => ! empty($validated['follow_up_at'])
                ? Carbon::parse((string) $validated['follow_up_at'])
                : ($request->has('follow_up_at') ? null : $lead->follow_up_at),
            'internal_notes' => array_key_exists('internal_notes', $validated)
                ? trim((string) ($validated['internal_notes'] ?? ''))
                : $lead->internal_notes,
            'status' => $newStatus,
        ]);

        $this->audit->log(
            section: 'crm',
            action: 'whatsapp_lead_responded',
            settingKey: "whatsapp_inquiry:{$lead->id}",
            newValue: [
                'status' => $lead->status,
                'assigned_to' => $lead->assigned_to,
                'first_responded_at' => $lead->first_responded_at?->toIso8601String(),
            ],
            entityType: WhatsappInquiry::class,
            entityId: (int) $lead->id,
            summary: "Stamped SLA response on WhatsApp lead #{$lead->id} ({$lead->status})",
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'lead_id' => $lead->id,
                'status' => $lead->status,
                'first_responded_at' => $lead->first_responded_at?->toIso8601String(),
            ]);
        }

        return back()->with('success', 'WhatsApp lead SLA response & sales notes updated.');
    }

    public function respondLead(Request $request, int $id): RedirectResponse|JsonResponse
    {
        return $this->respond($request, $id);
    }

    /**
     * Convert a WhatsApp lead into a real confirmed/pending Booking preserving GCLID, FBCLID & UTM attribution.
     */
    public function convert(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $lead = WhatsappInquiry::findOrFail($id);

        if ($lead->converted_booking_id && ($existing = Booking::find($lead->converted_booking_id))) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'already_converted' => true,
                    'booking_id' => $existing->id,
                    'reference' => $existing->reference,
                ]);
            }

            return back()->with('success', "Lead is already linked to Booking #{$existing->reference}.");
        }

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:50'],
            'tour_id' => ['nullable', 'integer', 'exists:tours,id'],
            'tier_id' => ['nullable', 'integer', 'exists:tiers,id'],
            'tour_name' => ['nullable', 'string', 'max:255'],
            'tour_date' => ['nullable', 'date'],
            'adults' => ['nullable', 'integer', 'min:1', 'max:200'],
            'children' => ['nullable', 'integer', 'min:0', 'max:200'],
            'infants' => ['nullable', 'integer', 'min:0', 'max:100'],
            'total' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'string', 'in:pending,confirmed,completed'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'payment_status' => ['nullable', 'string', 'in:unpaid,partial,paid'],
            'payment_amount' => ['nullable', 'numeric', 'min:0'],
            'pickup_location' => ['nullable', 'string', 'max:500'],
            'special_requests' => ['nullable', 'string', 'max:2000'],
        ]);

        $booking = $this->crm->convertWhatsappLeadToBooking($lead, $validated, Auth::id());

        $this->audit->log(
            section: 'crm',
            action: 'whatsapp_lead_converted',
            settingKey: "whatsapp_inquiry:{$lead->id}",
            newValue: [
                'booking_id' => $booking->id,
                'reference' => $booking->reference,
                'total' => $booking->total,
                'status' => $booking->status,
                'gclid_preserved' => ! empty($booking->gclid),
            ],
            entityType: Booking::class,
            entityId: (int) $booking->id,
            summary: "Converted WhatsApp lead #{$lead->id} into Booking #{$booking->reference} (AED {$booking->total})",
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'booking_id' => $booking->id,
                'reference' => $booking->reference,
                'total' => $booking->total,
                'gclid' => $booking->gclid,
            ]);
        }

        return back()->with('success', "Converted WhatsApp lead to Booking #{$booking->reference} (AED ".number_format((float) $booking->total, 2).') with full ad attribution preserved!');
    }

    public function convertLead(Request $request, int $id): RedirectResponse|JsonResponse
    {
        return $this->convert($request, $id);
    }

    /**
     * Store a new Smart WhatsApp Message Template.
     */
    public function storeTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'slug' => ['nullable', 'string', 'max:64'],
            'category' => ['required', 'string', 'max:40'],
            'body_template' => ['required', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $baseSlug = Str::slug((string) (! empty($validated['slug']) ? $validated['slug'] : $validated['name'])) ?: 'wa-template';
        $baseSlug = substr($baseSlug, 0, 56);
        $slug = $baseSlug;
        $counter = 2;
        while (WhatsappMessageTemplate::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$counter;
            $counter++;
        }

        $template = WhatsappMessageTemplate::create([
            'slug' => $slug,
            'name' => trim($validated['name']),
            'category' => strtolower(trim($validated['category'])),
            'body_template' => trim($validated['body_template']),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        $this->audit->log(
            section: 'crm',
            action: 'whatsapp_template_created',
            settingKey: "whatsapp_template:{$template->slug}",
            newValue: ['name' => $template->name, 'category' => $template->category],
            entityType: WhatsappMessageTemplate::class,
            entityId: (int) $template->id,
            summary: "Created Smart WhatsApp template '{$template->name}'",
        );

        return back()->with('success', "Smart WhatsApp template '{$template->name}' created.");
    }

    /**
     * Update an existing Smart WhatsApp Message Template.
     */
    public function updateTemplate(Request $request, int $id): RedirectResponse
    {
        $template = WhatsappMessageTemplate::findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'category' => ['required', 'string', 'max:40'],
            'body_template' => ['required', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $template->update([
            'name' => trim($validated['name']),
            'category' => strtolower(trim($validated['category'])),
            'body_template' => trim($validated['body_template']),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $template->is_active,
        ]);

        $this->audit->log(
            section: 'crm',
            action: 'whatsapp_template_updated',
            settingKey: "whatsapp_template:{$template->slug}",
            newValue: ['name' => $template->name, 'category' => $template->category, 'is_active' => $template->is_active],
            entityType: WhatsappMessageTemplate::class,
            entityId: (int) $template->id,
            summary: "Updated Smart WhatsApp template '{$template->name}'",
        );

        return back()->with('success', "Smart WhatsApp template '{$template->name}' updated.");
    }

    /**
     * Delete a Smart WhatsApp Message Template.
     */
    public function destroyTemplate(int $id): RedirectResponse
    {
        $template = WhatsappMessageTemplate::findOrFail($id);
        $name = $template->name;
        $slug = $template->slug;
        $template->delete();

        $this->audit->log(
            section: 'crm',
            action: 'whatsapp_template_deleted',
            settingKey: "whatsapp_template:{$slug}",
            oldValue: ['name' => $name, 'slug' => $slug],
            summary: "Deleted Smart WhatsApp template '{$name}'",
        );

        return back()->with('success', "Deleted Smart WhatsApp template '{$name}'.");
    }
}
