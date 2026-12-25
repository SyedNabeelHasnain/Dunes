<?php

namespace App\View\Composers;

use App\Services\FrontendLayoutDataService;
use Illuminate\View\View;

class FrontendLayoutComposer
{
    public function __construct(
        protected FrontendLayoutDataService $layoutData
    ) {}

    public function compose(View $view): void
    {
        $viewName = (string) $view->getName();
        $data = $view->getData();

        $settings = $data['settings'] ?? null;
        if (
            $settings === null
            || (! is_array($settings) && ! ($settings instanceof \ArrayAccess))
            || (is_countable($settings) && count($settings) === 0)
        ) {
            $settings = $this->layoutData->getPublicSettings();
            $view->with('settings', $settings);
        }

        $provide = static function (string $key, callable $resolver) use ($view, $data): void {
            if (! array_key_exists($key, $data)) {
                $view->with($key, $resolver());
            }
        };

        if ($viewName === 'layouts.app' || str_starts_with($viewName, 'partials.layout.')) {
            $provide('allTours', fn () => $this->layoutData->getAllTours());
            $provide('headerMenuItems', fn () => $this->layoutData->getMenuItems('header'));
            $provide('pickupLocations', fn () => $this->layoutData->getPickupLocations());

            $footerMenus = $this->layoutData->getFooterMenus();
            foreach ($footerMenus as $fKey => $fCollection) {
                if (! array_key_exists($fKey, $data)) {
                    $view->with($fKey, $fCollection);
                }
            }
        }

        if ($viewName === 'partials.booking-modal') {
            $provide('modalTours', fn () => $this->layoutData->getModalTours());
            $provide('minDate', static fn () => now('Asia/Dubai')->format('Y-m-d'));
            $provide('ziinaActive', static fn () => isset($settings['ziina_active']) && (string) $settings['ziina_active'] === '1');
            $provide('advancePercent', static fn () => (int) ($settings['deposit_percentage'] ?? ($settings['ziina_advance_percent'] ?? 25)));
        }

        if ($viewName === 'partials.comparison-drawer') {
            $provide('compareToursData', fn () => $this->layoutData->getCompareToursData());
        }

        if ($viewName === 'partials.search-modal') {
            $provide('detLicenseNum', static fn () => (string) ($settings['company_license_number'] ?? ($settings['site_det_license'] ?? '1430583')));
            $this->layoutData->warmSearchModalCatalog();
        }

        if ($viewName === 'partials.top-banner') {
            $bannerState = $this->layoutData->resolveTopBannerState($settings);
            foreach ($bannerState as $k => $v) {
                if (! array_key_exists($k, $data)) {
                    $view->with($k, $v);
                }
            }
        }

        if ($viewName === 'partials.welcome-offer-modal') {
            $welcomeState = $this->layoutData->resolveWelcomeOfferState($settings);
            foreach ($welcomeState as $k => $v) {
                if (! array_key_exists($k, $data)) {
                    $view->with($k, $v);
                }
            }
        }

        if ($viewName === 'partials.custom-safari-modal' || $viewName === 'tours.customizer') {
            $provide('customSafariCatalog', fn () => $this->layoutData->getCustomSafariCatalog());
            if ($viewName === 'tours.customizer') {
                $provide('conciergePromoActive', static fn () => ((string) ($settings['concierge_promo_active'] ?? '0')) === '1');
            }
        }
    }
}
