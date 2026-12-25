<?php

namespace Database\Seeders;

use App\Models\ContentItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ContentItemSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $itemsPath = database_path('seeders/data/content_items.json');
        if (! File::exists($itemsPath)) {
            return;
        }

        $items = json_decode(File::get($itemsPath), true);
        foreach ($items as $item) {
            ContentItem::updateOrCreate(
                ['id' => $item['id']],
                [
                    'type' => $item['type'],
                    'icon' => $item['icon'],
                    'title' => $item['title'],
                    'description' => $item['description'],
                    'priority' => (int) $item['priority'],
                ]
            );
        }

        // Seed Tour Content Mapping (resolve canonical JSON tour IDs to live DB tour IDs for MySQL 8 FK safety)
        $tourContentPath = database_path('seeders/data/tour_content.json');
        if (File::exists($tourContentPath)) {
            $tourMap = $this->resolveTourIdMap();
            $validTierIds = DB::table('tiers')->pluck('id', 'id')->all();
            $tourContent = json_decode(File::get($tourContentPath), true);
            foreach ($tourContent as $tc) {
                $jsonTourId = (int) $tc['tour_id'];
                $actualTourId = $tourMap[$jsonTourId] ?? null;
                if ($actualTourId === null) {
                    continue;
                }
                $rawTierId = ! empty($tc['tier_id']) ? (int) $tc['tier_id'] : null;
                $actualTierId = ($rawTierId !== null && isset($validTierIds[$rawTierId])) ? $rawTierId : null;

                DB::table('tour_content')->updateOrInsert(
                    [
                        'id' => $tc['id'],
                    ],
                    [
                        'tour_id' => $actualTourId,
                        'tier_id' => $actualTierId,
                        'content_id' => $tc['content_id'],
                    ]
                );
            }
        }
    }

    /**
     * @return array<int, int>
     */
    protected function resolveTourIdMap(): array
    {
        $existingIds = DB::table('tours')->pluck('id', 'id')->map(static fn ($id): int => (int) $id)->all();
        $slugToId = DB::table('tours')->pluck('id', 'slug')->map(static fn ($id): int => (int) $id)->all();

        $map = [];
        $toursPath = database_path('seeders/data/tours.json');
        if (File::exists($toursPath)) {
            $tours = json_decode(File::get($toursPath), true) ?: [];
            foreach ($tours as $t) {
                $jsonId = (int) ($t['id'] ?? 0);
                $slug = (string) ($t['slug'] ?? '');
                if ($jsonId <= 0) {
                    continue;
                }
                if ($slug !== '' && isset($slugToId[$slug])) {
                    $map[$jsonId] = $slugToId[$slug];
                } elseif (isset($existingIds[$jsonId])) {
                    $map[$jsonId] = $existingIds[$jsonId];
                }
            }
        }

        foreach ($existingIds as $id) {
            $map[$id] ??= $id;
        }

        return $map;
    }
}
