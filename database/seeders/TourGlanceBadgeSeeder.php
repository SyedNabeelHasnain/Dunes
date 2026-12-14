<?php

namespace Database\Seeders;

use App\Models\TourGlanceBadge;
use Illuminate\Database\Seeder;

class TourGlanceBadgeSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            [
                'slug' => 'dtcm-license',
                'label' => [
                    'en' => 'DTCM License #{license}',
                    'ar' => 'مرخص من دائرة الاقتصاد والسياحة #{license}',
                    'ru' => 'Лицензия DTCM #{license}',
                    'es' => 'Licencia DTCM #{license}',
                    'it' => 'Licenza DTCM #{license}',
                ],
                'icon' => 'bi-patch-check-fill',
                'color_theme' => 'emerald',
                'scope' => 'all',
                'tour_ids' => null,
                'priority' => 1,
                'status' => 'active',
            ],
            [
                'slug' => 'direct-local-operator',
                'label' => [
                    'en' => 'Direct Local Operator',
                    'ar' => 'مشغّل محلي مباشر',
                    'ru' => 'Прямой местный оператор',
                    'es' => 'Operador local directo',
                    'it' => 'Operatore locale diretto',
                ],
                'icon' => 'bi-building-check',
                'color_theme' => 'primary',
                'scope' => 'all',
                'tour_ids' => null,
                'priority' => 2,
                'status' => 'active',
            ],
            [
                'slug' => 'whatsapp-support-24-7',
                'label' => [
                    'en' => '24/7 WhatsApp Support',
                    'ar' => 'دعم واتساب 24/7',
                    'ru' => 'Поддержка WhatsApp 24/7',
                    'es' => 'Soporte WhatsApp 24/7',
                    'it' => 'Supporto WhatsApp 24/7',
                ],
                'icon' => 'bi-whatsapp',
                'color_theme' => 'sky',
                'scope' => 'all',
                'tour_ids' => null,
                'priority' => 3,
                'status' => 'active',
            ],
            [
                'slug' => 'best-price-guaranteed',
                'label' => [
                    'en' => 'Best Price Guaranteed',
                    'ar' => 'أفضل سعر مضمون',
                    'ru' => 'Гарантия лучшей цены',
                    'es' => 'Mejor precio garantizado',
                    'it' => 'Miglior prezzo garantito',
                ],
                'icon' => 'bi-award-fill',
                'color_theme' => 'amber',
                'scope' => 'all',
                'tour_ids' => null,
                'priority' => 4,
                'status' => 'active',
            ],
        ];

        foreach ($defaults as $data) {
            TourGlanceBadge::updateOrCreate(
                ['slug' => $data['slug']],
                $data
            );
        }

        TourGlanceBadge::flushCache();
    }
}
