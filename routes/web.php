<?php

use App\Http\Controllers\AdLandingController;
use App\Http\Controllers\Admin\AdminAuditController;
use App\Http\Controllers\Admin\AdminAutoBlogController;
use App\Http\Controllers\Admin\AdminBacklinkController;
use App\Http\Controllers\Admin\AdminBlogCategoryController;
use App\Http\Controllers\Admin\AdminBlogController;
use App\Http\Controllers\Admin\AdminBookingController;
use App\Http\Controllers\Admin\AdminCopilotController;
use App\Http\Controllers\Admin\AdminCouponController;
use App\Http\Controllers\Admin\AdminCustomer360Controller;
use App\Http\Controllers\Admin\AdminCustomerMatchController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminDriverController;
use App\Http\Controllers\Admin\AdminEmailCampaignController;
use App\Http\Controllers\Admin\AdminEmailTemplateController;
use App\Http\Controllers\Admin\AdminFaqController;
use App\Http\Controllers\Admin\AdminFinanceController;
use App\Http\Controllers\Admin\AdminGoogleTagController;
use App\Http\Controllers\Admin\AdminHeatmapController;
use App\Http\Controllers\Admin\AdminInventoryYieldController;
use App\Http\Controllers\Admin\AdminLanguageController;
use App\Http\Controllers\Admin\AdminLegalController;
use App\Http\Controllers\Admin\AdminMailSettingController;
use App\Http\Controllers\Admin\AdminMediaController;
use App\Http\Controllers\Admin\AdminMenuController;
use App\Http\Controllers\Admin\AdminOperationsController;
use App\Http\Controllers\Admin\AdminPageController;
use App\Http\Controllers\Admin\AdminPartnerController;
use App\Http\Controllers\Admin\AdminRedirectController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminReviewController;
use App\Http\Controllers\Admin\AdminSecurityController;
use App\Http\Controllers\Admin\AdminSessionRecordingController;
use App\Http\Controllers\Admin\AdminSettingController;
use App\Http\Controllers\Admin\AdminSpotlightController;
use App\Http\Controllers\Admin\AdminSubscriberController;
use App\Http\Controllers\Admin\AdminSubscriberGroupController;
use App\Http\Controllers\Admin\AdminSyntheticTestController;
use App\Http\Controllers\Admin\AdminTourBadgeController;
use App\Http\Controllers\Admin\AdminTourController;
use App\Http\Controllers\Admin\AdminTranslationApiController;
use App\Http\Controllers\Admin\AdminTranslationSettingController;
use App\Http\Controllers\Admin\AdminVehicleController;
use App\Http\Controllers\Admin\AdminVideoReviewController;
use App\Http\Controllers\Admin\AdminWebhookApiController;
use App\Http\Controllers\Admin\AdminWhatsappCloudController;
use App\Http\Controllers\Admin\AdminWhatsappController;
use App\Http\Controllers\Admin\AdminWikiController;
use App\Http\Controllers\AjaxGatewayController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BookingWaiverController;
use App\Http\Controllers\CustomerMatchFeedController;
use App\Http\Controllers\DriverPortalController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\GoogleThingsToDoFeedController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IndexNowController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LlmsController;
use App\Http\Controllers\LocationLandingController;
use App\Http\Controllers\ManageBookingController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PartnerPortalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RateCardController;
use App\Http\Controllers\RedirectAndWellKnownController;
use App\Http\Controllers\SecurityAppealController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StagingPreviewController;
use App\Http\Controllers\SubscriberController;
use App\Http\Controllers\SunsetGuideController;
use App\Http\Controllers\SyndicationFeedController;
use App\Http\Controllers\TourController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\WikiController;
use App\Http\Middleware\AdminNoCacheMiddleware;
use Illuminate\Support\Facades\Route;

// ── Front-Facing Pages ────────────────────────────────────────────────────────
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/gallery', [GalleryController::class, 'index'])->name('gallery.index');
Route::post('/api/gallery/report-broken', [GalleryController::class, 'reportBroken'])->middleware('throttle:10,1')->name('api.gallery.report-broken');
Route::get('/about', [PageController::class, 'about'])->name('about');
Route::get('/contact', [PageController::class, 'contact'])->name('contact');
Route::post('/contact', [PageController::class, 'submitContact'])->middleware('throttle:10,1')->name('contact.submit');
Route::get('/security/form-token', [PageController::class, 'issueContactSecurityToken'])->middleware('throttle:30,1')->name('security.form-token');
Route::get('/faq', [PageController::class, 'faq'])->name('faq');
Route::redirect('/faqs', '/faq', 301);
Route::get('/rate-card', [RateCardController::class, 'index'])->name('rate-card');
Route::redirect('/pricing-guide', '/rate-card', 301);
Route::redirect('/pricing', '/rate-card', 301);
Route::redirect('/contact-us', '/contact', 301);
Route::redirect('/trips/experience-the-dhow-cruise-in-dubai-marina', '/dhow-cruise-catamaran-cruise-dinner-dubai', 301);
Route::redirect('/togo_trip_destinations/cruise', '/dhow-cruise-catamaran-cruise-dinner-dubai', 301);
Route::redirect('/admin/login', '/login', 301);
Route::get('/.well-known/traffic-advice', [RedirectAndWellKnownController::class, 'trafficAdvice'])->name('well-known.traffic-advice');
Route::get('/.well-known/assetlinks.json', [RedirectAndWellKnownController::class, 'assetLinks'])->name('well-known.assetlinks');
Route::get('/dubai-desert-sunset-times', [SunsetGuideController::class, 'index'])->name('sunset.guide');
Route::get('/press-kit', [PageController::class, 'pressKit'])->name('press.kit');
Route::redirect('/cron-status', '/api/v1/cron/status', 302);

// ── Security Firewall & Unblock Appeals ─────────────────────────────────────
Route::get('/security/blocked', [SecurityAppealController::class, 'showBlocked'])->name('security.blocked');
Route::post('/security/unblock-request', [SecurityAppealController::class, 'submitUnblockRequest'])->middleware('throttle:5,1')->name('security.unblock-request');

// ── Driver Mobile Portal (Token-Based Run Sheet & QR Boarding Check-In) ─────
Route::get('/driver/run-sheet/{token}', [DriverPortalController::class, 'showRunSheet'])->middleware('throttle:30,1')->name('driver.run-sheet');
Route::post('/driver/run-sheet/{token}/update-status/{bookingId}', [DriverPortalController::class, 'updateStatus'])->middleware('throttle:30,1')->name('driver.update-status');
Route::post('/driver/run-sheet/{token}/check-in/{bookingId?}', [DriverPortalController::class, 'checkIn'])->middleware('throttle:30,1')->name('driver.check-in');

// ── B2B Hotel Concierge & Travel Agent Tokenized Desk + Signed Staging Previews ──
Route::get('/partner/{token}', [PartnerPortalController::class, 'show'])->middleware('throttle:30,1')->name('partner.portal.show');
Route::post('/partner/{token}/book', [PartnerPortalController::class, 'book'])->middleware('throttle:15,1')->name('partner.portal.book');
Route::get('/preview/{type}/{id}', [StagingPreviewController::class, 'show'])->whereNumber('id')->middleware('throttle:30,1')->name('staging.preview.show');

// ── Legal, Privacy & Compliance Policies ──────────────────────────────────
Route::get('/terms-condition', [LegalController::class, 'terms'])->name('terms');
Route::get('/privacy-policy', [LegalController::class, 'privacy'])->name('privacy');
Route::get('/cookie-policy', [LegalController::class, 'cookies'])->name('cookies');
Route::get('/cancellation-refund-policy', [LegalController::class, 'cancellation'])->name('cancellation');
Route::get('/payment-security-policy', [LegalController::class, 'paymentSecurity'])->name('payment.security');
Route::get('/safety-liability-waiver', [LegalController::class, 'safetyWaiver'])->name('safety.waiver');
Route::get('/ai-editorial-policy', [LegalController::class, 'aiEditorial'])->name('ai.editorial');
Route::get('/responsible-tourism-policy', [LegalController::class, 'responsibleTourism'])->name('responsible.tourism');

// Aliases & 301 redirects for legal routes
Route::redirect('/terms', '/terms-condition', 301);
Route::redirect('/terms-and-conditions', '/terms-condition', 301);
Route::redirect('/terms-conditions', '/terms-condition', 301);
Route::redirect('/privacy', '/privacy-policy', 301);
Route::redirect('/cookies', '/cookie-policy', 301);
Route::redirect('/refund-policy', '/cancellation-refund-policy', 301);
Route::redirect('/cancellation-policy', '/cancellation-refund-policy', 301);
Route::redirect('/payment-policy', '/payment-security-policy', 301);
Route::redirect('/payment-security', '/payment-security-policy', 301);
Route::redirect('/security-policy', '/payment-security-policy', 301);
Route::redirect('/waiver', '/safety-liability-waiver', 301);
Route::redirect('/safety-waiver', '/safety-liability-waiver', 301);
Route::redirect('/safety-policy', '/safety-liability-waiver', 301);
Route::redirect('/ai-policy', '/ai-editorial-policy', 301);
Route::redirect('/editorial-policy', '/ai-editorial-policy', 301);
Route::redirect('/sustainability', '/responsible-tourism-policy', 301);
Route::redirect('/responsible-tourism', '/responsible-tourism-policy', 301);

Route::redirect('/dashboard', '/admin')->name('dashboard');

Route::get('/tours', [TourController::class, 'index'])->name('tours.index');
Route::get('/search', [TourController::class, 'search'])->name('tours.search');
Route::get('/search/live', [TourController::class, 'liveSearch'])->name('tours.search.live');
Route::get('/build-your-own-safari', [TourController::class, 'customizer'])->name('tours.customizer');
Route::redirect('/custom-safari', '/build-your-own-safari', 301);

// ── Universal Legacy Tour Redirect Engine (Preserves Inbound Backlinks & PageRank) ──
Route::get('/tour/{slug}', [RedirectAndWellKnownController::class, 'legacyTourRedirect']);
Route::get('/tours/{slug}', [RedirectAndWellKnownController::class, 'legacyTourRedirect']);
Route::redirect('/morning-desert-safari', '/morning-desert-safari-dubai', 301);
Route::redirect('/overnight-desert-safari', '/overnight-desert-safari-dubai', 301);
Route::redirect('/evening-desert-safari', '/evening-desert-safari-dubai', 301);
Route::redirect('/copy-of-dubai-city-tour-1', '/dubai-city-tour', 301);
Route::redirect('/blogs', '/blog', 301);
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/feed.xml', [BlogController::class, 'feed'])->name('blog.feed');
Route::get('/feed.xml', [BlogController::class, 'feed'])->name('feed.unified');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');

