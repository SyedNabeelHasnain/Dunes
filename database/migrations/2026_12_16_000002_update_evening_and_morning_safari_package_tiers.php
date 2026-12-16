<?php

use App\Http\Controllers\GoogleThingsToDoFeedController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SyndicationFeedController;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tours') || ! Schema::hasTable('tiers') || ! Schema::hasTable('tour_tiers')) {
            return;
        }

        $hasTierGuestCount = Schema::hasColumn('tiers', 'guest_count');
        $hasPivotGuestCount = Schema::hasColumn('tour_tiers', 'guest_count');
        $hasPivotChildPrice = Schema::hasColumn('tour_tiers', 'child_price');
        $now = now();

        $tierSpecs = [
            'evening-safari-classic' => [
                'name' => [
                    'en' => 'Classic',
                    'ar' => 'كلاسيك',
                    'ru' => 'Классик',
                    'es' => 'Clásico',
                    'it' => 'Classico',
                ],
                'display_name' => [
                    'en' => 'Classic',
                    'ar' => 'الباقة الكلاسيكية',
                    'ru' => 'Классик',
                    'es' => 'Clásico',
                    'it' => 'Classico',
                ],
                'description' => [
                    'en' => 'Shared 4x4 pickup, standard camp seating and BBQ buffet',
                    'ar' => 'توصيل مشترك بسيارة دفع رباعي، جلسات مخيم قياسية وبوفيه شواء',
                    'ru' => 'Групповой трансфер 4x4, стандартные места в лагере и ужин барбекю',
                    'es' => 'Recogida compartida 4x4, asientos estándar en campamento y cena BBQ',
                    'it' => 'Trasferimento condiviso 4x4, posti standard al campo e cena BBQ',
                ],
                'guest_count' => 1,
                'priority' => 1,
                'is_popular' => false,
            ],
            'evening-safari-premium' => [
                'name' => [
                    'en' => 'Premium',
                    'ar' => 'بريميوم',
                    'ru' => 'Премиум',
                    'es' => 'Premium',
                    'it' => 'Premium',
                ],
                'display_name' => [
                    'en' => 'Premium',
                    'ar' => 'الباقة المميزة (بريميوم)',
                    'ru' => 'Премиум',
                    'es' => 'Premium',
                    'it' => 'Premium',
                ],
                'description' => [
                    'en' => 'Upgraded camp and seating, extended duration and upgraded amenities',
                    'ar' => 'مخيم وجلسات مطوّرة، وقت أطول ومرافق وخدمات مُحسّنة',
                    'ru' => 'Улучшенный лагерь и посадка, увеличенная длительность и удобства',
                    'es' => 'Campamento y asientos mejorados, mayor duración y comodidades superiores',
                    'it' => 'Campo e posti superiori, durata estesa e servizi potenziati',
                ],
                'guest_count' => 1,
                'priority' => 2,
                'is_popular' => true,
            ],
            'evening-safari-private-4x4' => [
                'name' => [
                    'en' => 'Private 4x4',
                    'ar' => 'دفع رباعي خاص',
                    'ru' => 'Приватный 4x4',
                    'es' => '4x4 Privado',
                    'it' => '4x4 Privato',
                ],
                'display_name' => [
                    'en' => 'Private 4x4',
                    'ar' => 'سيارة دفع رباعي خاصة (حتى 6 أشخاص)',
                    'ru' => 'Приватный 4x4 (до 6 гостей)',
                    'es' => '4x4 Privado (hasta 6 personas)',
                    'it' => '4x4 Privato (fino a 6 ospiti)',
                ],
                'description' => [
                    'en' => 'Private 4x4 Land Cruiser or Nissan Patrol for up to 6 guests',
                    'ar' => 'سيارة لاند كروزر أو نيسان باترول خاصة تتسع حتى 6 أشخاص',
                    'ru' => 'Приватный Land Cruiser или Nissan Patrol до 6 гостей',
                    'es' => 'Land Cruiser o Nissan Patrol privado hasta 6 personas',
                    'it' => 'Land Cruiser o Nissan Patrol privato fino a 6 ospiti',
                ],
                'guest_count' => 6,
                'priority' => 3,
                'is_popular' => false,
            ],
            'morning-safari-shared-4x4' => [
                'name' => [
                    'en' => 'Shared 4x4',
                    'ar' => 'دفع رباعي مشترك',
                    'ru' => 'Групповой 4x4',
                    'es' => '4x4 Compartido',
                    'it' => '4x4 Condiviso',
                ],
                'display_name' => [
                    'en' => 'Shared 4x4',
                    'ar' => 'سفاري صباحي مشترك بسيارة 4x4',
                    'ru' => 'Групповой утренний 4x4',
                    'es' => 'Safari Matutino 4x4 Compartido',
                    'it' => 'Safari Mattutino 4x4 Condiviso',
                ],
                'description' => [
                    'en' => 'Shared 4x4 Land Cruiser or Nissan Patrol with hotel pickup',
                    'ar' => 'سيارة لاند كروزر أو نيسان باترول مشتركة مع التوصيل من الفندق',
                    'ru' => 'Групповой Land Cruiser или Nissan Patrol с трансфером из отеля',
                    'es' => 'Land Cruiser o Nissan Patrol compartido con recogida en hotel',
                    'it' => 'Land Cruiser o Nissan Patrol condiviso con ritiro in hotel',
                ],
                'guest_count' => 1,
                'priority' => 4,
                'is_popular' => true,
            ],
            'morning-safari-private-4x4' => [
                'name' => [
                    'en' => 'Private 4x4',
                    'ar' => 'دفع رباعي خاص',
                    'ru' => 'Приватный 4x4',
                    'es' => '4x4 Privado',
                    'it' => '4x4 Privato',
                ],
                'display_name' => [
                    'en' => 'Private 4x4',
                    'ar' => 'سيارة دفع رباعي خاصة (حتى 6 أشخاص)',
                    'ru' => 'Приватный 4x4 (до 6 гостей)',
                    'es' => '4x4 Privado (hasta 6 personas)',
                    'it' => '4x4 Privato (fino a 6 ospiti)',
                ],
                'description' => [
                    'en' => 'Private 4x4 Land Cruiser or Nissan Patrol for up to 6 guests',
                    'ar' => 'سيارة لاند كروزر أو نيسان باترول خاصة تتسع حتى 6 أشخاص',
                    'ru' => 'Приватный Land Cruiser или Nissan Patrol до 6 гостей',
                    'es' => 'Land Cruiser o Nissan Patrol privado hasta 6 personas',
                    'it' => 'Land Cruiser o Nissan Patrol privato fino a 6 ospiti',
                ],
                'guest_count' => 6,
                'priority' => 5,
                'is_popular' => false,
            ],
        ];

        $tourPackages = [
            [
                'slug' => 'evening-desert-safari-dubai',
                'fallback_id' => 1,
                'tiers' => [
                    ['slug' => 'evening-safari-classic', 'price' => 79.00, 'old_price' => 99.00, 'price_type' => 'per person', 'guest_count' => 1],
                    ['slug' => 'evening-safari-premium', 'price' => 99.00, 'old_price' => 130.00, 'price_type' => 'per person', 'guest_count' => 1],
                    ['slug' => 'evening-safari-private-4x4', 'price' => 550.00, 'old_price' => 700.00, 'price_type' => 'per vehicle', 'guest_count' => 6],
                ],
            ],
            [
                'slug' => 'morning-desert-safari-dubai',
                'fallback_id' => 2,
                'tiers' => [
                    ['slug' => 'morning-safari-shared-4x4', 'price' => 140.00, 'old_price' => 199.00, 'price_type' => 'per person', 'guest_count' => 1],
                    ['slug' => 'morning-safari-private-4x4', 'price' => 600.00, 'old_price' => 750.00, 'price_type' => 'per vehicle', 'guest_count' => 6],
                ],
            ],
        ];

        $updatedAnyTour = false;

        DB::transaction(function () use (
            $tierSpecs,
            $tourPackages,
            $hasTierGuestCount,
            $hasPivotGuestCount,
            $hasPivotChildPrice,
            $now,
            &$updatedAnyTour
        ): void {
            $resolvedTierIds = [];

            foreach ($tourPackages as $tourSpec) {
                $tour = DB::table('tours')->where('slug', $tourSpec['slug'])->first()
                    ?? DB::table('tours')->where('id', $tourSpec['fallback_id'])->first();

                if (! $tour) {
                    continue;
                }

                $updatedAnyTour = true;
                $activeTierIds = [];

                foreach ($tourSpec['tiers'] as $pkg) {
                    $slug = $pkg['slug'];

                    if (! isset($resolvedTierIds[$slug])) {
                        $meta = $tierSpecs[$slug];
                        $tierPayload = [
                            'name' => json_encode($meta['name'], JSON_UNESCAPED_UNICODE),
                            'display_name' => json_encode($meta['display_name'], JSON_UNESCAPED_UNICODE),
                            'description' => json_encode($meta['description'], JSON_UNESCAPED_UNICODE),
                            'icon' => 'star',
                            'is_popular' => $meta['is_popular'],
                            'priority' => $meta['priority'],
                            'status' => 'active',
                            'updated_at' => $now,
                        ];
                        if ($hasTierGuestCount) {
                            $tierPayload['guest_count'] = $meta['guest_count'];
                        }

                        $existingTier = DB::table('tiers')->where('slug', $slug)->first();
                        if ($existingTier) {
                            DB::table('tiers')->where('id', $existingTier->id)->update($tierPayload);
                            $resolvedTierIds[$slug] = (int) $existingTier->id;
                        } else {
                            $resolvedTierIds[$slug] = (int) DB::table('tiers')->insertGetId(array_merge([
                                'slug' => $slug,
                                'badge' => null,
                                'color' => null,
                                'created_at' => $now,
                            ], $tierPayload));
                        }
                    }

                    $tierId = $resolvedTierIds[$slug];
                    $activeTierIds[] = $tierId;

                    $pivotPayload = [
                        'price' => $pkg['price'],
                        'old_price' => $pkg['old_price'],
                        'price_type' => $pkg['price_type'],
                    ];
                    if ($hasPivotGuestCount) {
                        $pivotPayload['guest_count'] = $pkg['guest_count'];
                    }
                    if ($hasPivotChildPrice) {
                        $pivotPayload['child_price'] = null;
                    }

                    $existingPivot = DB::table('tour_tiers')
                        ->where('tour_id', $tour->id)
                        ->where('tier_id', $tierId)
                        ->first();

                    if ($existingPivot) {
                        DB::table('tour_tiers')->where('id', $existingPivot->id)->update($pivotPayload);
                    } else {
                        DB::table('tour_tiers')->insert(array_merge([
                            'tour_id' => $tour->id,
                            'tier_id' => $tierId,
                        ], $pivotPayload));
                    }
                }

                // Detach replaced pivot rows from this tour while keeping legacy tiers intact for past bookings & other tours
                DB::table('tour_tiers')
                    ->where('tour_id', $tour->id)
                    ->whereNotIn('tier_id', $activeTierIds)
                    ->delete();
            }
        });

        if ($updatedAnyTour) {
            try {
                Cache::forget('site_tours_header_cache');
                Cache::forget('site_home_cache');
                Cache::forget('site_active_tours_search');
                Cache::forget('site_search_modal_catalog_v4');
                Cache::forget('site_llms_txt');
                Cache::forget('site_llms_full_txt');
                Cache::forget('syndication_current_tours_'.md5('__0'));
                Cache::forget(SyndicationFeedController::TOURS_CACHE_KEY);

                foreach (['en', 'ar', 'ru', 'es', 'it'] as $loc) {
                    Cache::forget('site_active_tours_search_'.$loc);
                    Cache::forget('site_search_modal_catalog_v4_'.$loc);
                }

                SitemapController::flushAllSitemapCaches();
                GoogleThingsToDoFeedController::flushCache();
            } catch (\Throwable) {
            }
        }
    }

    public function down(): void
    {
        // Non-destructive pricing update; legacy tier records remain preserved for historical bookings.
    }
};
