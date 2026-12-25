<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Services\Governance\ConfigAuditService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminCouponController extends Controller
{
    public function __construct() {}

    /**
     * Display a listing of coupons with statistics.
     */
    public function index(Request $request)
    {
        $status = $request->input('status');
        $type = $request->input('type');
        $search = $request->input('search');

        try {
            $query = Coupon::with(['tour', 'tier'])->withCount('usages');

            if ($status) {
                $query->where('status', $status);
            }
            if ($type) {
                $query->where('discount_type', $type);
            }
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $coupons = $query->orderBy('created_at', 'desc')->get();

            // 4 KPI Statistics
            $totalActive = Coupon::where('status', 'active')->count();
            $totalRedemptions = CouponUsage::count();
            $totalDiscountGiven = (float) CouponUsage::sum('discount_amount');
            $totalRevenueViaPromos = (float) CouponUsage::sum('order_final_total');
        } catch (\Throwable $e) {
            Log::error('Error loading coupons in index: '.$e->getMessage());
            $coupons = collect([]);
            $totalActive = 0;
            $totalRedemptions = 0;
            $totalDiscountGiven = 0;
            $totalRevenueViaPromos = 0;
        }

        $stats = [
            'total_active' => $totalActive,
            'total_redemptions' => $totalRedemptions,
            'total_discount_given' => $totalDiscountGiven,
            'total_promo_revenue' => $totalRevenueViaPromos,
        ];

        $tours = Tour::where('status', 'active')->orderBy('priority', 'asc')->get();
        $tiers = Tier::where('status', 'active')->orderBy('priority', 'asc')->get();
        $settings = app(SettingsService::class);

        return view('admin.coupons.index', compact('coupons', 'stats', 'tours', 'tiers', 'status', 'type', 'search', 'settings'));
    }

    /**
     * Show form for creating a new coupon.
     */
    public function create()
    {
        $tours = Tour::where('status', 'active')->orderBy('priority', 'asc')->get();
        $tiers = Tier::where('status', 'active')->orderBy('priority', 'asc')->get();

        return view('admin.coupons.create', compact('tours', 'tiers'));
    }

    /**
     * Store a newly created coupon in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('coupons', 'code')->whereNull('deleted_at')],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'discount_type' => 'required|in:percentage,fixed,per_person',
            'discount_value' => 'required|numeric|min:0.01',
            'min_spend' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'min_guests' => 'nullable|integer|min:1',
            'usage_limit' => 'nullable|integer|min:1',
            'usage_limit_per_user' => 'nullable|integer|min:1',
            'valid_from' => 'nullable|date',
            'valid_until' => 'nullable|date',
            'tour_date_from' => 'nullable|date',
            'tour_date_to' => 'nullable|date',
            'tour_id' => 'nullable|integer|exists:tours,id',
            'tier_id' => 'nullable|integer|exists:tiers,id',
            'status' => 'required|in:active,inactive',
        ]);

        $data = $request->all();
        $data['code'] = strtoupper(trim($request->input('code')));
        $data['min_spend'] = $request->input('min_spend') ?: 0.00;
        $data['min_guests'] = $request->input('min_guests') ?: 1;
        $data['usage_limit_per_user'] = $request->input('usage_limit_per_user') ?: 1;
        $data['first_time_only'] = $request->has('first_time_only');
        $data['is_featured'] = $request->has('is_featured');

        $coupon = Coupon::create($data);
        Cache::forget('site_promo_coupon_status_v1');

        if (in_array($coupon->code, ['DUNESWELCOME', 'FIRST25'])) {
            $bannerState = $coupon->status === 'active' ? '1' : '0';
            Setting::updateOrCreate(['setting_key' => 'top_promo_banner_active'], ['setting_value' => $bannerState]);
            Setting::updateOrCreate(['setting_key' => 'promo_top_banner_enabled'], ['setting_value' => $bannerState]);
            Setting::updateOrCreate(['setting_key' => 'welcome_popup_active'], ['setting_value' => $bannerState]);
            Setting::updateOrCreate(['setting_key' => 'promo_welcome_modal_enabled'], ['setting_value' => $bannerState]);
            Cache::forget('site_settings_cache');
            Cache::forget('site_home_cache');
            app(SettingsService::class)->clearCache();
        }

        if ($coupon->code === 'MATCH5') {
            Setting::updateOrCreate(['setting_key' => 'concierge_promo_active'], ['setting_value' => $coupon->status === 'active' ? '1' : '0']);
            Cache::forget('site_settings_cache');
            Cache::forget('site_home_cache');
            app(SettingsService::class)->clearCache();
        }

        if ($coupon->code === 'SAVE5') {
            Setting::updateOrCreate(['setting_key' => 'exit_intent_promo_active'], ['setting_value' => $coupon->status === 'active' ? '1' : '0']);
            Cache::forget('site_settings_cache');
            Cache::forget('site_home_cache');
            app(SettingsService::class)->clearCache();
        }

        return redirect()->route('admin.coupons.index')->with('success', "Coupon {$data['code']} created successfully!");
    }

    /**
     * Display a single coupon (redirects to edit view).
     */
    public function show(int $id)
    {
        return redirect()->route('admin.coupons.edit', $id);
    }

    /**
     * Show form for editing a coupon.
     */
    public function edit(int $id)
    {
        $coupon = Coupon::findOrFail($id);
        $tours = Tour::where('status', 'active')->orderBy('priority', 'asc')->get();
        $tiers = Tier::where('status', 'active')->orderBy('priority', 'asc')->get();

        return view('admin.coupons.edit', compact('coupon', 'tours', 'tiers'));
    }

    /**
     * Update the specified coupon in storage.
     */
    public function update(Request $request, int $id)
    {
        $coupon = Coupon::findOrFail($id);

        $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('coupons', 'code')->ignore($coupon->id)->whereNull('deleted_at')],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'discount_type' => 'required|in:percentage,fixed,per_person',
            'discount_value' => 'required|numeric|min:0.01',
            'min_spend' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'min_guests' => 'nullable|integer|min:1',
            'usage_limit' => 'nullable|integer|min:1',
            'usage_limit_per_user' => 'nullable|integer|min:1',
            'valid_from' => 'nullable|date',
            'valid_until' => 'nullable|date',
            'tour_date_from' => 'nullable|date',
            'tour_date_to' => 'nullable|date',
            'tour_id' => 'nullable|integer|exists:tours,id',
            'tier_id' => 'nullable|integer|exists:tiers,id',
            'status' => 'required|in:active,inactive',
        ]);

        $data = $request->all();
        $data['code'] = strtoupper(trim($request->input('code')));
        $data['min_spend'] = $request->input('min_spend') ?: 0.00;
        $data['min_guests'] = $request->input('min_guests') ?: 1;
        $data['usage_limit_per_user'] = $request->input('usage_limit_per_user') ?: 1;
        $data['first_time_only'] = $request->has('first_time_only');
        $data['is_featured'] = $request->has('is_featured');

        $coupon->update($data);
        Cache::forget('site_promo_coupon_status_v1');

        if (in_array($coupon->code, ['DUNESWELCOME', 'FIRST25'])) {
            $bannerState = $coupon->status === 'active' ? '1' : '0';
            Setting::updateOrCreate(['setting_key' => 'top_promo_banner_active'], ['setting_value' => $bannerState]);
            Setting::updateOrCreate(['setting_key' => 'promo_top_banner_enabled'], ['setting_value' => $bannerState]);
            Setting::updateOrCreate(['setting_key' => 'welcome_popup_active'], ['setting_value' => $bannerState]);
            Setting::updateOrCreate(['setting_key' => 'promo_welcome_modal_enabled'], ['setting_value' => $bannerState]);
            Cache::forget('site_settings_cache');
            Cache::forget('site_home_cache');
            app(SettingsService::class)->clearCache();
        }

        if ($coupon->code === 'MATCH5') {
            Setting::updateOrCreate(['setting_key' => 'concierge_promo_active'], ['setting_value' => $coupon->status === 'active' ? '1' : '0']);
            Cache::forget('site_settings_cache');
            Cache::forget('site_home_cache');
            app(SettingsService::class)->clearCache();
        }

        if ($coupon->code === 'SAVE5') {
            Setting::updateOrCreate(['setting_key' => 'exit_intent_promo_active'], ['setting_value' => $coupon->status === 'active' ? '1' : '0']);
            Cache::forget('site_settings_cache');
            Cache::forget('site_home_cache');
            app(SettingsService::class)->clearCache();
        }

        return redirect()->route('admin.coupons.index')->with('success', "Coupon {$coupon->code} updated successfully!");
    }

    /**
     * Delete a coupon (Soft Delete).
     */
    public function destroy(int $id)
    {
        $coupon = Coupon::findOrFail($id);
        $code = $coupon->code;
        $coupon->delete();

        if (in_array($code, ['DUNESWELCOME', 'FIRST25'], true)) {
            Setting::updateOrCreate(['setting_key' => 'top_promo_banner_active'], ['setting_value' => '0']);
            Setting::updateOrCreate(['setting_key' => 'promo_top_banner_enabled'], ['setting_value' => '0']);
            Setting::updateOrCreate(['setting_key' => 'welcome_popup_active'], ['setting_value' => '0']);
            Setting::updateOrCreate(['setting_key' => 'promo_welcome_modal_enabled'], ['setting_value' => '0']);
        } elseif ($code === 'MATCH5') {
            Setting::updateOrCreate(['setting_key' => 'concierge_promo_active'], ['setting_value' => '0']);
        } elseif ($code === 'SAVE5') {
            Setting::updateOrCreate(['setting_key' => 'exit_intent_promo_active'], ['setting_value' => '0']);
        }
        Cache::forget('site_settings_cache');
        Cache::forget('site_home_cache');
        Cache::forget('featured_active_coupons');
        Cache::forget('site_promo_coupon_status_v1');
        app(SettingsService::class)->clearCache();

        return redirect()->route('admin.coupons.index')->with('success', "Coupon {$code} archived successfully.");
    }

    /**
     * AJAX Toggle active / inactive status.
     */
    public function toggleStatus(int $id): JsonResponse
    {
        $coupon = Coupon::findOrFail($id);
        $coupon->status = $coupon->status === 'active' ? 'inactive' : 'active';
        $coupon->save();
        Cache::forget('site_promo_coupon_status_v1');

        if (in_array($coupon->code, ['DUNESWELCOME', 'FIRST25'])) {
            $bannerState = $coupon->status === 'active' ? '1' : '0';
            Setting::updateOrCreate(['setting_key' => 'top_promo_banner_active'], ['setting_value' => $bannerState]);
            Setting::updateOrCreate(['setting_key' => 'promo_top_banner_enabled'], ['setting_value' => $bannerState]);
            Setting::updateOrCreate(['setting_key' => 'welcome_popup_active'], ['setting_value' => $bannerState]);
            Setting::updateOrCreate(['setting_key' => 'promo_welcome_modal_enabled'], ['setting_value' => $bannerState]);
            Cache::forget('site_settings_cache');
            Cache::forget('site_home_cache');
            app(SettingsService::class)->clearCache();
        }

        if ($coupon->code === 'MATCH5') {
            Setting::updateOrCreate(['setting_key' => 'concierge_promo_active'], ['setting_value' => $coupon->status === 'active' ? '1' : '0']);
            Cache::forget('site_settings_cache');
            Cache::forget('site_home_cache');
            app(SettingsService::class)->clearCache();
        }

        if ($coupon->code === 'SAVE5') {
            Setting::updateOrCreate(['setting_key' => 'exit_intent_promo_active'], ['setting_value' => $coupon->status === 'active' ? '1' : '0']);
            Cache::forget('site_settings_cache');
            Cache::forget('site_home_cache');
            app(SettingsService::class)->clearCache();
        }

        return response()->json([
            'success' => true,
            'status' => $coupon->status,
            'message' => "Coupon {$coupon->code} status changed to ".ucfirst($coupon->status),
        ]);
    }

    /**
     * 1-Click Duplicate a Coupon.
     */
    public function duplicate(int $id)
    {
        $coupon = Coupon::findOrFail($id);

        $newCode = $coupon->code.'_COPY_'.strtoupper(Str::random(3));
        $newCoupon = $coupon->replicate();
        $newCoupon->code = $newCode;
        $newCoupon->name = $coupon->name.' (Copy)';
        $newCoupon->used_count = 0;
        $newCoupon->status = 'inactive';
        $newCoupon->save();

        return redirect()->route('admin.coupons.edit', $newCoupon->id)->with('success', "Coupon duplicated as {$newCode}. Please configure and activate.");
    }

    /**
     * Fetch customer redemption usages for a specific coupon (AJAX / Modal).
     */
    public function usages(int $id): JsonResponse
    {
        $coupon = Coupon::findOrFail($id);
        $usages = CouponUsage::with('booking')
            ->where('coupon_id', $coupon->id)
            ->orderBy('used_at', 'desc')
            ->limit(50)
            ->get();

        return response()->json([
            'success' => true,
            'coupon' => $coupon,
            'usages' => $usages,
        ]);
    }

    /**
     * Export Coupons or Usage Log to CSV.
     */
    public function exportCsv(Request $request)
    {
        $fileName = 'dunes-coupons-export-'.date('Y-m-d-His').'.csv';
        $query = Coupon::with(['tour', 'tier'])->withCount('usages');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('type')) {
            $query->where('discount_type', $request->type);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $coupons = $query->orderBy('created_at', 'desc')->get();

        $headers = [
            'Content-type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename={$fileName}",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $columns = ['ID', 'Code', 'Name', 'Type', 'Value', 'Min Spend', 'Max Discount', 'Min Guests', 'Usage Limit', 'Redemptions', 'Valid From', 'Valid Until', 'Applicable Tour', 'Applicable Tier', 'First Time Only', 'Status', 'Created Date'];

        $sanitize = function (array $row): array {
            return array_map(function ($val) {
                return sanitize_csv_cell($val);
            }, $row);
        };

        $callback = function () use ($coupons, $columns, $sanitize) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
            fputcsv($file, $columns);

            foreach ($coupons as $c) {
                fputcsv($file, $sanitize([
                    $c->id,
                    $c->code,
                    $c->name,
                    ucfirst($c->discount_type),
                    $c->discount_type === 'percentage' ? $c->discount_value.'%' : 'AED '.number_format($c->discount_value, 2),
                    'AED '.number_format($c->min_spend, 2),
                    $c->max_discount ? 'AED '.number_format($c->max_discount, 2) : 'No Cap',
                    $c->min_guests,
                    $c->usage_limit ?: 'Unlimited',
                    $c->used_count,
                    $c->valid_from ? $c->valid_from->format('Y-m-d H:i') : 'Immediate',
                    $c->valid_until ? $c->valid_until->format('Y-m-d H:i') : 'Never',
                    $c->tour ? $c->tour->name : 'All Tours',
                    $c->tier ? $c->tier->display_name : 'All Tiers',
                    $c->first_time_only ? 'Yes' : 'No',
                    ucfirst($c->status),
                    $c->created_at ? $c->created_at->format('Y-m-d H:i') : '',
                ]));
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Show First-Time Visitor Popup & Banner Promotion Settings.
     */
    public function popupSettings()
    {
        $settingsService = app(SettingsService::class);
        $settings = $settingsService->all();
        $coupons = Coupon::where('status', 'active')->orderBy('created_at', 'desc')->get();

        return view('admin.coupons.popup-settings', compact('settings', 'coupons'));
    }

    /**
     * Update First-Time Visitor Popup & Banner Promotion Settings.
     */
    public function updatePopupSettings(Request $request)
    {
        $request->validate([
            'welcome_popup_discount' => 'nullable|numeric|min:0|max:100',
            'welcome_popup_timer_mins' => 'nullable|integer|min:1|max:1440',
            'welcome_popup_delay_sec' => 'nullable|integer|min:0|max:300',
            'welcome_popup_headline' => 'nullable|string|max:255',
            'welcome_popup_subheadline' => 'nullable|string|max:500',
            'top_promo_banner_text' => 'nullable|string|max:255',
            'top_promo_banner_code' => 'nullable|string|max:50',
            'top_promo_banner_badge' => 'nullable|string|max:80',
            'concierge_promo_discount' => 'nullable|numeric|min:0|max:100',
            'concierge_promo_code' => 'nullable|string|max:50',
            'exit_intent_promo_discount' => 'nullable|numeric|min:0|max:100',
            'exit_intent_promo_code' => 'nullable|string|max:50',
            'social_proof_source' => 'nullable|in:all,bookings_only,custom_only',
            'social_proof_initial_delay' => 'nullable|integer|min:0|max:300',
            'social_proof_duration' => 'nullable|integer|min:1|max:60',
            'social_proof_interval' => 'nullable|integer|min:1|max:300',
        ]);

        $allowed = [
            'welcome_popup_active',
            'welcome_popup_discount',
            'welcome_popup_timer_mins',
            'welcome_popup_delay_sec',
            'welcome_popup_scroll_trigger',
            'welcome_popup_exit_trigger',
            'welcome_popup_headline',
            'welcome_popup_subheadline',
            'top_promo_banner_active',
            'top_promo_banner_text',
            'top_promo_banner_code',
            'top_promo_banner_badge',
            'safari_matcher_enabled',
            'concierge_promo_active',
            'concierge_promo_discount',
            'concierge_promo_code',
            'exit_intent_promo_active',
            'exit_intent_promo_discount',
            'exit_intent_promo_code',
            'social_proof_enabled',
            'social_proof_mobile_enabled',
            'social_proof_source',
            'social_proof_initial_delay',
            'social_proof_duration',
            'social_proof_interval',
        ];

        $data = $request->only($allowed);

        // Checkbox fields handling
        $checkboxes = [
            'welcome_popup_active',
            'welcome_popup_scroll_trigger',
            'welcome_popup_exit_trigger',
            'top_promo_banner_active',
            'safari_matcher_enabled',
            'concierge_promo_active',
            'exit_intent_promo_active',
            'social_proof_enabled',
            'social_proof_mobile_enabled',
        ];
        foreach ($checkboxes as $cb) {
            $data[$cb] = $request->has($cb) ? '1' : '0';
        }

        // Synchronize canonical setting pairs across both marketing and coupon namespaces
        $syncPairs = [
            'welcome_popup_active' => 'promo_welcome_modal_enabled',
            'welcome_popup_discount' => 'promo_welcome_modal_discount',
            'welcome_popup_timer_mins' => 'promo_welcome_modal_timer_minutes',
            'welcome_popup_delay_sec' => 'promo_welcome_modal_delay_seconds',
            'welcome_popup_headline' => 'promo_welcome_modal_headline',
            'welcome_popup_subheadline' => 'promo_welcome_modal_subheadline',
            'top_promo_banner_active' => 'promo_top_banner_enabled',
            'top_promo_banner_text' => 'promo_top_banner_text',
            'top_promo_banner_code' => 'promo_top_banner_code',
            'top_promo_banner_badge' => 'promo_top_banner_badge',
        ];

        foreach ($syncPairs as $primaryKey => $alternateKey) {
            if (isset($data[$primaryKey])) {
                $data[$alternateKey] = $data[$primaryKey];
            }
        }

        foreach ($data as $key => $value) {
            Setting::updateOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $value !== null ? trim((string) $value) : '']
            );
        }

        app(ConfigAuditService::class)->log(
            section: 'promotions',
            action: 'update',
            newValue: ['keys' => array_keys($data)],
            summary: 'Updated promotional popup, banner, and social proof settings'
        );

        // Synchronize Safari Match Concierge coupon status and discount rate in database
        $conciergeActive = ($data['concierge_promo_active'] ?? '0') === '1';
        $conciergeDiscount = (float) ($data['concierge_promo_discount'] ?? 5.00);
        $conciergeCode = strtoupper(trim($data['concierge_promo_code'] ?? 'MATCH5')) ?: 'MATCH5';

        try {
            Coupon::updateOrCreate(
                ['code' => $conciergeCode],
                [
                    'name' => 'Safari Match Concierge 5% Discount',
                    'description' => 'Special discount unlocked via Safari Match Concierge interactive recommendation quiz.',
                    'discount_type' => 'percentage',
                    'discount_value' => $conciergeDiscount,
                    'status' => $conciergeActive ? 'active' : 'inactive',
                    'is_featured' => $conciergeActive,
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('Could not synchronize MATCH5 coupon status: '.$e->getMessage());
        }

        // Synchronize Exit-Intent Cart Saver coupon status and discount rate in database
        $exitIntentActive = ($data['exit_intent_promo_active'] ?? '0') === '1';
        $exitIntentDiscount = (float) ($data['exit_intent_promo_discount'] ?? 5.00);
        $exitIntentCode = strtoupper(trim($data['exit_intent_promo_code'] ?? 'SAVE5')) ?: 'SAVE5';

        try {
            Coupon::updateOrCreate(
                ['code' => $exitIntentCode],
                [
                    'name' => 'Exit-Intent Cart Saver 5% Discount',
                    'description' => 'Special discount unlocked via Exit-Intent Cart Saver popup.',
                    'discount_type' => 'percentage',
                    'discount_value' => $exitIntentDiscount,
                    'status' => $exitIntentActive ? 'active' : 'inactive',
                    'is_featured' => $exitIntentActive,
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('Could not synchronize SAVE5 coupon status: '.$e->getMessage());
        }

        // Synchronize top banner coupon code status
        $topBannerActive = ($data['top_promo_banner_active'] ?? '0') === '1';
        $topBannerCode = strtoupper(trim($data['top_promo_banner_code'] ?? 'DUNESWELCOME')) ?: 'DUNESWELCOME';
        try {
            Coupon::where('code', $topBannerCode)->update([
                'status' => $topBannerActive ? 'active' : 'inactive',
            ]);
        } catch (\Throwable $e) {
            Log::debug('AdminCouponController top banner coupon status sync failed', ['code' => $topBannerCode, 'error' => $e->getMessage()]);
        }

        // Synchronize welcome popup coupon code status
        $welcomePopupActive = ($data['welcome_popup_active'] ?? '0') === '1';
        try {
            if (! $welcomePopupActive) {
                Coupon::whereIn('code', ['DUNESWELCOME', 'FIRST25'])->update([
                    'status' => 'inactive',
                ]);
            }
        } catch (\Throwable $e) {
            Log::debug('AdminCouponController welcome popup coupon status sync failed', ['error' => $e->getMessage()]);
        }

        Cache::forget('site_settings_cache');
        Cache::forget('site_home_cache');
        Cache::forget('site_social_proof_feed');
        Cache::forget('site_social_proof_feed_all');
        Cache::forget('site_social_proof_feed_bookings_only');
        Cache::forget('site_social_proof_feed_custom_only');
        app(SettingsService::class)->clearCache();

        return redirect()->route('admin.coupons.popup-settings')->with('success', 'Promotion campaigns, popups, Concierge, and Live Social Proof Toast settings updated successfully!');
    }
}
