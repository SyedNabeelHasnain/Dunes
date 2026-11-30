<?php

namespace App\Services\AutoBlog;

use App\Models\AutoBlogKeyword;
use Illuminate\Support\Collection;

class NicheKeywordSelectorService
{
    public function __construct(
        protected AutoBlogSettingsService $settings
    ) {}

    /**
     * Randomly select 3 active CMS niche keywords using weighted least-recently-used sampling
     * while enforcing cooldown and encouraging cluster diversity.
     *
     * @param  array<int, int>  $excludeIds
     * @return array<int, array<string, mixed>>
     */
    public function selectRandomKeywords(int $count = 3, array $excludeIds = []): array
    {
        $cooldownDays = max(0, (int) $this->settings->get('auto_blog_keyword_cooldown_days', '7'));
        $cutoff = now()->subDays($cooldownDays);

        $allActive = AutoBlogKeyword::where('is_active', true)
            ->when(! empty($excludeIds), fn ($q) => $q->whereNotIn('id', $excludeIds))
            ->get();

        if ($allActive->isEmpty()) {
            $allActive = AutoBlogKeyword::where('is_active', true)->get();
        }

        if ($allActive->isEmpty()) {
            throw new \RuntimeException('No active niche keywords configured in the CMS Keyword Bank. Add at least 3 keywords in Blog Automation > Niche Keywords.');
        }

        // Prefer keywords outside cooldown window; fall back gracefully if pool is small
        $freshPool = $allActive->filter(fn (AutoBlogKeyword $k) => $k->last_used_at === null || $k->last_used_at->lt($cutoff));
        $pool = $freshPool->count() >= $count ? $freshPool : $allActive;

        $selected = collect();
        $usedClusters = [];
        $remaining = $pool->values();

        while ($selected->count() < $count && $remaining->isNotEmpty()) {
            // Prefer clusters not yet picked to broaden natural topical reach while keeping coherent focus
            $clusterFiltered = $remaining->filter(fn (AutoBlogKeyword $k) => ! in_array($k->cluster, $usedClusters, true));
            $candidates = ($selected->count() < 2 && $clusterFiltered->isNotEmpty()) ? $clusterFiltered : $remaining;

            $pick = $this->weightedRandomPick($candidates);
            if (! $pick) {
                break;
            }

            $selected->push($pick);
            $usedClusters[] = $pick->cluster;
            $remaining = $remaining->reject(fn (AutoBlogKeyword $k) => $k->id === $pick->id)->values();
        }

        return $selected->map(static fn (AutoBlogKeyword $k) => [
            'id' => $k->id,
            'keyword' => $k->keyword,
            'cluster' => $k->cluster,
            'target_tour_slug' => $k->target_tour_slug,
            'priority_weight' => $k->priority_weight,
            'usage_count' => $k->usage_count,
        ])->all();
    }

    /**
     * Increment usage count and stamp last_used_at once an article is published.
     */
    public function markKeywordsUsed(array $selectedKeywords): void
    {
        $ids = array_values(array_filter(array_column($selectedKeywords, 'id')));
        if (empty($ids)) {
            return;
        }

        AutoBlogKeyword::whereIn('id', $ids)->each(static function (AutoBlogKeyword $kw) {
            $kw->usage_count = (int) $kw->usage_count + 1;
            $kw->last_used_at = now();
            $kw->save();
        });
    }

    /**
     * Weighted random draw boosting higher priority_weight and lower usage_count.
     */
    protected function weightedRandomPick(Collection $items): ?AutoBlogKeyword
    {
        if ($items->isEmpty()) {
            return null;
        }

        $maxUsage = max(1, (int) $items->max('usage_count'));
        $weights = [];
        $totalWeight = 0.0;

        foreach ($items as $idx => $item) {
            /** @var AutoBlogKeyword $item */
            $recencyBoost = $item->last_used_at === null ? 2.5 : 1.0;
            $usageBoost = max(0.5, ($maxUsage - (int) $item->usage_count + 1) / $maxUsage);
            $w = max(1.0, (float) $item->priority_weight * $recencyBoost * $usageBoost);
            $weights[$idx] = $w;
            $totalWeight += $w;
        }

        $rand = (mt_rand(1, 100000) / 100000) * $totalWeight;
        $acc = 0.0;
        foreach ($weights as $idx => $w) {
            $acc += $w;
            if ($rand <= $acc) {
                return $items[$idx];
            }
        }

        return $items->first();
    }
}
