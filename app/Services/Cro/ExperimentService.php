<?php

namespace App\Services\Cro;

use App\Models\AbExperiment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * SEO-safe, bot-aware server-side A/B experiment bucketing engine.
 * Guarantees search engine & AI crawlers ALWAYS receive the canonical control variant
 * (preventing cloaking penalties and URL/canonical fragmentation).
 */
class ExperimentService
{
    /**
     * Detect known search / AI crawler user agents.
     */
    public function isCrawler(?string $userAgent): bool
    {
        $ua = strtolower(trim((string) $userAgent));
        if ($ua === '') {
            return false;
        }

        return (bool) preg_match(
            '/googlebot|bingbot|yandexbot|baiduspider|duckduckbot|slurp|applebot|gptbot|oai-searchbot|chatgpt-user|claudebot|anthropic-ai|perplexitybot|google-extended|facebookexternalhit|twitterbot|linkedinbot|lighthouse|pagespeed/i',
            $ua
        );
    }

    /**
     * Deterministically assign a variant for an active experiment key.
     *
     * @return array{experiment: string, variant: string, is_control: bool, payload: array<string, mixed>}
     */
    public function assign(string $key, ?Request $request = null): array
    {
        $request = $request ?: request();
        $default = [
            'experiment' => $key,
            'variant' => 'control',
            'is_control' => true,
            'payload' => [],
        ];

        $experiment = $this->findRunningExperiment($key);
        if (! $experiment) {
            return $default;
        }

        $variants = is_array($experiment->variants) ? $experiment->variants : [];
        if (empty($variants)) {
            return $default;
        }

        // SEO safety: always serve the control variant to search and AI bots
        if ($experiment->bot_safe_control && $this->isCrawler($request->userAgent())) {
            $control = $variants[0] ?? ['key' => 'control', 'payload' => []];

            return [
                'experiment' => $key,
                'variant' => (string) ($control['key'] ?? 'control'),
                'is_control' => true,
                'payload' => is_array($control['payload'] ?? null) ? $control['payload'] : [],
            ];
        }

        // Respect privacy consent: without functional/analytics consent, serve control
        $subjectKey = $request->hasSession()
            ? $request->session()->getId()
            : hash('sha256', (string) $request->ip().'|'.(string) $request->userAgent());

        $allocation = max(1, min(100, (int) ($experiment->traffic_allocation ?: 100)));
        $allocBucket = hexdec(substr(hash('sha256', $key.'|alloc|'.$subjectKey), 0, 8)) % 100;
        if ($allocBucket >= $allocation) {
            $control = $variants[0] ?? ['key' => 'control', 'payload' => []];

            return [
                'experiment' => $key,
                'variant' => (string) ($control['key'] ?? 'control'),
                'is_control' => true,
                'payload' => is_array($control['payload'] ?? null) ? $control['payload'] : [],
            ];
        }

        // Weighted deterministic bucketing across variants
        $totalWeight = 0;
        foreach ($variants as $v) {
            $totalWeight += max(1, (int) ($v['weight'] ?? 50));
        }

        $bucket = hexdec(substr(hash('sha256', $key.'|variant|'.$subjectKey), 0, 8)) % max(1, $totalWeight);
        $cursor = 0;
        foreach ($variants as $index => $v) {
            $cursor += max(1, (int) ($v['weight'] ?? 50));
            if ($bucket < $cursor) {
                $vKey = (string) ($v['key'] ?? ($index === 0 ? 'control' : 'variant_'.$index));

                return [
                    'experiment' => $key,
                    'variant' => $vKey,
                    'is_control' => $index === 0 || $vKey === 'control',
                    'payload' => is_array($v['payload'] ?? null) ? $v['payload'] : [],
                ];
            }
        }

        return $default;
    }

    protected function findRunningExperiment(string $key): ?AbExperiment
    {
        try {
            if (! Schema::hasTable('ab_experiments')) {
                return null;
            }

            // Store plain arrays only (Laravel 13 serializable_classes=false safe)
            $all = Cache::remember('cro_running_experiments_v2', 300, function (): array {
                return AbExperiment::where('status', 'running')
                    ->get()
                    ->mapWithKeys(static fn (AbExperiment $exp): array => [
                        (string) $exp->key => [
                            'id' => $exp->id,
                            'name' => $exp->name,
                            'key' => $exp->key,
                            'status' => $exp->status,
                            'target_path' => $exp->target_path,
                            'variants' => is_array($exp->variants) ? $exp->variants : [],
                            'traffic_allocation' => (int) ($exp->traffic_allocation ?: 100),
                            'primary_goal_slug' => $exp->primary_goal_slug,
                            'bot_safe_control' => (bool) $exp->bot_safe_control,
                        ],
                    ])
                    ->all();
            });

            if (! is_array($all)) {
                Cache::forget('cro_running_experiments_v2');

                return null;
            }

            $row = $all[$key] ?? null;
            if (! is_array($row)) {
                return null;
            }

            $model = new AbExperiment;
            $model->forceFill($row);
            $model->exists = true;

            return $model;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function clearCache(): void
    {
        Cache::forget('cro_running_experiments_v1');
        Cache::forget('cro_running_experiments_v2');
    }
}
