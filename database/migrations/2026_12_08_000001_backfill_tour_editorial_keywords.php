<?php

use App\Models\Tour;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // English product URLs in https://dunesdiscoverytourism.com/sitemap-tours.xml on 2026-12-08.
        $keywords = [
            'evening-desert-safari-dubai' => [
                'focus_keyword' => 'evening desert safari Dubai',
                'secondary_keywords' => ['Dubai desert safari with BBQ dinner', 'evening desert safari with hotel pickup'],
            ],
            'morning-desert-safari-dubai' => [
                'focus_keyword' => 'morning desert safari Dubai',
                'secondary_keywords' => ['morning dune bashing Dubai', 'Dubai morning safari with sandboarding'],
            ],
            'overnight-desert-safari-dubai' => [
                'focus_keyword' => 'overnight desert safari Dubai',
                'secondary_keywords' => ['overnight desert camping Dubai', 'Dubai desert safari with tent stay'],
            ],
            'desert-safari-quad-biking-dubai' => [
                'focus_keyword' => 'Dubai desert safari with quad biking',
                'secondary_keywords' => ['Dubai desert safari with ATV ride', 'Lahbab red dunes quad bike safari'],
            ],
            'dune-buggy-rental-dubai' => [
                'focus_keyword' => 'dune buggy rental Dubai',
                'secondary_keywords' => ['Lahbab dune buggy tour', '1000cc dune buggy Dubai'],
            ],
            'dubai-city-tour' => [
                'focus_keyword' => 'Dubai city tour',
                'secondary_keywords' => ['half day Dubai city tour', 'full day Dubai sightseeing tour'],
            ],
            'abu-dhabi-city-tour-from-dubai' => [
                'focus_keyword' => 'Abu Dhabi city tour from Dubai',
                'secondary_keywords' => ['Sheikh Zayed Grand Mosque tour from Dubai', 'Abu Dhabi day trip from Dubai'],
            ],
            'dhow-cruise-catamaran-cruise-dinner-dubai' => [
                'focus_keyword' => 'Dubai dhow dinner cruise',
                'secondary_keywords' => ['Dubai Marina dhow dinner cruise', 'Dubai Marina catamaran dinner cruise'],
            ],
        ];

        DB::transaction(function () use ($keywords) {
            $tours = Tour::where('status', 'active')
                ->whereIn('slug', array_keys($keywords))
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'slug']);

            foreach ($tours as $tour) {
                $defaults = $keywords[$tour->slug];
                $metadata = $tour->seoMeta()->lockForUpdate()->firstOrCreate([], $defaults);

                foreach ($defaults as $field => $value) {
                    if (blank($metadata->$field)) {
                        $metadata->$field = $value;
                    }
                }

                if ($metadata->isDirty()) {
                    $metadata->save();
                }
            }
        }, 3);
    }

    public function down(): void
    {
        // Editors may have since adopted or changed these keywords.
    }
};