// Knowledge Portal & Wiki
Route::get('/wiki', [WikiController::class, 'index'])->name('wiki.index');
Route::get('/wiki/glossary', [WikiController::class, 'glossary'])->name('wiki.glossary');
Route::get('/wiki/search', [WikiController::class, 'search'])->name('wiki.search');
Route::get('/wiki/{pillarSlug}', [WikiController::class, 'pillar'])->name('wiki.pillar');
Route::get('/wiki/{pillarSlug}/{articleSlug}', [WikiController::class, 'article'])->name('wiki.article');

Route::get('/thankyou', [BookingController::class, 'thankyou'])->name('booking.thankyou');
Route::get('/payment-cancel', [BookingController::class, 'paymentCancel'])->name('booking.cancel');
Route::post('/booking/draft', [BookingController::class, 'saveDraft'])->middleware('throttle:20,1')->name('booking.draft');
Route::get('/checkout/{reference}', [BookingController::class, 'recoverCheckout'])->name('booking.recover');
Route::post('/checkout/{reference}', [BookingController::class, 'processRecoverCheckout'])->middleware('throttle:15,1')->name('booking.recover.process');
Route::get('/booking/{reference}/voucher', [VoucherController::class, 'show'])->name('booking.voucher');
Route::get('/booking/{reference}/ticket-pdf', [VoucherController::class, 'downloadPdf'])->name('booking.ticket.pdf');
Route::get('/booking/{reference}/voucher-pdf', [VoucherController::class, 'downloadPdf'])->name('booking.voucher.pdf');
Route::get('/booking/{reference}/waiver/{token}', [BookingWaiverController::class, 'show'])->middleware('throttle:30,1')->name('booking.waiver.show');
Route::post('/booking/{reference}/waiver/{token}', [BookingWaiverController::class, 'store'])->middleware('throttle:15,1')->name('booking.waiver.store');

// ── Guest Self-Service "Manage My Booking" Portal ──────────────────────────
Route::get('/manage-booking', [ManageBookingController::class, 'showLookup'])->name('booking.manage.lookup');
Route::post('/manage-booking/lookup', [ManageBookingController::class, 'verifyLookup'])->middleware('throttle:15,1')->name('booking.manage.verify');
Route::get('/manage-booking/{reference}/{token}', [ManageBookingController::class, 'show'])->middleware('throttle:30,1')->name('booking.manage.show');
Route::post('/manage-booking/{reference}/{token}/pickup', [ManageBookingController::class, 'updatePickup'])->middleware('throttle:15,1')->name('booking.manage.update-pickup');
Route::post('/manage-booking/{reference}/{token}/addons', [ManageBookingController::class, 'addAddons'])->middleware('throttle:15,1')->name('booking.manage.add-addons');
Route::post('/manage-booking/{reference}/{token}/reschedule', [ManageBookingController::class, 'reschedule'])->middleware('throttle:10,1')->name('booking.manage.reschedule');
Route::post('/manage-booking/{reference}/{token}/cancel', [ManageBookingController::class, 'cancel'])->middleware('throttle:10,1')->name('booking.manage.cancel');
Route::get('/manage-booking/{reference}/{token}/tax-invoice', [ManageBookingController::class, 'downloadInvoice'])->middleware('throttle:20,1')->name('booking.manage.invoice');
Route::get('/review/{ref}', [PageController::class, 'reviewRate'])->name('review.rate');
Route::post('/review/{ref}', [PageController::class, 'submitReview'])->middleware('throttle:10,1')->name('review.submit');
Route::post('/review/{ref}/feedback', [PageController::class, 'submitFeedback'])->middleware('throttle:10,1')->name('review.feedback');
Route::redirect('/submit-review', '/review/guest', 301);
Route::redirect('/review', '/review/guest', 301);

