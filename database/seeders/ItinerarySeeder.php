<?php

namespace Database\Seeders;

use App\Models\Itinerary;
use App\Models\Tour;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class ItinerarySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $path = database_path('seeders/data/itinerary.json');
        if (! File::exists($path)) {
            return;
        }

        $existingTourIds = Tour::pluck('id', 'id')->map(static fn ($id): int => (int) $id)->all();
        $slugToTourId = Tour::pluck('id', 'slug')->map(static fn ($id): int => (int) $id)->all();
        $tourMap = [];
        $toursPath = database_path('seeders/data/tours.json');
        if (File::exists($toursPath)) {
            foreach (json_decode(File::get($toursPath), true) ?: [] as $t) {
                $jId = (int) ($t['id'] ?? 0);
                $slug = (string) ($t['slug'] ?? '');
                if ($jId > 0) {
                    $tourMap[$jId] = $slugToTourId[$slug] ?? ($existingTourIds[$jId] ?? null);
                }
            }
        }

        $itineraries = json_decode(File::get($path), true);
        foreach ($itineraries as $it) {
            $jsonTourId = (int) $it['tour_id'];
            $actualTourId = $tourMap[$jsonTourId] ?? ($existingTourIds[$jsonTourId] ?? null);
            if ($actualTourId === null) {
                continue;
            }

            Itinerary::updateOrCreate(
                ['id' => $it['id']],
                [
                    'tour_id' => $actualTourId,
                    'time' => $it['time'],
                    'title' => $it['title'],
                    'description' => $it['description'],
                    'icon' => $it['icon'],
                    'duration' => $it['duration'],
                    'priority' => (int) $it['priority'],
                ]
            );
        }
    }
}
