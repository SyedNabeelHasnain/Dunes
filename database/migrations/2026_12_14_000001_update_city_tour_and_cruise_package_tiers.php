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
            'dubai-city-tour-half-day' => [
                'name' => [
                    'en' => 'Half Day Dubai City Tour',
                    'ar' => 'جولة دبي نصف يوم',
                    'ru' => 'Тур по Дубаю на полдня',
                    'es' => 'Tour por Dubái Medio Día',
                    'it' => 'Tour di Dubai Mezza Giornata',
                ],
                'display_name' => [
                    'en' => 'Half Day Dubai City Tour',
                    'ar' => 'جولة معالم دبي السياحية - نصف يوم',
                    'ru' => 'Обзорная экскурсия по Дубаю — полдня',
                    'es' => 'Tour Panorámico por Dubái — Medio Día',
                    'it' => 'Tour Panoramico di Dubai — Mezza Giornata',
                ],
                'description' => [
                    'en' => 'Half-day guided Dubai sightseeing (Shared Transfer)',
                    'ar' => 'جولة سياحية نصف يوم في دبي مع توصيل مشترك.',
                    'ru' => 'Обзорная экскурсия по Дубаю на полдня (групповой трансфер).',
                    'es' => 'Tour guiado de medio día por Dubái con traslado compartido.',
                    'it' => 'Tour guidato di mezza giornata a Dubai con trasferimento condiviso.',
                ],
                'guest_count' => 1,
                'priority' => 10,
                'is_popular' => false,
            ],
            'dubai-city-tour-half-day-private' => [
                'name' => [
                    'en' => 'Half Day Dubai City Tour Private',
                    'ar' => 'جولة دبي نصف يوم خاصة',
                    'ru' => 'Приватный тур по Дубаю на полдня',
                    'es' => 'Tour Privado por Dubái Medio Día',
                    'it' => 'Tour Privato di Dubai Mezza Giornata',
                ],
                'display_name' => [
                    'en' => 'Half Day Dubai City Tour Private',
                    'ar' => 'جولة دبي نصف يوم خاصة (لاند كروزر - حتى 6 أشخاص)',
                    'ru' => 'Приватный тур по Дубаю на полдня (Land Cruiser до 6 чел.)',
                    'es' => 'Tour Privado por Dubái Medio Día (Land Cruiser hasta 6 pers.)',
                    'it' => 'Tour Privato di Dubai Mezza Giornata (Land Cruiser fino a 6 pers.)',
                ],
                'description' => [
                    'en' => 'Private Land Cruiser • Up to 6 Persons',
                    'ar' => 'سيارة لاند كروزر خاصة تتسع حتى 6 أشخاص.',
                    'ru' => 'Приватный Land Cruiser — до 6 человек.',
                    'es' => 'Land Cruiser privado — hasta 6 personas.',
                    'it' => 'Land Cruiser privato — fino a 6 persone.',
                ],
                'guest_count' => 6,
                'priority' => 11,
                'is_popular' => true,
            ],
            'dubai-city-tour-full-day-private' => [
                'name' => [
                    'en' => 'Full Day Dubai City Tour Private',
                    'ar' => 'جولة دبي يوم كامل خاصة',
                    'ru' => 'Приватный тур по Дубаю на целый день',
                    'es' => 'Tour Privado por Dubái Día Completo',
                    'it' => 'Tour Privato di Dubai Giornata Intera',
                ],
                'display_name' => [
                    'en' => 'Full Day Dubai City Tour Private',
                    'ar' => 'جولة دبي يوم كامل خاصة (لاند كروزر - حتى 6 أشخاص)',
                    'ru' => 'Приватный тур по Дубаю на целый день (Land Cruiser до 6 чел.)',
                    'es' => 'Tour Privado por Dubái Día Completo (Land Cruiser hasta 6 pers.)',
                    'it' => 'Tour Privato di Dubai Giornata Intera (Land Cruiser fino a 6 pers.)',
                ],
                'description' => [
                    'en' => 'Private Land Cruiser • Up to 6 Persons',
                    'ar' => 'سيارة لاند كروزر خاصة تتسع حتى 6 أشخاص ليوم كامل.',
                    'ru' => 'Приватный Land Cruiser на целый день — до 6 человек.',
                    'es' => 'Land Cruiser privado de día completo — hasta 6 personas.',
                    'it' => 'Land Cruiser privato per l\'intera giornata — fino a 6 persone.',
                ],
                'guest_count' => 6,
                'priority' => 12,
                'is_popular' => false,
            ],
            'abu-dhabi-city-tour' => [
                'name' => [
                    'en' => 'Abu Dhabi City Tour',
                    'ar' => 'جولة أبوظبي من دبي',
                    'ru' => 'Экскурсия в Абу-Даби',
                    'es' => 'Tour por Abu Dabi',
                    'it' => 'Tour di Abu Dhabi',
                ],
                'display_name' => [
                    'en' => 'Abu Dhabi City Tour',
                    'ar' => 'جولة العاصمة أبوظبي وجامع الشيخ زايد - يوم كامل',
                    'ru' => 'Тур в Абу-Даби и мечеть Шейха Зайда — целый день',
                    'es' => 'Tour a Abu Dabi y Gran Mezquita — Día Completo',
                    'it' => 'Tour di Abu Dhabi e Gran Moschea — Giornata Intera',
                ],
                'description' => [
                    'en' => 'Abu Dhabi city tour from Dubai (Shared Transfer)',
                    'ar' => 'رحلة يوم كامل من دبي إلى العاصمة أبوظبي مع توصيل مشترك.',
                    'ru' => 'Однодневная поездка из Дубая в Абу-Даби (групповой трансфер).',
                    'es' => 'Excursión de día completo desde Dubái a Abu Dabi con traslado compartido.',
                    'it' => 'Escursione di una giornata da Dubai ad Abu Dhabi con trasferimento condiviso.',
                ],
                'guest_count' => 1,
                'priority' => 20,
                'is_popular' => false,
            ],
            'abu-dhabi-city-tour-private' => [
                'name' => [
                    'en' => 'Abu Dhabi Private Tour',
                    'ar' => 'جولة أبوظبي الخاصة',
                    'ru' => 'Приватный тур в Абу-Даби',
                    'es' => 'Tour Privado a Abu Dabi',
                    'it' => 'Tour Privato di Abu Dhabi',
                ],
                'display_name' => [
                    'en' => 'Abu Dhabi Private Tour',
                    'ar' => 'جولة أبوظبي الخاصة (لاند كروزر - حتى 6 أشخاص)',
                    'ru' => 'Приватный тур в Абу-Даби (Land Cruiser до 6 чел.)',
                    'es' => 'Tour Privado a Abu Dabi (Land Cruiser hasta 6 pers.)',
                    'it' => 'Tour Privato di Abu Dhabi (Land Cruiser fino a 6 pers.)',
                ],
                'description' => [
                    'en' => 'Private Land Cruiser • Up to 6 Persons',
                    'ar' => 'سيارة لاند كروزر خاصة تتسع حتى 6 أشخاص من دبي إلى أبوظبي.',
                    'ru' => 'Приватный Land Cruiser — до 6 человек из Дубая в Абу-Даби.',
                    'es' => 'Land Cruiser privado — hasta 6 personas desde Dubái a Abu Dabi.',
                    'it' => 'Land Cruiser privato — fino a 6 persone da Dubai ad Abu Dhabi.',
                ],
                'guest_count' => 6,
                'priority' => 21,
                'is_popular' => true,
            ],
            'wooden-cruise-without-transfer' => [
                'name' => [
                    'en' => 'Wooden Cruise (Without Pick & Drop)',
                    'ar' => 'رحلة المركب الخشبي (بدون توصيل)',
                    'ru' => 'Деревянный круиз (без трансфера)',
                    'es' => 'Crucero en Barco de Madera (Sin Traslado)',
                    'it' => 'Crociera in Dhow di Legno (Senza Trasferimento)',
                ],
                'display_name' => [
                    'en' => 'Wooden Cruise (Without Pick & Drop)',
                    'ar' => 'رحلة عشاء المركب الخشبي التقليدي (بدون توصيل)',
                    'ru' => 'Ужин-круиз на деревянной лодке дау (без трансфера)',
                    'es' => 'Crucero con Cena en Dhow de Madera (Sin Recogida ni Traslado)',
                    'it' => 'Crociera con Cena in Dhow di Legno (Senza Pick & Drop)',
                ],
                'description' => [
                    'en' => 'Wooden Dhow Dinner Cruise • Without Pick & Drop',
                    'ar' => 'رحلة عشاء على المركب الخشبي التقليدي بدون خدمة التوصيل.',
                    'ru' => 'Круиз с ужином на традиционной деревянной лодке дау без трансфера.',
                    'es' => 'Crucero con cena en dhow tradicional de madera sin traslado.',
                    'it' => 'Crociera con cena su dhow tradizionale in legno senza trasferimento.',
                ],
                'guest_count' => 1,
                'priority' => 30,
                'is_popular' => false,
            ],
            'wooden-cruise-with-transfer' => [
                'name' => [
                    'en' => 'Wooden Cruise (With Pick & Drop)',
                    'ar' => 'رحلة المركب الخشبي (شاملة التوصيل)',
                    'ru' => 'Деревянный круиз (с трансфером)',
                    'es' => 'Crucero en Barco de Madera (Con Traslado)',
                    'it' => 'Crociera in Dhow di Legno (Con Trasferimento)',
                ],
                'display_name' => [
                    'en' => 'Wooden Cruise (With Pick & Drop)',
                    'ar' => 'رحلة عشاء المركب الخشبي التقليدي (مع التوصيل ذهاباً وإياباً)',
                    'ru' => 'Ужин-круиз на деревянной лодке дау (трансфер включён)',
                    'es' => 'Crucero con Cena en Dhow de Madera (Recogida y Traslado Incluidos)',
                    'it' => 'Crociera con Cena in Dhow di Legno (Pick & Drop Incluso)',
                ],
                'description' => [
                    'en' => 'Wooden Dhow Dinner Cruise • Pick & Drop Included',
                    'ar' => 'رحلة عشاء على المركب الخشبي التقليدي مع خدمة التوصيل ذهاباً وإياباً.',
                    'ru' => 'Круиз с ужином на деревянной лодке дау с трансфером из отеля и обратно.',
                    'es' => 'Crucero con cena en dhow de madera con recogida y regreso al hotel incluidos.',
                    'it' => 'Crociera con cena su dhow in legno con servizio pick & drop incluso.',
                ],
                'guest_count' => 1,
                'priority' => 31,
                'is_popular' => true,
            ],
            'catamaran-cruise-without-transfer' => [
                'name' => [
                    'en' => 'Catamaran Cruise (Without Pick & Drop)',
                    'ar' => 'رحلة الكاتاماران (بدون توصيل)',
                    'ru' => 'Круиз на катамаране (без трансфера)',
                    'es' => 'Crucero en Catamarán (Sin Traslado)',
                    'it' => 'Crociera in Catamarano (Senza Trasferimento)',
                ],
                'display_name' => [
                    'en' => 'Catamaran Cruise (Without Pick & Drop)',
                    'ar' => 'رحلة عشاء الكاتاماران الفاخر (بدون توصيل)',
                    'ru' => 'Премиум ужин-круиз на катамаране (без трансфера)',
                    'es' => 'Crucero con Cena en Catamarán (Sin Recogida ni Traslado)',
                    'it' => 'Crociera con Cena in Catamarano (Senza Pick & Drop)',
                ],
                'description' => [
                    'en' => 'Catamaran Dinner Cruise • Without Pick & Drop',
                    'ar' => 'رحلة عشاء فاخرة على متن الكاتاماران بدون خدمة التوصيل.',
                    'ru' => 'Круиз с ужином на современном катамаране без трансфера.',
                    'es' => 'Crucero con cena en catamarán moderno sin traslado.',
                    'it' => 'Crociera con cena su catamarano moderno senza trasferimento.',
                ],
                'guest_count' => 1,
                'priority' => 32,
                'is_popular' => false,
            ],
            'catamaran-cruise-with-transfer' => [
                'name' => [
                    'en' => 'Catamaran Cruise (With Pick & Drop)',
                    'ar' => 'رحلة الكاتاماران (شاملة التوصيل)',
                    'ru' => 'Круиз на катамаране (с трансфером)',
                    'es' => 'Crucero en Catamarán (Con Traslado)',
                    'it' => 'Crociera in Catamarano (Con Trasferimento)',
                ],
                'display_name' => [
                    'en' => 'Catamaran Cruise (With Pick & Drop)',
                    'ar' => 'رحلة عشاء الكاتاماران الفاخر (مع التوصيل ذهاباً وإياباً)',
                    'ru' => 'Премиум ужин-круиз на катамаране (трансфер включён)',
                    'es' => 'Crucero con Cena en Catamarán (Recogida y Traslado Incluidos)',
                    'it' => 'Crociera con Cena in Catamarano (Pick & Drop Incluso)',
                ],
                'description' => [
                    'en' => 'Catamaran Dinner Cruise • Pick & Drop Included',
                    'ar' => 'رحلة عشاء فاخرة على متن الكاتاماران مع خدمة التوصيل ذهاباً وإياباً.',
                    'ru' => 'Круиз с ужином на катамаране с трансфером из отеля и обратно.',
                    'es' => 'Crucero con cena en catamarán con recogida y regreso al hotel incluidos.',
                    'it' => 'Crociera con cena su catamarano con servizio pick & drop incluso.',
                ],
                'guest_count' => 1,
                'priority' => 33,
                'is_popular' => false,
            ],
        ];

        $tourPackages = [
            [
                'slug' => 'dubai-city-tour',
                'fallback_id' => 5,
                'tiers' => [
                    ['slug' => 'dubai-city-tour-half-day', 'price' => 100.00, 'price_type' => 'per person', 'guest_count' => 1],
                    ['slug' => 'dubai-city-tour-half-day-private', 'price' => 400.00, 'price_type' => 'per vehicle', 'guest_count' => 6],
                    ['slug' => 'dubai-city-tour-full-day-private', 'price' => 700.00, 'price_type' => 'per vehicle', 'guest_count' => 6],
                ],
            ],
            [
                'slug' => 'abu-dhabi-city-tour-from-dubai',
                'fallback_id' => 6,
                'tiers' => [
                    ['slug' => 'abu-dhabi-city-tour', 'price' => 130.00, 'price_type' => 'per person', 'guest_count' => 1],
                    ['slug' => 'abu-dhabi-city-tour-private', 'price' => 750.00, 'price_type' => 'per vehicle', 'guest_count' => 6],
                ],
            ],
            [
                'slug' => 'dhow-cruise-catamaran-cruise-dinner-dubai',
                'fallback_id' => 7,
                'tiers' => [
                    ['slug' => 'wooden-cruise-without-transfer', 'price' => 130.00, 'price_type' => 'per person', 'guest_count' => 1],
                    ['slug' => 'wooden-cruise-with-transfer', 'price' => 180.00, 'price_type' => 'per person', 'guest_count' => 1],
                    ['slug' => 'catamaran-cruise-without-transfer', 'price' => 200.00, 'price_type' => 'per person', 'guest_count' => 1],
                    ['slug' => 'catamaran-cruise-with-transfer', 'price' => 300.00, 'price_type' => 'per person', 'guest_count' => 1],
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
                        'old_price' => null,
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

                // Detach replaced pivot rows from this tour while keeping historical tiers rows intact for past bookings.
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
        // Pricing & catalog reconciliation is non-destructive; legacy tiers remain preserved in the tiers table.
    }
};