// ── Admin CMS Panel (Guarded by auth & strict no-cache headers) ──────────────
Route::middleware(['auth', AdminNoCacheMiddleware::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard.alias');
    Route::get('/analytics', [AdminDashboardController::class, 'analytics'])->name('analytics.index');
    Route::get('/analytics/live-visitors', [AdminDashboardController::class, 'liveVisitorsHub'])->name('analytics.live-visitors');
    Route::get('/analytics/recordings', [AdminSessionRecordingController::class, 'index'])->name('analytics.recordings.index');
    Route::get('/analytics/recordings/{id}/events', [AdminSessionRecordingController::class, 'events'])->name('analytics.recordings.events');
    Route::post('/analytics/recordings/{id}/toggle-star', [AdminSessionRecordingController::class, 'toggleStar'])->name('analytics.recordings.toggle-star');
    Route::delete('/analytics/recordings/{id}', [AdminSessionRecordingController::class, 'destroy'])->name('analytics.recordings.destroy');
    Route::post('/analytics/recordings/purge', [AdminSessionRecordingController::class, 'purge'])->name('analytics.recordings.purge');
    Route::post('/analytics/recordings/settings', [AdminSessionRecordingController::class, 'updateSettings'])->name('analytics.recordings.settings');
    Route::get('/analytics/heatmaps', [AdminHeatmapController::class, 'index'])->name('analytics.heatmaps.index');
    Route::get('/analytics/heatmaps/data', [AdminHeatmapController::class, 'getData'])->name('analytics.heatmaps.data');
    Route::post('/analytics/heatmaps/purge', [AdminHeatmapController::class, 'purge'])->name('analytics.heatmaps.purge');
    Route::post('/analytics/heatmaps/settings', [AdminHeatmapController::class, 'updateSettings'])->name('analytics.heatmaps.settings');
    Route::get('/active-visitors', [AdminDashboardController::class, 'activeVisitors'])->name('active-visitors');
    Route::get('/api/visitor-journey', [AdminDashboardController::class, 'visitorJourney'])->name('api.visitor-journey.query');
    Route::get('/api/visitor-journey/{sessionId?}', [AdminDashboardController::class, 'visitorJourney'])->name('api.visitor-journey')->where('sessionId', '.*');
    Route::post('/api/visitors/quick-ignore', [AdminDashboardController::class, 'quickIgnoreVisitor'])->name('api.visitors.quick-ignore');
    Route::post('/api/visitors/quick-block', [AdminDashboardController::class, 'quickBlockVisitor'])->name('api.visitors.quick-block');
    Route::get('/api/kpis', [AdminDashboardController::class, 'liveKpis'])->name('api.kpis');
    Route::get('/api/bookings-stats', [AdminBookingController::class, 'liveStats'])->name('api.bookings.stats');
    Route::get('/api/spotlight', [AdminSpotlightController::class, 'search'])->name('api.spotlight');
    Route::post('/quick-payment', [AdminDashboardController::class, 'createQuickPayment'])->name('quick-payment');

    // Tours, Tiers, Addons, and Pricing
    Route::resource('tours', AdminTourController::class)->except(['show']);
    Route::post('/tours/{id}/toggle-status', [AdminTourController::class, 'toggleStatus'])->name('tours.toggle-status');
    Route::post('/tours/{id}/itinerary', [AdminTourController::class, 'addItinerary'])->name('tours.itinerary.add');
    Route::post('/itinerary/{id}/update', [AdminTourController::class, 'updateItinerary'])->name('tours.itinerary.update');
    Route::post('/itinerary/{id}/delete', [AdminTourController::class, 'deleteItinerary'])->name('tours.itinerary.delete');
    Route::post('/content-items/create', [AdminTourController::class, 'addContentItem'])->name('tours.content-items.create');
    Route::put('/content-items/{id}', [AdminTourController::class, 'updateContentItem'])->name('tours.content-items.update');
    Route::delete('/content-items/{id}', [AdminTourController::class, 'deleteContentItem'])->name('tours.content-items.destroy');
    Route::post('/tours/{id}/content', [AdminTourController::class, 'setTourContent'])->name('tours.content.set');
    Route::post('/categories/create', [AdminTourController::class, 'addCategory'])->name('categories.create');
    Route::post('/categories/rename', [AdminTourController::class, 'renameCategory'])->name('categories.rename');
    Route::put('/categories/{id}', [AdminTourController::class, 'updateCategory'])->name('categories.update');
    Route::delete('/categories/{id}', [AdminTourController::class, 'deleteCategory'])->name('categories.destroy');
    Route::get('/tiers', [AdminTourController::class, 'tiers'])->name('tiers.index');
    Route::post('/tiers', [AdminTourController::class, 'storeTier'])->name('tiers.store');
    Route::match(['post', 'put'], '/tiers/{id}/update', [AdminTourController::class, 'updateTier'])->name('tiers.update');
    Route::delete('/tiers/{id}', [AdminTourController::class, 'deleteTier'])->name('tiers.destroy');

    // Experience at a Glance Trust Badges CRUD
    Route::get('/tour-badges', [AdminTourBadgeController::class, 'index'])->name('tour-badges.index');
    Route::post('/tour-badges', [AdminTourBadgeController::class, 'store'])->name('tour-badges.store');
    Route::put('/tour-badges/{id}', [AdminTourBadgeController::class, 'update'])->name('tour-badges.update');
    Route::delete('/tour-badges/{id}', [AdminTourBadgeController::class, 'destroy'])->name('tour-badges.destroy');
    Route::post('/tour-badges/{id}/toggle-status', [AdminTourBadgeController::class, 'toggleStatus'])->name('tour-badges.toggle-status');

    Route::get('/addons', [AdminTourController::class, 'addons'])->name('addons.index');
    Route::post('/addons', [AdminTourController::class, 'storeAddon'])->name('addons.store');
    Route::post('/addons/{id}/update', [AdminTourController::class, 'updateAddon'])->name('addons.update');
    Route::delete('/addons/{id}', [AdminTourController::class, 'deleteAddon'])->name('addons.destroy');

    Route::get('/pricing', [AdminTourController::class, 'pricing'])->name('pricing.index');
    Route::post('/pricing/update', [AdminTourController::class, 'updatePricing'])->name('pricing.update');

    // Bookings & WhatsApp Leads
    Route::get('/bookings/drafts', [AdminBookingController::class, 'drafts'])->name('bookings.drafts');
    Route::get('/bookings/drafts/export', [AdminBookingController::class, 'exportDraftsCsv'])->name('bookings.drafts.export');
    Route::post('/bookings/drafts/consolidate', [AdminBookingController::class, 'consolidateDrafts'])->name('bookings.drafts.consolidate');
    Route::post('/bookings/drafts/{id}/convert', [AdminBookingController::class, 'convertDraft'])->name('bookings.drafts.convert');
    Route::get('/bookings/drafts/{id}/preview-recovery', [AdminBookingController::class, 'previewDraftRecovery'])->name('bookings.drafts.preview-recovery');
    Route::post('/bookings/drafts/{id}/send-recovery', [AdminBookingController::class, 'sendDraftRecovery'])->name('bookings.drafts.send-recovery');
    Route::delete('/bookings/drafts/{id}', [AdminBookingController::class, 'destroyDraft'])->name('bookings.drafts.destroy');
    Route::post('/bookings/drafts/bulk-action', [AdminBookingController::class, 'bulkDraftsAction'])->name('bookings.drafts.bulk');
    Route::get('/bookings/export/csv', [AdminBookingController::class, 'exportCsv'])->name('bookings.export');
    Route::post('/bookings/bulk-action', [AdminBookingController::class, 'bulkAction'])->name('bookings.bulk');
    Route::resource('bookings', AdminBookingController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
    Route::post('/bookings/{id}/payment-link', [AdminBookingController::class, 'createPaymentLink'])->name('bookings.payment-link');
    Route::post('/bookings/{id}/resend-payment', [AdminBookingController::class, 'resendPaymentEmail'])->name('bookings.resend-payment');
    Route::post('/bookings/{id}/resend-confirmation', [AdminBookingController::class, 'resendConfirmationEmail'])->name('bookings.resend-confirmation');
    Route::get('/bookings/{id}/ticket', [AdminBookingController::class, 'downloadTicket'])->name('bookings.ticket');

    // Daily Tour Operations & Driver Dispatch Manifest
    Route::get('/operations', [AdminOperationsController::class, 'index'])->name('operations.index');
    Route::post('/operations/auto-dispatch', [AdminOperationsController::class, 'autoDispatch'])->name('operations.auto-dispatch');
    Route::post('/operations/{id}/assign-driver', [AdminOperationsController::class, 'assignDriver'])->name('operations.assign-driver');
    Route::post('/operations/batch-assign', [AdminOperationsController::class, 'batchAssign'])->name('operations.batch-assign');
    Route::post('/operations/{id}/update-status', [AdminOperationsController::class, 'updatePickupStatus'])->name('operations.update-status');
    Route::get('/operations/reports', [AdminOperationsController::class, 'reports'])->name('operations.reports');
    Route::get('/operations/reports/export', [AdminOperationsController::class, 'exportReportsCsv'])->name('operations.reports.export');
    Route::get('/operations/export/csv', [AdminOperationsController::class, 'exportManifest'])->name('operations.export');

    // Enterprise Business Intelligence & Reporting Hub
    Route::get('/reports', [AdminReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export/csv', [AdminReportController::class, 'exportCsv'])->name('reports.export.csv');
    Route::get('/reports/print', [AdminReportController::class, 'printView'])->name('reports.print');

    // Safari Drivers Management
    Route::resource('drivers', AdminDriverController::class);
    Route::post('/drivers/{id}/toggle-status', [AdminDriverController::class, 'toggleStatus'])->name('drivers.toggle-status');
    Route::get('/drivers/{id}/run-sheet', [AdminDriverController::class, 'runSheet'])->name('drivers.run-sheet');

    // Safari Fleet & Vehicles Management
    Route::resource('vehicles', AdminVehicleController::class);
    Route::post('/vehicles/{id}/toggle-status', [AdminVehicleController::class, 'toggleStatus'])->name('vehicles.toggle-status');

    Route::get('/whatsapp-leads/export/csv', [AdminWhatsappController::class, 'exportCsv'])->name('whatsapp.export');
    Route::post('/whatsapp-leads/bulk-action', [AdminWhatsappController::class, 'bulkAction'])->name('whatsapp.bulk');
    Route::post('/whatsapp-leads/{id}/mark-read', [AdminWhatsappController::class, 'markRead'])->name('whatsapp.mark-read');
    Route::post('/whatsapp-leads/{id}/toggle-read', [AdminWhatsappController::class, 'toggleRead'])->name('whatsapp.toggle-read');
    Route::post('/whatsapp-leads/{id}/refresh-telemetry', [AdminWhatsappController::class, 'refreshTelemetry'])->name('whatsapp.refresh-telemetry');
    Route::delete('/whatsapp-leads/{id}', [AdminWhatsappController::class, 'destroy'])->name('whatsapp.destroy');
    Route::get('/whatsapp-leads', [AdminWhatsappController::class, 'index'])->name('whatsapp.leads');
    Route::get('/whatsapp', [AdminWhatsappController::class, 'index'])->name('whatsapp.index');
    Route::get('/whatsapp/leads', [AdminWhatsappController::class, 'index'])->name('whatsapp.leads.alias');
    Route::get('/whatsapp-settings', [AdminWhatsappController::class, 'settings'])->name('whatsapp.settings');
    Route::post('/whatsapp-settings/update', [AdminWhatsappController::class, 'updateSettings'])->name('whatsapp.settings.update');

    // ── Universal Meta WhatsApp Business Cloud API (v25.0) Hub, Inbox & Automations ──
    Route::get('/whatsapp-cloud', [AdminWhatsappCloudController::class, 'index'])->name('whatsapp-cloud.index');
    Route::post('/whatsapp-cloud/accounts', [AdminWhatsappCloudController::class, 'storeAccount'])->name('whatsapp-cloud.accounts.store');
    Route::put('/whatsapp-cloud/accounts/{id}', [AdminWhatsappCloudController::class, 'updateAccount'])->whereNumber('id')->name('whatsapp-cloud.accounts.update');
    Route::post('/whatsapp-cloud/accounts/{id}/toggle', [AdminWhatsappCloudController::class, 'toggleAccount'])->whereNumber('id')->name('whatsapp-cloud.accounts.toggle');
    Route::post('/whatsapp-cloud/accounts/{id}/set-default', [AdminWhatsappCloudController::class, 'setDefaultAccount'])->whereNumber('id')->name('whatsapp-cloud.accounts.set-default');
    Route::post('/whatsapp-cloud/accounts/{id}/test', [AdminWhatsappCloudController::class, 'testAccountHealth'])->whereNumber('id')->name('whatsapp-cloud.accounts.test');
    Route::post('/whatsapp-cloud/accounts/{id}/rotate-verify-token', [AdminWhatsappCloudController::class, 'rotateVerifyToken'])->whereNumber('id')->name('whatsapp-cloud.accounts.rotate-verify-token');
    Route::delete('/whatsapp-cloud/accounts/{id}', [AdminWhatsappCloudController::class, 'destroyAccount'])->whereNumber('id')->name('whatsapp-cloud.accounts.destroy');
    Route::post('/whatsapp-cloud/templates/sync', [AdminWhatsappCloudController::class, 'syncTemplates'])->name('whatsapp-cloud.templates.sync');
    Route::post('/whatsapp-cloud/templates', [AdminWhatsappCloudController::class, 'storeTemplate'])->name('whatsapp-cloud.templates.store');
    Route::put('/whatsapp-cloud/templates/{id}', [AdminWhatsappCloudController::class, 'updateTemplate'])->whereNumber('id')->name('whatsapp-cloud.templates.update');
    Route::post('/whatsapp-cloud/templates/{id}/submit', [AdminWhatsappCloudController::class, 'submitTemplate'])->whereNumber('id')->name('whatsapp-cloud.templates.submit');
    Route::delete('/whatsapp-cloud/templates/{id}', [AdminWhatsappCloudController::class, 'destroyTemplate'])->whereNumber('id')->name('whatsapp-cloud.templates.destroy');
    Route::post('/whatsapp-cloud/automations/seed-starters', [AdminWhatsappCloudController::class, 'seedStarterRules'])->name('whatsapp-cloud.automations.seed');
    Route::post('/whatsapp-cloud/automations', [AdminWhatsappCloudController::class, 'storeRule'])->name('whatsapp-cloud.automations.store');
    Route::put('/whatsapp-cloud/automations/{id}', [AdminWhatsappCloudController::class, 'updateRule'])->whereNumber('id')->name('whatsapp-cloud.automations.update');
    Route::post('/whatsapp-cloud/automations/{id}/toggle', [AdminWhatsappCloudController::class, 'toggleRule'])->whereNumber('id')->name('whatsapp-cloud.automations.toggle');
    Route::delete('/whatsapp-cloud/automations/{id}', [AdminWhatsappCloudController::class, 'destroyRule'])->whereNumber('id')->name('whatsapp-cloud.automations.destroy');
    Route::get('/whatsapp-cloud/inbox/{id}', [AdminWhatsappCloudController::class, 'showConversation'])->whereNumber('id')->name('whatsapp-cloud.inbox.show');
    Route::post('/whatsapp-cloud/inbox/{id}/status', [AdminWhatsappCloudController::class, 'updateConversationStatus'])->whereNumber('id')->name('whatsapp-cloud.inbox.status');
    Route::post('/whatsapp-cloud/inbox/{id}/toggle-opt-out', [AdminWhatsappCloudController::class, 'toggleConversationOptOut'])->whereNumber('id')->name('whatsapp-cloud.inbox.toggle-opt-out');
    Route::post('/whatsapp-cloud/send', [AdminWhatsappCloudController::class, 'sendMessage'])->name('whatsapp-cloud.send');

    // FAQs, Reviews, and Inquiries
    Route::resource('faqs', AdminFaqController::class)->except(['create', 'show', 'edit']);
    Route::post('/faqs/{id}/toggle-status', [AdminFaqController::class, 'toggleStatus'])->name('faqs.toggle-status');
    Route::post('/reviews/sync-google', [AdminReviewController::class, 'syncGoogle'])->name('reviews.sync-google');
    Route::post('/reviews/sync-tripadvisor', [AdminReviewController::class, 'syncTripAdvisor'])->name('reviews.sync-tripadvisor');
    Route::post('/reviews/sync-settings', [AdminReviewController::class, 'updateSyncSettings'])->name('reviews.sync-settings');
    Route::resource('reviews', AdminReviewController::class)->except(['create', 'show', 'edit']);
    Route::post('/reviews/{id}/toggle-status', [AdminReviewController::class, 'toggleStatus'])->name('reviews.toggle-status');

    // Customer Video Reviews Management (SEO, AISEO, Placements & Transcripts)
    Route::get('/video-reviews', [AdminVideoReviewController::class, 'index'])->name('video-reviews.index');
    Route::post('/video-reviews/analyze', [AdminVideoReviewController::class, 'analyze'])->name('video-reviews.analyze');
    Route::post('/video-reviews', [AdminVideoReviewController::class, 'store'])->name('video-reviews.store');
    Route::put('/video-reviews/{id}', [AdminVideoReviewController::class, 'update'])->name('video-reviews.update');
    Route::delete('/video-reviews/{id}', [AdminVideoReviewController::class, 'destroy'])->name('video-reviews.destroy');
    Route::post('/video-reviews/{id}/toggle-placement', [AdminVideoReviewController::class, 'togglePlacement'])->name('video-reviews.toggle-placement');
    Route::post('/video-reviews/{id}/toggle-status', [AdminVideoReviewController::class, 'toggleStatus'])->name('video-reviews.toggle-status');
    Route::get('/inquiries/export/csv', [AdminDashboardController::class, 'exportInquiriesCsv'])->name('inquiries.export');
    Route::post('/inquiries/bulk-action', [AdminDashboardController::class, 'bulkInquiriesAction'])->name('inquiries.bulk');
    Route::post('/inquiries/scan-purge-spam', [AdminDashboardController::class, 'scanAndPurgeSpam'])->name('inquiries.scan-purge-spam');
    Route::get('/inquiries', [AdminDashboardController::class, 'inquiries'])->name('inquiries.index');
    Route::get('/inquiries/{id}', [AdminDashboardController::class, 'viewInquiry'])->name('inquiries.show');
    Route::post('/inquiries/{id}/mark-read', [AdminDashboardController::class, 'markInquiryRead'])->name('inquiries.mark-read');
    Route::post('/inquiries/{id}/status', [AdminDashboardController::class, 'updateInquiryStatus'])->name('inquiries.status');
    Route::post('/inquiries/{id}/mark-spam', [AdminDashboardController::class, 'markInquirySpam'])->name('inquiries.mark-spam');
    Route::post('/inquiries/{id}/restore-spam', [AdminDashboardController::class, 'restoreInquirySpam'])->name('inquiries.restore-spam');
    Route::delete('/inquiries/{id}', [AdminDashboardController::class, 'deleteInquiry'])->name('inquiries.destroy');

    // Unified Media Library & Asset Management (Images & Videos)
    Route::get('/media', [AdminMediaController::class, 'index'])->name('media.index');
    Route::get('/media/picker-items', [AdminMediaController::class, 'pickerItems'])->name('media.picker-items');
    Route::post('/media/upload', [AdminMediaController::class, 'upload'])->name('media.upload');
    Route::post('/media/check-duplicate', [AdminMediaController::class, 'checkDuplicate'])->name('media.check-duplicate');
    Route::post('/media/inspect-optimization', [AdminMediaController::class, 'inspectOptimization'])->name('media.inspect-optimization');
    Route::get('/media/{id}/details', [AdminMediaController::class, 'details'])->name('media.details');
    Route::post('/media/{id}/update', [AdminMediaController::class, 'update'])->name('media.update');
    Route::post('/media/{id}/replace', [AdminMediaController::class, 'replace'])->name('media.replace');
    Route::delete('/media/{id}', [AdminMediaController::class, 'destroy'])->name('media.destroy');
    Route::post('/media/sync-existing', [AdminMediaController::class, 'syncExisting'])->name('media.sync-existing');
    Route::post('/media/bulk-action', [AdminMediaController::class, 'bulkAction'])->name('media.bulk-action');

    // Blog CMS
    Route::resource('blogs', AdminBlogController::class)->except(['show']);
    Route::post('/blogs/{id}/toggle-status', [AdminBlogController::class, 'toggleStatus'])->name('blogs.toggle-status');
    Route::post('/blogs/{id}/faqs', [AdminBlogController::class, 'storeFaq'])->name('blogs.faqs.store');
    Route::put('/blogs/faqs/{faqId}', [AdminBlogController::class, 'updateFaq'])->name('blogs.faqs.update');
    Route::delete('/blogs/faqs/{faqId}', [AdminBlogController::class, 'destroyFaq'])->name('blogs.faqs.destroy');
    Route::resource('blog-categories', AdminBlogCategoryController::class)->except(['create', 'show', 'edit']);
    Route::post('/blog-tags', [AdminBlogCategoryController::class, 'storeTag'])->name('blog-tags.store');
    Route::put('/blog-tags/{id}', [AdminBlogCategoryController::class, 'updateTag'])->name('blog-tags.update');
    Route::delete('/blog-tags/{id}', [AdminBlogCategoryController::class, 'destroyTag'])->name('blog-tags.destroy');

    // Wiki & Knowledge Portal CMS
    Route::get('/wiki', [AdminWikiController::class, 'index'])->name('wiki.index');
    Route::get('/wiki/pillars', [AdminWikiController::class, 'pillars'])->name('wiki.pillars');
    Route::post('/wiki/pillars', [AdminWikiController::class, 'storePillar'])->name('wiki.pillars.store');
    Route::put('/wiki/pillars/{id}', [AdminWikiController::class, 'updatePillar'])->name('wiki.pillars.update');
    Route::delete('/wiki/pillars/{id}', [AdminWikiController::class, 'deletePillar'])->name('wiki.pillars.delete');
    Route::get('/wiki/articles/create', [AdminWikiController::class, 'createArticle'])->name('wiki.articles.create');
    Route::post('/wiki/articles', [AdminWikiController::class, 'storeArticle'])->name('wiki.articles.store');
    Route::get('/wiki/articles/{id}/edit', [AdminWikiController::class, 'editArticle'])->name('wiki.articles.edit');
    Route::put('/wiki/articles/{id}', [AdminWikiController::class, 'updateArticle'])->name('wiki.articles.update');
    Route::delete('/wiki/articles/{id}', [AdminWikiController::class, 'deleteArticle'])->name('wiki.articles.delete');
    Route::get('/wiki/glossary', [AdminWikiController::class, 'glossary'])->name('wiki.glossary');
    Route::post('/wiki/glossary', [AdminWikiController::class, 'storeGlossaryTerm'])->name('wiki.glossary.store');
    Route::put('/wiki/glossary/{id}', [AdminWikiController::class, 'updateGlossaryTerm'])->name('wiki.glossary.update');
    Route::delete('/wiki/glossary/{id}', [AdminWikiController::class, 'deleteGlossaryTerm'])->name('wiki.glossary.delete');

    // Coupons & Promo Codes
    Route::get('/coupons/popup-settings', [AdminCouponController::class, 'popupSettings'])->name('coupons.popup-settings');
    Route::post('/coupons/popup-settings', [AdminCouponController::class, 'updatePopupSettings'])->name('coupons.popup-settings.update');
    Route::get('/coupons/export/csv', [AdminCouponController::class, 'exportCsv'])->name('coupons.export');
    Route::post('/coupons/{id}/toggle-status', [AdminCouponController::class, 'toggleStatus'])->name('coupons.toggle-status');
    Route::post('/coupons/{id}/duplicate', [AdminCouponController::class, 'duplicate'])->name('coupons.duplicate');
    Route::get('/coupons/{id}/usages', [AdminCouponController::class, 'usages'])->name('coupons.usages');
    Route::resource('coupons', AdminCouponController::class);

    // Legal Pages Manager
    Route::get('/legal-pages', [AdminLegalController::class, 'index'])->name('legal.index');
    Route::get('/legal', [RedirectAndWellKnownController::class, 'adminLegalRedirect'])->name('legal.alias');
    Route::get('/legal-pages/{id}/edit', [AdminLegalController::class, 'edit'])->name('legal.edit');
    Route::post('/legal-pages/{id}/update', [AdminLegalController::class, 'update'])->name('legal.update');
    Route::post('/legal-pages/{id}/section/add', [AdminLegalController::class, 'addSection'])->name('legal.section.add');
    Route::put('/legal-pages/section/{id}', [AdminLegalController::class, 'updateSection'])->name('legal.section.update');
    Route::post('/legal-pages/section/{sectionId}/item/add', [AdminLegalController::class, 'addItem'])->name('legal.item.add');
    Route::put('/legal-pages/item/{id}', [AdminLegalController::class, 'updateItem'])->name('legal.item.update');
    Route::delete('/legal-pages/section/{id}', [AdminLegalController::class, 'deleteSection'])->name('legal.section.delete');
    Route::delete('/legal-pages/item/{id}', [AdminLegalController::class, 'deleteItem'])->name('legal.item.delete');

    // Pages & Dynamic Content Manager
    Route::get('/pages', [AdminPageController::class, 'index'])->name('pages.index');
    Route::get('/pages/{id}/edit', [AdminPageController::class, 'edit'])->name('pages.edit');
    Route::put('/pages/{id}', [AdminPageController::class, 'update'])->name('pages.update');
    Route::post('/pages/{id}/sections', [AdminPageController::class, 'addSection'])->name('pages.sections.add');
    Route::put('/pages/{pageId}/sections/{sectionId}', [AdminPageController::class, 'updateSection'])->name('pages.sections.update');
    Route::delete('/pages/{pageId}/sections/{sectionId}', [AdminPageController::class, 'deleteSection'])->name('pages.sections.delete');
    Route::post('/pages/{pageId}/sections/{sectionId}/toggle-status', [AdminPageController::class, 'toggleSectionStatus'])->name('pages.sections.toggle-status');

    // Navigation & Menus Manager
    Route::get('/menus', [AdminMenuController::class, 'index'])->name('menus.index');
    Route::post('/menus', [AdminMenuController::class, 'store'])->name('menus.store');
    Route::put('/menus/{id}', [AdminMenuController::class, 'update'])->name('menus.update');
    Route::delete('/menus/{id}', [AdminMenuController::class, 'destroy'])->name('menus.destroy');
    Route::post('/menus/{id}/toggle-status', [AdminMenuController::class, 'toggleStatus'])->name('menus.toggle-status');

    // Admin Profile & Security
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');

    // ── Website Optimization, SEO & Quality Audit Engine ───────────────────
    Route::get('/audit', [AdminAuditController::class, 'index'])->name('audit.index');
    Route::post('/audit/run', [AdminAuditController::class, 'run'])->name('audit.run');
    Route::get('/audit/run/{id}', [AdminAuditController::class, 'show'])->name('audit.show');
    Route::put('/audit/issues/{id}', [AdminAuditController::class, 'updateIssue'])->name('audit.issues.update');
    Route::get('/audit/export/{id}/{format?}', [AdminAuditController::class, 'export'])->name('audit.export');

    // ── Automated Visitor Journey Simulator & E2E Flow Testing ───────────────
    Route::get('/qa-simulator', [AdminSyntheticTestController::class, 'index'])->name('qa-simulator.index');
    Route::post('/qa-simulator/run', [AdminSyntheticTestController::class, 'run'])->name('qa-simulator.run');
    Route::get('/qa-simulator/runs/{id}', [AdminSyntheticTestController::class, 'show'])->name('qa-simulator.show');
    Route::post('/qa-simulator/settings', [AdminSyntheticTestController::class, 'updateSettings'])->name('qa-simulator.settings.update');
    Route::post('/qa-simulator/cleanup-all', [AdminSyntheticTestController::class, 'cleanupAll'])->name('qa-simulator.cleanup-all');
    Route::post('/qa-simulator/runs/{id}/cleanup', [AdminSyntheticTestController::class, 'cleanup'])->name('qa-simulator.cleanup');
    Route::get('/qa-simulator/runs/{id}/export', [AdminSyntheticTestController::class, 'export'])->name('qa-simulator.export');
    Route::delete('/qa-simulator/runs/{id}', [AdminSyntheticTestController::class, 'destroy'])->name('qa-simulator.destroy');

    // ── Autonomous Intelligent Blog Studio (UAE Trends + Niche Keywords + Multi-Language RTL) ──
    Route::get('/blog-automation', [AdminAutoBlogController::class, 'index'])->name('blog-automation.index');
    Route::get('/blog-automation/runs/{id}', [AdminAutoBlogController::class, 'showRun'])->name('blog-automation.runs.show');
    Route::post('/blog-automation/run', [AdminAutoBlogController::class, 'startRun'])->name('blog-automation.run');
    Route::post('/blog-automation/runs/{id}/step', [AdminAutoBlogController::class, 'stepRun'])->name('blog-automation.runs.step');
    Route::post('/blog-automation/runs/{id}/resume', [AdminAutoBlogController::class, 'resumeRun'])->name('blog-automation.runs.resume');
    Route::post('/blog-automation/runs/{id}/approve', [AdminAutoBlogController::class, 'approveRun'])->name('blog-automation.runs.approve');
    Route::delete('/blog-automation/runs/{id}', [AdminAutoBlogController::class, 'deleteRun'])->name('blog-automation.runs.destroy');
    Route::post('/blog-automation/toggle-master', [AdminAutoBlogController::class, 'toggleMaster'])->name('blog-automation.toggle-master');
    Route::post('/blog-automation/trends/refresh', [AdminAutoBlogController::class, 'refreshTrends'])->name('blog-automation.trends.refresh');
    Route::post('/blog-automation/trends/{id}/pin', [AdminAutoBlogController::class, 'togglePinTrend'])->name('blog-automation.trends.pin');
    Route::post('/blog-automation/trends/{id}/block', [AdminAutoBlogController::class, 'toggleBlockTrend'])->name('blog-automation.trends.block');
    Route::post('/blog-automation/keywords', [AdminAutoBlogController::class, 'storeKeyword'])->name('blog-automation.keywords.store');
    Route::post('/blog-automation/keywords/bulk', [AdminAutoBlogController::class, 'bulkImportKeywords'])->name('blog-automation.keywords.bulk');
    Route::post('/blog-automation/keywords/{id}/toggle', [AdminAutoBlogController::class, 'toggleKeyword'])->name('blog-automation.keywords.toggle');
    Route::delete('/blog-automation/keywords/{id}', [AdminAutoBlogController::class, 'destroyKeyword'])->name('blog-automation.keywords.destroy');
    Route::post('/blog-automation/settings', [AdminAutoBlogController::class, 'updateSettings'])->name('blog-automation.settings.update');
    Route::post('/blog-automation/test-llm', [AdminAutoBlogController::class, 'testLlm'])->name('blog-automation.test-llm');
    Route::post('/blog-automation/test-stock', [AdminAutoBlogController::class, 'testStock'])->name('blog-automation.test-stock');

    // Integrations & Portal Settings (General, SEO, Marketing, Google, Meta, Currency, Cache)
    Route::get('/settings', [AdminSettingController::class, 'general'])->name('settings.index');
    Route::get('/settings/general', [AdminSettingController::class, 'general'])->name('settings.general');
    Route::get('/settings/seo', [AdminSettingController::class, 'seo'])->name('settings.seo');
    Route::get('/settings/redirects', [AdminRedirectController::class, 'index'])->name('settings.redirects.index');
    Route::post('/settings/redirects', [AdminRedirectController::class, 'store'])->name('settings.redirects.store');
    Route::put('/settings/redirects/{id}', [AdminRedirectController::class, 'update'])->name('settings.redirects.update');
    Route::delete('/settings/redirects/{id}', [AdminRedirectController::class, 'destroy'])->name('settings.redirects.destroy');
    Route::get('/api/redirects/test', [AdminRedirectController::class, 'test'])->name('api.redirects.test');
    Route::post('/settings/indexnow/ping', [AdminSettingController::class, 'pingIndexNow'])->name('settings.indexnow.ping');
    Route::get('/settings/marketing', [AdminSettingController::class, 'marketing'])->name('settings.marketing');
    Route::get('/settings/google', [AdminSettingController::class, 'google'])->name('settings.google');
    Route::post('/settings/google/test-event', [AdminSettingController::class, 'sendGoogleTestEvent'])->name('settings.google.test-event');
    Route::post('/settings/google/tags', [AdminGoogleTagController::class, 'store'])->name('settings.google.tags.store');
    Route::put('/settings/google/tags/{googleTag}', [AdminGoogleTagController::class, 'update'])->name('settings.google.tags.update');
    Route::post('/settings/google/tags/{googleTag}/toggle', [AdminGoogleTagController::class, 'toggle'])->name('settings.google.tags.toggle');
    Route::post('/settings/google/tags/{googleTag}/set-primary', [AdminGoogleTagController::class, 'setPrimary'])->name('settings.google.tags.set-primary');
    Route::delete('/settings/google/tags/{googleTag}', [AdminGoogleTagController::class, 'destroy'])->name('settings.google.tags.destroy');
    Route::post('/settings/google/tags/parse-snippet', [AdminGoogleTagController::class, 'parseSnippet'])->name('settings.google.tags.parse-snippet');
    Route::get('/settings/gttd', [AdminSettingController::class, 'gttd'])->name('settings.gttd');
    Route::post('/settings/gttd/flush-cache', [AdminSettingController::class, 'flushGttdCache'])->name('settings.gttd.flush-cache');
    Route::get('/settings/meta', [AdminSettingController::class, 'meta'])->name('settings.meta');
    Route::post('/settings/meta/test-event', [AdminSettingController::class, 'sendMetaTestEvent'])->name('settings.meta.test-event');
    Route::get('/settings/currency', [AdminSettingController::class, 'currency'])->name('settings.currency');
    Route::get('/settings/notifications', [AdminSettingController::class, 'notifications'])->name('settings.notifications');
    Route::post('/settings/notifications', [AdminSettingController::class, 'updateNotifications'])->name('settings.notifications.update');
    Route::post('/settings/notifications/test', [AdminSettingController::class, 'sendTestNotification'])->name('settings.notifications.test');
    Route::post('/settings/notifications/purge-test-bookings', [AdminSettingController::class, 'purgeTestBookings'])->name('settings.notifications.purge-test-bookings');

    // ── Security Firewall & IP Analytics Filters ─────────────────────────────
    Route::get('/security/ip-rules', [AdminSecurityController::class, 'index'])->name('security.ip-rules');
    Route::post('/security/ip-rules', [AdminSecurityController::class, 'storeRule'])->name('security.ip-rules.store');
    Route::post('/security/ip-rules/quick-ignore', [AdminSecurityController::class, 'quickIgnoreCurrentIp'])->name('security.ip-rules.quick-ignore');
    Route::post('/security/ip-rules/{id}/toggle-mode', [AdminSecurityController::class, 'toggleRuleMode'])->name('security.ip-rules.toggle-mode');
    Route::post('/security/ip-rules/{id}/toggle-status', [AdminSecurityController::class, 'toggleRuleStatus'])->name('security.ip-rules.toggle-status');
    Route::put('/security/ip-rules/{id}', [AdminSecurityController::class, 'updateRule'])->name('security.ip-rules.update');
    Route::delete('/security/ip-rules/{id}', [AdminSecurityController::class, 'destroyRule'])->name('security.ip-rules.destroy');
    Route::post('/security/ip-rules/purge-logs', [AdminSecurityController::class, 'purgeLogs'])->name('security.ip-rules.purge-logs');
    Route::post('/security/unblock-requests/{id}/approve', [AdminSecurityController::class, 'approveUnblockRequest'])->name('security.unblock-requests.approve');
    Route::post('/security/unblock-requests/{id}/reject', [AdminSecurityController::class, 'rejectUnblockRequest'])->name('security.unblock-requests.reject');
    Route::delete('/security/unblock-requests/{id}', [AdminSecurityController::class, 'destroyUnblockRequest'])->name('security.unblock-requests.destroy');
    Route::post('/security/spam-events/purge', [AdminSecurityController::class, 'purgeSpamEvents'])->name('security.spam-events.purge');
    Route::post('/security/verified-emails', [AdminSecurityController::class, 'storeVerifiedEmail'])->name('security.verified-emails.store');
    Route::delete('/security/verified-emails/{id}', [AdminSecurityController::class, 'destroyVerifiedEmail'])->name('security.verified-emails.destroy');

    // ── Multi-Language & Locales Management ──────────────────────────────────
    Route::get('/settings/languages', [AdminLanguageController::class, 'index'])->name('settings.languages');
    Route::post('/settings/languages', [AdminLanguageController::class, 'store'])->name('settings.languages.store');
    Route::put('/settings/languages/{id}', [AdminLanguageController::class, 'update'])->name('settings.languages.update');
    Route::delete('/settings/languages/{id}', [AdminLanguageController::class, 'destroy'])->name('settings.languages.destroy');
    Route::post('/settings/languages/{id}/toggle-status', [AdminLanguageController::class, 'toggleStatus'])->name('settings.languages.toggle-status');

    // ── Translation Services APIs ───────────────────────────────────────────
    Route::get('/settings/translations', [AdminTranslationSettingController::class, 'index'])->name('settings.translations');
    Route::post('/settings/translations', [AdminTranslationSettingController::class, 'update'])->name('settings.translations.update');
    Route::post('/settings/translations/test', [AdminTranslationSettingController::class, 'testConnection'])->name('settings.translations.test');
    Route::post('/settings/translations/translate-catalog', [AdminTranslationSettingController::class, 'translateCatalog'])->name('settings.translations.translate-catalog');

    // ── In-Form Auto-Translate AJAX API ─────────────────────────────────────
    Route::post('/api/translate', [AdminTranslationApiController::class, 'translate'])->name('api.translate');

    Route::post('/settings/update', [AdminSettingController::class, 'update'])->name('settings.update');
    Route::post('/settings/sync-currency', [AdminSettingController::class, 'syncExchangeRates'])->name('settings.sync-currency');
    Route::post('/clear-cache', [AdminSettingController::class, 'clearCache'])->name('clear-cache');
    Route::post('/run-migrations', [AdminSettingController::class, 'runMigrations'])->name('run-migrations');

    // ── Email Marketing: Subscribers & Audience Lists ───────────────────────
    Route::get('/subscribers/export', [AdminSubscriberController::class, 'exportCsv'])->name('subscribers.export');
    Route::post('/subscribers/import', [AdminSubscriberController::class, 'importCsv'])->name('subscribers.import');
    Route::post('/subscribers/bulk', [AdminSubscriberController::class, 'bulkAction'])->name('subscribers.bulk');
    Route::post('/subscribers/{id}/toggle-status', [AdminSubscriberController::class, 'toggleStatus'])->name('subscribers.toggle-status');
    Route::resource('subscribers', AdminSubscriberController::class);

    // ── Email Marketing: Audience Groups / Segments ─────────────────────────
    Route::resource('subscriber-groups', AdminSubscriberGroupController::class);

    // ── Email Marketing: Responsive Templates ───────────────────────────────
    Route::get('/email-templates/{id}/preview', [AdminEmailTemplateController::class, 'preview'])->name('email-templates.preview');
    Route::resource('email-templates', AdminEmailTemplateController::class);

    // ── Email Marketing: Campaigns & Analytics ──────────────────────────────
    Route::post('/campaigns/send-test', [AdminEmailCampaignController::class, 'sendDraftTest'])->name('campaigns.send-draft-test');
    Route::post('/campaigns/{id}/send', [AdminEmailCampaignController::class, 'send'])->name('campaigns.send');
    Route::post('/campaigns/{id}/send-test', [AdminEmailCampaignController::class, 'sendTest'])->name('campaigns.send-test');
    Route::resource('campaigns', AdminEmailCampaignController::class);

    // ── Google Ads Customer Match, Automated Data Manager Sync, OCI & Meta Audience Hub ──
    Route::get('/marketing/customer-match', [AdminCustomerMatchController::class, 'index'])->name('customer-match.index');
    Route::get('/marketing/customer-match/preview-csv', [AdminCustomerMatchController::class, 'previewCsv'])->name('customer-match.preview');
    Route::get('/marketing/customer-match/export', [AdminCustomerMatchController::class, 'exportCsv'])->name('customer-match.export');
    Route::get('/marketing/customer-match/export-oci', [AdminCustomerMatchController::class, 'exportOfflineConversions'])->name('customer-match.export-oci');
    Route::get('/marketing/customer-match/export-retractions', [AdminCustomerMatchController::class, 'exportOfflineRetractions'])->name('customer-match.export-retractions');
    Route::get('/marketing/customer-match/export-meta', [AdminCustomerMatchController::class, 'exportMetaAudience'])->name('customer-match.export-meta');
    Route::post('/marketing/customer-match/suppressions', [AdminCustomerMatchController::class, 'storeSuppression'])->name('customer-match.suppressions.store');
    Route::delete('/marketing/customer-match/suppressions/{id}', [AdminCustomerMatchController::class, 'destroySuppression'])->whereNumber('id')->name('customer-match.suppressions.destroy');
    Route::post('/marketing/customer-match/connections', [AdminCustomerMatchController::class, 'storeConnection'])->name('customer-match.connections.store');
    Route::put('/marketing/customer-match/connections/{id}', [AdminCustomerMatchController::class, 'updateConnection'])->whereNumber('id')->name('customer-match.connections.update');
    Route::post('/marketing/customer-match/connections/{id}/toggle', [AdminCustomerMatchController::class, 'toggleConnection'])->whereNumber('id')->name('customer-match.connections.toggle');
    Route::post('/marketing/customer-match/connections/{id}/rotate-password', [AdminCustomerMatchController::class, 'rotateConnectionPassword'])->whereNumber('id')->name('customer-match.connections.rotate-password');
    Route::post('/marketing/customer-match/connections/{id}/test-feed', [AdminCustomerMatchController::class, 'testConnectionFeed'])->whereNumber('id')->name('customer-match.connections.test-feed');
    Route::post('/marketing/customer-match/connections/{id}/push', [AdminCustomerMatchController::class, 'pushConnectionToApi'])->whereNumber('id')->name('customer-match.connections.push');
    Route::post('/marketing/customer-match/connections/{id}/check-status', [AdminCustomerMatchController::class, 'checkConnectionApiStatus'])->whereNumber('id')->name('customer-match.connections.check-status');
    Route::delete('/marketing/customer-match/connections/{id}', [AdminCustomerMatchController::class, 'destroyConnection'])->whereNumber('id')->name('customer-match.connections.destroy');

    // ── Tour Inventory, Capacity, Cut-Offs & Dynamic Yield Pricing ──────────
    Route::get('/inventory', [AdminInventoryYieldController::class, 'index'])->name('inventory.index');
    Route::post('/inventory/tours/{tour}', [AdminInventoryYieldController::class, 'updateTourSettings'])->name('inventory.tour-settings');
    Route::post('/inventory/availability-rules', [AdminInventoryYieldController::class, 'storeAvailabilityRule'])->name('inventory.availability.store');
    Route::delete('/inventory/availability-rules/{id}', [AdminInventoryYieldController::class, 'destroyAvailabilityRule'])->whereNumber('id')->name('inventory.availability.destroy');
    Route::post('/inventory/pricing-rules', [AdminInventoryYieldController::class, 'storePricingRule'])->name('inventory.pricing.store');
    Route::post('/inventory/pricing-rules/{id}/toggle', [AdminInventoryYieldController::class, 'togglePricingRule'])->whereNumber('id')->name('inventory.pricing.toggle');
    Route::delete('/inventory/pricing-rules/{id}', [AdminInventoryYieldController::class, 'destroyPricingRule'])->whereNumber('id')->name('inventory.pricing.destroy');

    // ── True Net-Profit P&L Ledger, Costing & UAE 5% VAT Tax Invoices ───────
    Route::get('/finance', [AdminFinanceController::class, 'index'])->name('finance.index');
    Route::post('/finance/trn', [AdminFinanceController::class, 'updateTrn'])->name('finance.trn.update');
    Route::post('/finance/cost-rules', [AdminFinanceController::class, 'storeCostRule'])->name('finance.cost-rules.store');
    Route::delete('/finance/cost-rules/{id}', [AdminFinanceController::class, 'destroyCostRule'])->whereNumber('id')->name('finance.cost-rules.destroy');
    Route::get('/finance/bookings/{booking}/tax-invoice', [AdminFinanceController::class, 'downloadTaxInvoice'])->name('finance.invoices.download');
    Route::get('/finance/export-csv', [AdminFinanceController::class, 'exportCsv'])->name('finance.export-csv');

    // ── Unified Customer 360° CRM, WhatsApp SLA Pipeline & Smart Templates ──
    Route::get('/crm/customers', [AdminCustomer360Controller::class, 'index'])->name('crm.customers.index');
    Route::get('/crm/customers/{clusterKey}', [AdminCustomer360Controller::class, 'show'])->name('crm.customers.show');
    Route::post('/crm/whatsapp-leads/{id}/respond', [AdminCustomer360Controller::class, 'respond'])->whereNumber('id')->name('crm.whatsapp.respond');
    Route::post('/crm/whatsapp-leads/{id}/convert-booking', [AdminCustomer360Controller::class, 'convert'])->whereNumber('id')->name('crm.whatsapp.convert');
    Route::post('/crm/whatsapp-templates', [AdminCustomer360Controller::class, 'storeTemplate'])->name('crm.templates.store');
    Route::put('/crm/whatsapp-templates/{id}', [AdminCustomer360Controller::class, 'updateTemplate'])->whereNumber('id')->name('crm.templates.update');
    Route::delete('/crm/whatsapp-templates/{id}', [AdminCustomer360Controller::class, 'destroyTemplate'])->whereNumber('id')->name('crm.templates.destroy');

    // ── B2B Hotel Concierge & Travel Agent Partner Hub ──────────────────────
    Route::get('/partners', [AdminPartnerController::class, 'index'])->name('partners.index');
    Route::post('/partners', [AdminPartnerController::class, 'store'])->name('partners.store');
    Route::put('/partners/{id}', [AdminPartnerController::class, 'update'])->whereNumber('id')->name('partners.update');
    Route::post('/partners/{id}/toggle', [AdminPartnerController::class, 'toggle'])->whereNumber('id')->name('partners.toggle');
    Route::post('/partners/{id}/settle-commissions', [AdminPartnerController::class, 'settle'])->whereNumber('id')->name('partners.settle');

    // ── Platform Extensibility: Scoped API Keys & Outbound HMAC Webhooks ────
    Route::get('/platform/webhooks', [AdminWebhookApiController::class, 'index'])->name('webhooks.index');
    Route::post('/platform/api-keys', [AdminWebhookApiController::class, 'storeApiKey'])->name('webhooks.api-keys.store');
    Route::delete('/platform/api-keys/{id}', [AdminWebhookApiController::class, 'revokeApiKey'])->whereNumber('id')->name('webhooks.api-keys.revoke');
    Route::post('/platform/webhooks', [AdminWebhookApiController::class, 'storeEndpoint'])->name('webhooks.endpoints.store');
    Route::post('/platform/webhooks/{id}/toggle', [AdminWebhookApiController::class, 'toggleEndpoint'])->whereNumber('id')->name('webhooks.endpoints.toggle');
    Route::post('/platform/webhooks/{id}/ping', [AdminWebhookApiController::class, 'pingEndpoint'])->whereNumber('id')->name('webhooks.endpoints.ping');
    Route::delete('/platform/webhooks/{id}', [AdminWebhookApiController::class, 'destroyEndpoint'])->whereNumber('id')->name('webhooks.endpoints.destroy');
    Route::post('/platform/webhook-deliveries/{id}/replay', [AdminWebhookApiController::class, 'replayDelivery'])->whereNumber('id')->name('webhooks.deliveries.replay');

    // ── Embedded Executive AI Operations Copilot & Anomaly Briefing ─────────
    Route::get('/copilot', [AdminCopilotController::class, 'index'])->name('copilot.index');
    Route::post('/api/copilot/ask', [AdminCopilotController::class, 'ask'])->name('copilot.ask');
    Route::post('/copilot/send-briefing', [AdminCopilotController::class, 'sendBriefing'])->name('copilot.send-briefing');

    // ── Mailer & SMTP Server Settings ───────────────────────────────────────
    Route::get('/settings/mail', [AdminMailSettingController::class, 'index'])->name('settings.mail');
    Route::post('/settings/mail', [AdminMailSettingController::class, 'update'])->name('settings.mail.update');
    Route::post('/settings/mail/test', [AdminMailSettingController::class, 'testConnection'])->name('settings.mail.test');

    // ── Off-Page SEO: Backlink Tracking & Real-Time Syndication Hub ──────────
    Route::get('/backlinks', [AdminBacklinkController::class, 'index'])->name('backlinks.index');
    Route::post('/backlinks', [AdminBacklinkController::class, 'store'])->name('backlinks.store');
    Route::put('/backlinks/{id}', [AdminBacklinkController::class, 'update'])->name('backlinks.update');
    Route::delete('/backlinks/{id}', [AdminBacklinkController::class, 'destroy'])->name('backlinks.destroy');
    Route::post('/backlinks/{id}/verify', [AdminBacklinkController::class, 'verifySingle'])->name('backlinks.verify');
    Route::post('/backlinks/verify-all', [AdminBacklinkController::class, 'verifyAll'])->name('backlinks.verify-all');
    Route::get('/backlinks/syndication', [AdminBacklinkController::class, 'syndication'])->name('backlinks.syndication');
});

// ── Profile routes (Breeze default) ──────────────────────────────────────────
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

// ── Legacy AJAX Gateway Route (Throttled for Security) ───────────────────────
Route::match(['get', 'post'], '/ajax.php', [AjaxGatewayController::class, 'handle'])->middleware('throttle:60,1');

// ── Email Marketing Tracking & Unsubscribe ──────────────────────────────────
Route::get('/email/track/open/{token}.gif', [SubscriberController::class, 'trackOpen'])->name('email.track.open');
Route::get('/email/track/click/{token}', [SubscriberController::class, 'trackClick'])->name('email.track.click');
Route::get('/unsubscribe/{token}', [SubscriberController::class, 'unsubscribe'])->name('unsubscribe');
Route::post('/unsubscribe/{token}', [SubscriberController::class, 'processUnsubscribe'])->name('unsubscribe.submit');

// ── Dynamic XML Sitemap & Sitemap Index ──────────────────────────────────────
Route::get('/sitemap_index.xml', [SitemapController::class, 'index'])->name('sitemap.index');
Route::get('/sitemap.xml', [SitemapController::class, 'unified'])->name('sitemap');
Route::get('/sitemap-tours.xml', [SitemapController::class, 'tours'])->name('sitemap.tours');
Route::get('/sitemap-blogs.xml', [SitemapController::class, 'blogs'])->name('sitemap.blogs');
Route::get('/sitemap-wiki.xml', [SitemapController::class, 'wiki'])->name('sitemap.wiki');
Route::get('/sitemap-pages.xml', [SitemapController::class, 'pages'])->name('sitemap.pages');
Route::get('/sitemap-images.xml', [SitemapController::class, 'images'])->name('sitemap.images');
Route::get('/sitemap-videos.xml', [SitemapController::class, 'videos'])->name('sitemap.videos');
Route::get('/video-sitemap.xml', [SitemapController::class, 'videos'])->name('sitemap.video');

// ── Public Syndicated Tours RSS Feed ─────────────────────────────────────────
Route::get('/feeds/tours.xml', [SyndicationFeedController::class, 'toursXml'])->name('feeds.tours');

// ── Google Things to Do (GTTD) Partner Feeds ──────────────────────────────
Route::get('/feeds/google-things-to-do/products.xml', [GoogleThingsToDoFeedController::class, 'productsXml'])->name('feeds.gttd.products');
Route::get('/feeds/google-things-to-do/options.xml', [GoogleThingsToDoFeedController::class, 'optionsXml'])->name('feeds.gttd.options');
Route::get('/feeds/google-things-to-do/operators.xml', [GoogleThingsToDoFeedController::class, 'operatorsXml'])->name('feeds.gttd.operators');
Route::get('/feeds/google-things-to-do/feed.xml', [GoogleThingsToDoFeedController::class, 'unifiedXml'])->name('feeds.gttd.unified');
Route::get('/feeds/google-things-to-do/feed.json', [GoogleThingsToDoFeedController::class, 'feedJson'])->name('feeds.gttd.json');
Route::get('/feeds/google-things-to-do/proto.json', [GoogleThingsToDoFeedController::class, 'protoJson'])->name('feeds.gttd.proto');

// ── Google Ads Data Manager Customer Match Authenticated HTTPS CSV Feeds ────
Route::match(['get', 'head'], '/feeds/google-ads/customer-match/{feedSlug}.csv', [CustomerMatchFeedController::class, 'serve'])
    ->where('feedSlug', '[A-Za-z0-9_-]{8,96}')
    ->middleware('throttle:60,1')
    ->name('feeds.google-ads.customer-match');

// ── RFC 9116 Vulnerability Disclosure & Security Policy ──────────────────────
Route::get('/.well-known/security.txt', [RedirectAndWellKnownController::class, 'securityTxt'])->name('security.txt');
Route::redirect('/security.txt', '/.well-known/security.txt', 301);

// ── AI Search Engine & LLM Markdown Endpoints (GEO Optimization) ─────────────
Route::get('/llms.txt', [LlmsController::class, 'index'])->name('llms.txt');
Route::get('/llms-full.txt', [LlmsController::class, 'full'])->name('llms.full');

// ── IndexNow Search Engine Protocol Verification Key ─────────────────────────
Route::get('/{key}.txt', [IndexNowController::class, 'verifyKey'])->where('key', '^(?!security$|robots$|llms$|llms-full$)[a-zA-Z0-9_\-]+$')->name('indexnow.key');

// ── Explicit High-Value Tour Routes ─────────────────────────────────────────
Route::get('/dune-buggy-rental-dubai', [TourController::class, 'showBuggy'])->name('tours.buggy');

// ── Programmatic Geo-Location Pickup Routes (Pillar 2 SEO) ───────────────────
Route::get('/desert-safari-from-{location}', [LocationLandingController::class, 'show'])->name('tours.location');

// ── Dedicated High-Relevancy Google Ads Landing Pages (/safari/{slug} & /city/{slug}) ──
Route::get('/safari/{slug}', [AdLandingController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('landing.safari');

Route::get('/city/{slug}', [AdLandingController::class, 'showCity'])
    ->where('slug', '[a-z0-9-]+')
    ->name('landing.city');

// ── SEO 301 Permanent Redirects for Legacy / Shorthand Tour Slugs ───────────
Route::redirect('/desert-safari', '/evening-desert-safari-dubai', 301);
Route::redirect('/desert-safari-dubai', '/evening-desert-safari-dubai', 301);
Route::redirect('/dubai-desert-safari', '/evening-desert-safari-dubai', 301);
Route::redirect('/safari-dubai', '/evening-desert-safari-dubai', 301);
Route::redirect('/desert-safaris-dubai', '/tours', 301);
Route::redirect('/dubai-desert-safaris', '/tours', 301);
Route::redirect('/packages', '/tours', 301);
Route::redirect('/tour', '/tours', 301);
Route::redirect('/dubai-marina-dhow-cruise', '/dhow-cruise-catamaran-cruise-dinner-dubai', 301);
Route::redirect('/ocean-empress-dhow-cruise', '/dhow-cruise-catamaran-cruise-dinner-dubai', 301);
Route::redirect('/dhow-cruise-marina', '/dhow-cruise-catamaran-cruise-dinner-dubai', 301);
Route::redirect('/dhow-cruise-dubai', '/dhow-cruise-catamaran-cruise-dinner-dubai', 301);
Route::redirect('/dhow-cruise', '/dhow-cruise-catamaran-cruise-dinner-dubai', 301);
Route::redirect('/abu-dhabi-city-tour', '/abu-dhabi-city-tour-from-dubai', 301);
Route::redirect('/abu-dhabi-tour', '/abu-dhabi-city-tour-from-dubai', 301);
Route::redirect('/city-tour-dubai', '/dubai-city-tour', 301);
Route::redirect('/dubai-city-tours', '/dubai-city-tour', 301);
Route::redirect('/quad-bike-tour-dubai', '/desert-safari-quad-biking-dubai', 301);
Route::redirect('/quad-biking-safari', '/desert-safari-quad-biking-dubai', 301);
Route::redirect('/quad-biking-dubai', '/desert-safari-quad-biking-dubai', 301);
Route::redirect('/quad-bike-dubai', '/desert-safari-quad-biking-dubai', 301);
Route::redirect('/quad-biking', '/desert-safari-quad-biking-dubai', 301);
Route::redirect('/vip-desert-safari-dubai', '/evening-desert-safari-dubai', 301);
Route::redirect('/luxury-vip-desert-safari-dubai', '/evening-desert-safari-dubai', 301);
Route::redirect('/buggy-tour-dubai', '/dune-buggy-rental-dubai', 301);
Route::redirect('/dune-buggy-dubai', '/dune-buggy-rental-dubai', 301);
Route::redirect('/dune-buggy-rental', '/dune-buggy-rental-dubai', 301);
Route::redirect('/dune-buggies-dubai', '/dune-buggy-rental-dubai', 301);

// ── Legacy Press Kit & SEO OG Media Asset 301 Redirects ─────────────────────
Route::redirect('/images/sunset-desert-safari-dubai-dunes-discovery-tourism.avif', '/images/dubai-desert-safar-camel-ride-dune-discovery-tourism.avif', 301);
Route::redirect('/images/vip-desert-safari-dubai-camp-dinner-bbq.avif', '/images/dubai-desert-safari-bbq-dune-discovery-tourism.avif', 301);
Route::redirect('/images/can-am-maverick-x3-dune-buggy-rental-dubai.avif', '/images/dubai-desert-safari-buggy-dune-discovery-tourism.avif', 301);
Route::redirect('/images/quad-biking-desert-safari-dubai-dune-discovery-tourism.avif', '/images/desert-safari-quad-biking-hero.avif', 301);
Route::redirect('/images/og-default.jpg', '/images/desert-safari-poster.avif', 301);
Route::redirect('/images/og-home.jpg', '/images/evening-desert-safari-dubai-dune-discovery-tourism.avif', 301);
Route::redirect('/images/og-tours.jpg', '/images/dubai-desert-safari-tour-dune-discovery-tourism.avif', 301);
Route::redirect('/images/og-blog.jpg', '/images/desert-safari-dubai-dune-discovery-tourism-HD.avif', 301);
Route::redirect('/images/og-about.jpg', '/images/dubai-desert-safar-camel-ride-dune-discovery-tourism.avif', 301);
Route::redirect('/images/og-contact.jpg', '/images/dubai-desert-safari-camp-dune-discovery-tourism.avif', 301);
Route::redirect('/images/og-faq.jpg', '/images/dubai-desert-safari-dune-bashing-dune-discovery-tourism.avif', 301);
Route::redirect('/images/og-rate-card.jpg', '/images/dubai-desert-safari-bbq-dune-discovery-tourism.avif', 301);

Route::get('/blog/images/{path}', [RedirectAndWellKnownController::class, 'blogImageRedirect'])->where('path', '.*');

// Canonical Redirect for English (Default Locale is served at root /)
Route::get('/en', [RedirectAndWellKnownController::class, 'stripDefaultLocale']);
Route::get('/en/{any}', [RedirectAndWellKnownController::class, 'stripDefaultLocale'])->where('any', '.*');

// ── Multi-Language Localized Route Group (Non-Default Locales, e.g. /ar) ─────
Route::prefix('{locale}')
    ->where(['locale' => '^(?!admin|api|ajax|storage|images|css|js|favicon\.ico|en(?:/|$))[a-z]{2}(-[a-z]{2})?$'])
    ->group(function () {
        Route::get('/', [HomeController::class, 'index'])->name('locale.home');
        Route::get('/gallery', [GalleryController::class, 'index'])->name('locale.gallery.index');
        Route::get('/about', [PageController::class, 'about'])->name('locale.about');
        Route::get('/contact', [PageController::class, 'contact'])->name('locale.contact');
        Route::get('/faq', [PageController::class, 'faq'])->name('locale.faq');
        Route::get('/rate-card', [RateCardController::class, 'index'])->name('locale.rate-card');
        Route::get('/dubai-desert-sunset-times', [SunsetGuideController::class, 'index'])->name('locale.sunset.guide');
        Route::get('/press-kit', [PageController::class, 'pressKit'])->name('locale.press.kit');

        // Legal policies
        Route::get('/terms-condition', [LegalController::class, 'terms'])->name('locale.terms');
        Route::get('/privacy-policy', [LegalController::class, 'privacy'])->name('locale.privacy');
        Route::get('/cookie-policy', [LegalController::class, 'cookies'])->name('locale.cookies');
        Route::get('/cancellation-refund-policy', [LegalController::class, 'cancellation'])->name('locale.cancellation');
        Route::get('/payment-security-policy', [LegalController::class, 'paymentSecurity'])->name('locale.payment.security');
        Route::get('/safety-liability-waiver', [LegalController::class, 'safetyWaiver'])->name('locale.safety.waiver');
        Route::get('/ai-editorial-policy', [LegalController::class, 'aiEditorial'])->name('locale.ai.editorial');
        Route::get('/responsible-tourism-policy', [LegalController::class, 'responsibleTourism'])->name('locale.responsible.tourism');

        // Tours & search
        Route::get('/tours', [TourController::class, 'index'])->name('locale.tours.index');
        Route::get('/tour/{slug}', [RedirectAndWellKnownController::class, 'localizedLegacyTourRedirect']);
        Route::get('/tours/{slug}', [RedirectAndWellKnownController::class, 'localizedLegacyTourRedirect']);
        Route::get('/morning-desert-safari', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'morning-desert-safari-dubai');
        Route::get('/overnight-desert-safari', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'overnight-desert-safari-dubai');
        Route::get('/evening-desert-safari', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'evening-desert-safari-dubai');
        Route::get('/copy-of-dubai-city-tour-1', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'dubai-city-tour');
        Route::get('/search', [TourController::class, 'search'])->name('locale.tours.search');
        Route::get('/search/live', [TourController::class, 'liveSearch'])->name('locale.tours.search.live');
        Route::get('/build-your-own-safari', [TourController::class, 'customizer'])->name('locale.tours.customizer');

        // Blog & Feeds
        Route::get('/blogs', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'blog');
        Route::get('/blog', [BlogController::class, 'index'])->name('locale.blog.index');
        Route::get('/blog/feed.xml', [BlogController::class, 'feed'])->name('locale.blog.feed');
        Route::get('/feed.xml', [BlogController::class, 'feed'])->name('locale.feed.unified');
        Route::get('/blog/images/{path}', [RedirectAndWellKnownController::class, 'localizedBlogImageRedirect'])->where('path', '.*');
        Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('locale.blog.show');

        // Localized Knowledge Portal & Wiki
        Route::get('/wiki', [WikiController::class, 'index'])->name('locale.wiki.index');
        Route::get('/wiki/glossary', [WikiController::class, 'glossary'])->name('locale.wiki.glossary');
        Route::get('/wiki/search', [WikiController::class, 'search'])->name('locale.wiki.search');
        Route::get('/wiki/{pillarSlug}', [WikiController::class, 'pillar'])->name('locale.wiki.pillar');
        Route::get('/wiki/{pillarSlug}/{articleSlug}', [WikiController::class, 'article'])->name('locale.wiki.article');

        // Booking confirmation & Reviews
        Route::get('/thankyou', [BookingController::class, 'thankyou'])->name('locale.booking.thankyou');
        Route::get('/payment-cancel', [BookingController::class, 'paymentCancel'])->name('locale.booking.cancel');
        Route::get('/checkout/{reference}', [BookingController::class, 'recoverCheckout'])->name('locale.booking.recover');
        Route::post('/checkout/{reference}', [BookingController::class, 'processRecoverCheckout'])->middleware('throttle:15,1')->name('locale.booking.recover.process');
        Route::get('/booking/{reference}/voucher', [VoucherController::class, 'show'])->name('locale.booking.voucher');
        Route::get('/booking/{reference}/ticket-pdf', [VoucherController::class, 'downloadPdf'])->name('locale.booking.ticket.pdf');
        Route::get('/booking/{reference}/voucher-pdf', [VoucherController::class, 'downloadPdf'])->name('locale.booking.voucher.pdf');
        Route::get('/review/{ref}', [PageController::class, 'reviewRate'])->name('locale.review.rate');
        Route::post('/review/{ref}', [PageController::class, 'submitReview'])->middleware('throttle:10,1')->name('locale.review.submit');
        Route::post('/review/{ref}/feedback', [PageController::class, 'submitFeedback'])->middleware('throttle:10,1')->name('locale.review.feedback');
        Route::get('/submit-review', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'review/guest');
        Route::get('/review', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'review/guest');

        // Localized Legal Aliases & Quick Redirects
        Route::get('/faqs', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'faq');
        Route::get('/pricing', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'rate-card');
        Route::get('/pricing-guide', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'rate-card');
        Route::get('/terms', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'terms-condition');
        Route::get('/terms-and-conditions', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'terms-condition');
        Route::get('/privacy', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'privacy-policy');
        Route::get('/cookies', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'cookie-policy');
        Route::get('/cancellation-policy', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'cancellation-refund-policy');
        Route::get('/refund-policy', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'cancellation-refund-policy');
        Route::get('/safety-policy', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'safety-liability-waiver');
        Route::get('/ai-policy', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'ai-editorial-policy');
        Route::get('/sustainability', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'responsible-tourism-policy');

        // Localized Commercial Search Keyword Redirects
        Route::get('/desert-safari', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'evening-desert-safari-dubai');
        Route::get('/desert-safari-dubai', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'evening-desert-safari-dubai');
        Route::get('/dubai-desert-safari', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'evening-desert-safari-dubai');
        Route::get('/safari-dubai', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'evening-desert-safari-dubai');
        Route::get('/desert-safaris-dubai', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'tours');
        Route::get('/dubai-desert-safaris', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'tours');
        Route::get('/packages', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'tours');
        Route::get('/tour', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'tours');
        Route::get('/dhow-cruise-dubai', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'dhow-cruise-catamaran-cruise-dinner-dubai');
        Route::get('/dhow-cruise', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'dhow-cruise-catamaran-cruise-dinner-dubai');
        Route::get('/dhow-cruise-marina', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'dhow-cruise-catamaran-cruise-dinner-dubai');
        Route::get('/abu-dhabi-tour', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'abu-dhabi-city-tour-from-dubai');
        Route::get('/abu-dhabi-city-tour', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'abu-dhabi-city-tour-from-dubai');
        Route::get('/city-tour-dubai', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'dubai-city-tour');
        Route::get('/dubai-city-tours', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'dubai-city-tour');
        Route::get('/quad-biking-dubai', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'desert-safari-quad-biking-dubai');
        Route::get('/quad-bike-dubai', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'desert-safari-quad-biking-dubai');
        Route::get('/quad-biking', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'desert-safari-quad-biking-dubai');
        Route::get('/quad-biking-safari', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'desert-safari-quad-biking-dubai');
        Route::get('/dune-buggy-dubai', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'dune-buggy-rental-dubai');
        Route::get('/dune-buggy-rental', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'dune-buggy-rental-dubai');
        Route::get('/dune-buggies-dubai', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'dune-buggy-rental-dubai');
        Route::get('/buggy-tour-dubai', [RedirectAndWellKnownController::class, 'localizedAliasRedirect'])->defaults('target', 'dune-buggy-rental-dubai');

        // High-Value & Geo
        Route::get('/dune-buggy-rental-dubai', [TourController::class, 'showBuggy'])->name('locale.tours.buggy');
        Route::get('/desert-safari-from-{location}', [LocationLandingController::class, 'show'])->name('locale.tours.location');

        // Localized Dynamic Tour Slugs
        Route::get('/{slug}', [TourController::class, 'show'])->name('locale.tours.show');
    });

//  ── Root-level Dynamic Tour Slugs (Fallback Route for Default Locale) ─────────
Route::get('/{slug}', [TourController::class, 'show'])->name('tours.show');
