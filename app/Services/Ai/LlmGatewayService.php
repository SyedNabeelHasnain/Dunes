<?php

namespace App\Services\Ai;

use App\Models\AutoBlogRun;
use App\Services\AutoBlog\AutoBlogSettingsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LlmGatewayService
{
    public const PROVIDERS = [
        'gemini' => 'Google Gemini API',
        'openai' => 'OpenAI API',
        'anthropic' => 'Anthropic Claude API',
        'openrouter' => 'OpenRouter (Multi-Model)',
    ];

    /**
     * Approximate pricing per 1M tokens (USD) for internal monthly budget telemetry.
     */
    protected const MODEL_RATES = [
        'gemini-2.5-pro' => ['in' => 1.25, 'out' => 10.00],
        'gemini-2.5-flash' => ['in' => 0.15, 'out' => 0.60],
        'gemini-2.0-flash' => ['in' => 0.10, 'out' => 0.40],
        'gpt-4.1' => ['in' => 2.00, 'out' => 8.00],
        'gpt-4.1-mini' => ['in' => 0.40, 'out' => 1.60],
        'gpt-4o' => ['in' => 2.50, 'out' => 10.00],
        'gpt-4o-mini' => ['in' => 0.15, 'out' => 0.60],
        'claude-sonnet-4-5' => ['in' => 3.00, 'out' => 15.00],
        'claude-3-7-sonnet-latest' => ['in' => 3.00, 'out' => 15.00],
        'claude-3-5-haiku-latest' => ['in' => 0.80, 'out' => 4.00],
    ];

    public function __construct(
        protected AutoBlogSettingsService $settings
    ) {}

    /**
     * Resolve provider, model, and API key for either 'writer' or 'critic' role.
     *
     * @return array{provider: string, model: string, api_key: string, base_url: string}
     */
    public function resolveProfile(string $role = 'writer'): array
    {
        $all = $this->settings->all();

        $writerProvider = strtolower(trim((string) ($all['auto_blog_llm_provider'] ?? 'gemini')));
        $writerModel = trim((string) ($all['auto_blog_llm_model'] ?? 'gemini-2.5-pro'));
        $writerKey = trim((string) ($all['auto_blog_llm_api_key'] ?? ''));

        if ($role === 'critic') {
            $criticProvider = strtolower(trim((string) ($all['auto_blog_critic_provider'] ?? 'same')));
            $criticModel = trim((string) ($all['auto_blog_critic_model'] ?? ''));
            $criticKey = trim((string) ($all['auto_blog_critic_api_key'] ?? ''));

            if ($criticProvider === '' || $criticProvider === 'same') {
                $criticProvider = $writerProvider;
            }
            if ($criticModel === '') {
                $criticModel = $writerModel;
            }
            if ($criticKey === '' && $criticProvider === $writerProvider) {
                $criticKey = $writerKey;
            }

            return [
                'provider' => $criticProvider,
                'model' => $criticModel,
                'api_key' => $criticKey,
                'base_url' => trim((string) ($all['auto_blog_openrouter_base_url'] ?? 'https://openrouter.ai/api/v1')),
            ];
        }

        return [
            'provider' => $writerProvider,
            'model' => $writerModel,
            'api_key' => $writerKey,
            'base_url' => trim((string) ($all['auto_blog_openrouter_base_url'] ?? 'https://openrouter.ai/api/v1')),
        ];
    }

    public function isConfigured(string $role = 'writer'): bool
    {
        $profile = $this->resolveProfile($role);

        return $profile['api_key'] !== '' && $profile['model'] !== '';
    }

    /**
     * Compute current calendar-month LLM spend and verify against budget circuit breaker.
     */
    public function getMonthlySpendUsd(): float
    {
        try {
            return (float) AutoBlogRun::where('created_at', '>=', now()->startOfMonth())->sum('estimated_cost_usd');
        } catch (\Throwable) {
            return 0.0;
        }
    }

    public function assertWithinMonthlyBudget(): void
    {
        $cap = (float) $this->settings->get('auto_blog_monthly_budget_usd', '25.00');
        if ($cap <= 0) {
            return;
        }

        $spent = $this->getMonthlySpendUsd();
        if ($spent >= $cap) {
            throw new \RuntimeException(
                sprintf('Monthly AI spend cap ($%.2f) reached (spent: $%.2f). Increase cap in Blog Automation Settings to resume.', $cap, $spent)
            );
        }
    }

    /**
     * Execute a structured JSON completion request against the configured LLM provider.
     *
     * @return array{
     *   data: array<string, mixed>,
     *   raw_text: string,
     *   provider: string,
     *   model: string,
     *   prompt_tokens: int,
     *   completion_tokens: int,
     *   cost_usd: float
     * }
     */
    public function generateJson(
        string $systemPrompt,
        string $userPrompt,
        string $role = 'writer',
        float $temperature = 0.65,
        int $maxTokens = 4500,
        ?AutoBlogRun $trackRun = null
    ): array {
        $this->assertWithinMonthlyBudget();

        $profile = $this->resolveProfile($role);
        if ($profile['api_key'] === '') {
            throw new \RuntimeException("AI API key is not configured for provider [{$profile['provider']}] ({$role} role). Add it in Blog Automation > Settings.");
        }

        $result = match ($profile['provider']) {
            'openai' => $this->callOpenAiCompatible('https://api.openai.com/v1/chat/completions', $profile['api_key'], $profile['model'], $systemPrompt, $userPrompt, $temperature, $maxTokens, true),
            'openrouter' => $this->callOpenAiCompatible(rtrim($profile['base_url'], '/') . '/chat/completions', $profile['api_key'], $profile['model'], $systemPrompt, $userPrompt, $temperature, $maxTokens, true, [
                'HTTP-Referer' => config('app.url', 'https://dunesdiscoverytourism.com'),
                'X-Title' => 'Dunes Discovery Autonomous Blog Engine',
            ]),
            'anthropic' => $this->callAnthropic($profile['api_key'], $profile['model'], $systemPrompt, $userPrompt, $temperature, $maxTokens),
            default => $this->callGemini($profile['api_key'], $profile['model'], $systemPrompt, $userPrompt, $temperature, $maxTokens),
        };

        $parsed = $this->decodeJsonObject($result['raw_text']);
        $cost = $this->estimateCost($profile['model'], $result['prompt_tokens'], $result['completion_tokens']);

        if ($trackRun) {
            $trackRun->prompt_tokens = (int) $trackRun->prompt_tokens + $result['prompt_tokens'];
            $trackRun->completion_tokens = (int) $trackRun->completion_tokens + $result['completion_tokens'];
            $trackRun->estimated_cost_usd = round((float) $trackRun->estimated_cost_usd + $cost, 5);
            if (empty($trackRun->llm_provider)) {
                $trackRun->llm_provider = $profile['provider'];
                $trackRun->llm_model = $profile['model'];
            }
            $trackRun->save();
        }

        return [
            'data' => $parsed,
            'raw_text' => $result['raw_text'],
            'provider' => $profile['provider'],
            'model' => $profile['model'],
            'prompt_tokens' => $result['prompt_tokens'],
            'completion_tokens' => $result['completion_tokens'],
            'cost_usd' => $cost,
        ];
    }

    /**
     * Quick connection health probe for CMS Settings "Test AI Connection" button.
     */
    public function testConnection(string $role = 'writer'): array
    {
        $started = microtime(true);
        try {
            $res = $this->generateJson(
                'You are a concise health-check responder. Return valid JSON only.',
                'Reply with JSON: {"status":"ok","message":"connected"}',
                $role,
                0.0,
                120
            );

            return [
                'success' => true,
                'provider' => $res['provider'],
                'model' => $res['model'],
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'message' => 'Connected cleanly to ' . $res['provider'] . ' (' . $res['model'] . ').',
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'message' => $e->getMessage(),
            ];
        }
    }

    protected function callGemini(string $apiKey, string $model, string $systemPrompt, string $userPrompt, float $temperature, int $maxTokens): array
    {
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey);

        $response = Http::timeout(90)->post($endpoint, [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $userPrompt]],
                ],
            ],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxTokens,
                'responseMimeType' => 'application/json',
            ],
        ]);

        if (! $response->successful()) {
            $err = $response->json('error.message') ?: $response->body();
            Log::warning('LlmGateway Gemini error', ['status' => $response->status(), 'error' => mb_substr((string) $err, 0, 400)]);
            throw new \RuntimeException('Gemini API error (HTTP ' . $response->status() . '): ' . mb_substr((string) $err, 0, 260));
        }

        $json = $response->json();
        $text = (string) ($json['candidates'][0]['content']['parts'][0]['text'] ?? '');
        if (trim($text) === '') {
            throw new \RuntimeException('Gemini returned an empty response payload.');
        }

        return [
            'raw_text' => $text,
            'prompt_tokens' => (int) ($json['usageMetadata']['promptTokenCount'] ?? 0),
            'completion_tokens' => (int) ($json['usageMetadata']['candidatesTokenCount'] ?? 0),
        ];
    }

    protected function callOpenAiCompatible(
        string $endpoint,
        string $apiKey,
        string $model,
        string $systemPrompt,
        string $userPrompt,
        float $temperature,
        int $maxTokens,
        bool $jsonMode = true,
        array $extraHeaders = []
    ): array {
        $payload = [
            'model' => $model,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ];
        if ($jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        \App\Services\Security\SafeUrlValidator::assertSafeUrl($endpoint, ! app()->runningUnitTests());

        $client = app()->runningUnitTests()
            ? Http::timeout(90)
            : \App\Services\Security\SafeUrlValidator::httpClient(90, 2);

        $response = $client->withHeaders(array_merge([
            'Authorization' => 'Bearer ' . $apiKey,
            'Content-Type' => 'application/json',
        ], $extraHeaders))->post($endpoint, $payload);

        if (! $response->successful()) {
            $err = $response->json('error.message') ?: $response->body();
            Log::warning('LlmGateway OpenAI-compatible error', ['status' => $response->status(), 'error' => mb_substr((string) $err, 0, 400)]);
            throw new \RuntimeException('LLM API error (HTTP ' . $response->status() . '): ' . mb_substr((string) $err, 0, 260));
        }

        $json = $response->json();
        $text = (string) ($json['choices'][0]['message']['content'] ?? '');
        if (trim($text) === '') {
            throw new \RuntimeException('LLM provider returned empty content.');
        }

        return [
            'raw_text' => $text,
            'prompt_tokens' => (int) ($json['usage']['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($json['usage']['completion_tokens'] ?? 0),
        ];
    }

    protected function callAnthropic(string $apiKey, string $model, string $systemPrompt, string $userPrompt, float $temperature, int $maxTokens): array
    {
        $response = Http::withHeaders([
            'x-api-key' => $apiKey,
            'anthropic-version' => '2023-06-01',
            'Content-Type' => 'application/json',
        ])->timeout(90)->post('https://api.anthropic.com/v1/messages', [
            'model' => $model,
            'max_tokens' => $maxTokens,
            'temperature' => $temperature,
            'system' => $systemPrompt . "\nRespond ONLY with a single valid JSON object. Do not wrap in markdown code fences.",
            'messages' => [
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ]);

        if (! $response->successful()) {
            $err = $response->json('error.message') ?: $response->body();
            Log::warning('LlmGateway Anthropic error', ['status' => $response->status(), 'error' => mb_substr((string) $err, 0, 400)]);
            throw new \RuntimeException('Anthropic API error (HTTP ' . $response->status() . '): ' . mb_substr((string) $err, 0, 260));
        }

        $json = $response->json();
        $text = '';
        foreach (($json['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= (string) ($block['text'] ?? '');
            }
        }
        if (trim($text) === '') {
            throw new \RuntimeException('Anthropic returned empty content.');
        }

        return [
            'raw_text' => $text,
            'prompt_tokens' => (int) ($json['usage']['input_tokens'] ?? 0),
            'completion_tokens' => (int) ($json['usage']['output_tokens'] ?? 0),
        ];
    }

    /**
     * Extract and decode a JSON object even if the model wraps it in markdown fences.
     */
    protected function decodeJsonObject(string $raw): array
    {
        $clean = trim($raw);
        if (str_starts_with($clean, '```')) {
            $clean = (string) preg_replace('/^```(?:json)?\s*/i', '', $clean);
            $clean = (string) preg_replace('/\s*```$/', '', $clean);
            $clean = trim($clean);
        }

        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Fallback: isolate outermost {...}
        $firstBrace = strpos($clean, '{');
        $lastBrace = strrpos($clean, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $slice = substr($clean, $firstBrace, $lastBrace - $firstBrace + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        throw new \RuntimeException('LLM response did not contain valid JSON: ' . mb_substr($clean, 0, 180));
    }

    protected function estimateCost(string $model, int $promptTokens, int $completionTokens): float
    {
        $rate = ['in' => 1.00, 'out' => 4.00];
        $lower = strtolower($model);
        foreach (self::MODEL_RATES as $key => $val) {
            if (str_contains($lower, $key)) {
                $rate = $val;
                break;
            }
        }

        return round((($promptTokens / 1_000_000) * $rate['in']) + (($completionTokens / 1_000_000) * $rate['out']), 5);
    }
}
