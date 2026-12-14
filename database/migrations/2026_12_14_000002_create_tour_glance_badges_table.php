<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tour_glance_badges')) {
            Schema::create('tour_glance_badges', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->text('label'); // Multi-language JSON via HasTranslations
                $table->string('icon', 80)->default('bi-patch-check-fill');
                $table->string('color_theme', 30)->default('primary');
                $table->string('scope', 30)->default('all'); // all | specific_tours
                $table->json('tour_ids')->nullable();
                $table->integer('priority')->default(10);
                $table->string('status', 20)->default('active'); // active | inactive
                $table->timestamps();

                $table->index(['status', 'priority'], 'idx_tour_glance_badges_status_priority');
            });
        }

        $now = now();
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

        foreach ($defaults as $badge) {
            if (! DB::table('tour_glance_badges')->where('slug', $badge['slug'])->exists()) {
                DB::table('tour_glance_badges')->insert([
                    'slug' => $badge['slug'],
                    'label' => json_encode($badge['label'], JSON_UNESCAPED_UNICODE),
                    'icon' => $badge['icon'],
                    'color_theme' => $badge['color_theme'],
                    'scope' => $badge['scope'],
                    'tour_ids' => $badge['tour_ids'],
                    'priority' => $badge['priority'],
                    'status' => $badge['status'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tour_glance_badges');
    }
};
