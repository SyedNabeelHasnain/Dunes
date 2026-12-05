<?php

namespace Tests\Feature;

use App\Models\AutoBlogKeyword;
use App\Models\AutoBlogRun;
use App\Models\AutoBlogTrendSnapshot;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Language;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Models\Tour;
use App\Models\User;
use App\Services\AutoBlog\AutoBlogPipelineOrchestrator;
use App\Services\AutoBlog\AutoBlogSettingsService;
use App\Services\AutoBlog\BlogQualityGateService;
use App\Services\AutoBlog\BlogUniquenessService;
use App\Services\AutoBlog\DubaiTrendDiscoveryService;
use App\Services\AutoBlog\NicheKeywordSelectorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AutonomousBlogEngineTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        Language::firstOrCreate(['code' => 'en'], [
            'name' => 'English',
            'native_name' => 'English',
            'direction' => 'ltr',
            'is_default' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Language::firstOrCreate(['code' => 'ar'], [
            'name' => 'Arabic',
            'native_name' => 'العربية',
            'direction' => 'rtl',
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 2,
        ]);
        Language::clearLanguageCache();

        BlogCategory::firstOrCreate(['slug' => 'desert-safari'], [
            'name' => 'Desert Safari',
            'status' => 'active',
            'priority' => 1,
        ]);

        $cat = Category::firstOrCreate(['slug' => 'desert-safari'], [
            'name' => 'Desert Safari',
            'status' => 'active',
        ]);

        Tour::firstOrCreate(['slug' => 'evening-desert-safari-dubai'], [
            'category_id' => $cat->id,
            'name' => 'Evening Desert Safari Dubai',
            'short_desc' => 'Red dunes bashing and BBQ dinner.',
            'full_desc' => 'Complete evening safari in Lahbab Red Dunes.',
            'price' => 180,
            'duration' => '6 Hours',
            'status' => 'active',
            'priority' => 1,
        ]);
    }

    public function test_migration_seeds_niche_keywords_and_weighted_selector_picks_three_distinct_keywords(): void
    {
        $this->assertGreaterThanOrEqual(40, AutoBlogKeyword::count());

        /** @var NicheKeywordSelectorService $selector */
        $selector = app(NicheKeywordSelectorService::class);
        $picked = $selector->selectRandomKeywords(3);

        $this->assertCount(3, $picked);
        $this->assertCount(3, array_unique(array_column($picked, 'id')));

        $selector->markKeywordsUsed($picked);
        foreach ($picked as $p) {
            $kw = AutoBlogKeyword::findOrFail($p['id']);
            $this->assertSame(1, $kw->usage_count);
            $this->assertNotNull($kw->last_used_at);
        }
    }

    public function test_automation_uses_configured_provider_keys_when_cms_keys_are_blank(): void
    {
        config([
            'services.auto_blog.llm.openai' => 'test-openai-key',
            'services.auto_blog.pexels' => 'test-pexels-key',
            'services.auto_blog.pixabay' => 'test-pixabay-key',
        ]);
        $settings = app(AutoBlogSettingsService::class);
        $settings->update(['auto_blog_llm_provider' => 'openai']);

        $config = $settings->all();

        $this->assertSame('test-openai-key', $config['auto_blog_llm_api_key']);
        $this->assertSame('test-pexels-key', $config['auto_blog_pexels_api_key']);
        $this->assertSame('test-pixabay-key', $config['auto_blog_pixabay_api_key']);
    }

    public function test_dubai_trends_rss_parsing_brand_safety_filtering_and_bridgeability_selection(): void
    {
        $rssXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss xmlns:ht="https://trends.google.com/trending/rss" version="2.0">
  <channel>
    <title>Daily Search Trends</title>
    <item>
      <title>Massive earthquake tragedy update</title>
      <ht:approx_traffic>50000+</ht:approx_traffic>
    </item>
    <item>
      <title>Dubai Winter Festival Global Village</title>
      <ht:approx_traffic>20000+</ht:approx_traffic>
      <ht:news_item><ht:news_item_title>Dubai Winter Festival draws record tourists</ht:news_item_title><ht:news_item_source>Gulf News</ht:news_item_source></ht:news_item>
    </item>
    <item>
      <title>Abu Dhabi Weekend Events Yas Island</title>
      <ht:approx_traffic>10000+</ht:approx_traffic>
    </item>
    <item>
      <title>Dubai Marina Sunset Cruise Season</title>
      <ht:approx_traffic>5000+</ht:approx_traffic>
    </item>
  </channel>
</rss>
XML;

        Http::fake([
            'https://trends.google.com/trending/rss*' => Http::response($rssXml, 200, ['Content-Type' => 'application/xml']),
            'https://news.google.com/rss/*' => Http::response('<rss><channel></channel></rss>', 200),
        ]);

        /** @var DubaiTrendDiscoveryService $svc */
        $svc = app(DubaiTrendDiscoveryService::class);
        $selected = $svc->selectTopThreeTrends(null, true);

        $this->assertCount(3, $selected);
        $keywords = array_column($selected, 'keyword');
        $this->assertNotContains('Massive earthquake tragedy update', $keywords);
        $this->assertDatabaseHas('auto_blog_trend_snapshots', [
            'keyword' => 'Massive earthquake tragedy update',
            'safety_status' => 'blocked_safety',
        ]);
    }

    public function test_deterministic_quality_gate_blocks_em_dashes_emojis_cliches_h1_short_copy_and_broken_links(): void
    {
        /** @var BlogQualityGateService $gate */
        $gate = app(BlogQualityGateService::class);

        $badDraft = [
            'title' => 'Dubai Safari Guide ✨ — Unforgettable Journey',
            'subtitle' => 'Delve into the rich tapestry of Lahbab.',
            'excerpt' => 'Short.',
            'meta_title' => 'Short',
            'meta_desc' => 'Short desc',
            'focus_keyword' => '',
            'content_html' => '<h1>Duplicate H1</h1><h2>Only One Section</h2><p>Welcome — let us delve into a hidden gem ✨ with <a href="/nonexistent-fake-tour-999">fake tour</a>.</p>',
            'faqs' => [],
        ];

        $res = $gate->evaluateDeterministic($badDraft, [], [['keyword' => 'Lahbab Red Dunes desert safari Dubai']], false);
        $this->assertFalse($res['passed']);
        $this->assertGreaterThan(0, $res['dash_count']);
        $this->assertGreaterThan(0, $res['emoji_count']);
        $this->assertNotEmpty($res['cliches_found']);
        $this->assertContains('/nonexistent-fake-tour-999', $res['broken_links']);

        // Valid ~850-word draft with zero forbidden elements passes cleanly
        $cleanHtml = $this->buildCleanEnglishHtml();
        $goodDraft = [
            'title' => 'Planning a Dubai Winter Weekend: Lahbab Red Dunes and Evening Logistics',
            'subtitle' => 'Practical timings, vehicle safety checks, and family packing guidance for visiting Dubai during cooler winter months.',
            'excerpt' => 'A detailed local field guide covering Lahbab Red Dunes desert safari schedules, private 4x4 pickups, and practical winter packing tips for Dubai travelers.',
            'meta_title' => 'Dubai Winter Weekend Lahbab Red Dunes Safari Logistics Guide',
            'meta_desc' => 'Plan your Dubai winter weekend with practical Lahbab Red Dunes desert safari timings, private 4x4 hotel pickup advice, and real local packing checklists.',
            'focus_keyword' => 'dubai winter weekend lahbab desert safari logistics',
            'content_html' => $cleanHtml,
            'faqs' => [
                ['question' => 'What temperature should guests expect in Lahbab during winter evenings?', 'answer' => 'Evening temperatures drop near 15 degrees Celsius after sunset, so pack a light fleece or cardigan.'],
                ['question' => 'Does hotel pickup cover Dubai Marina and Downtown?', 'answer' => 'Yes, licensed 4x4 marshals collect guests directly from hotel lobbies across Marina, Downtown, and Deira.'],
            ],
        ];

        $goodRes = $gate->evaluateDeterministic(
            $goodDraft,
            [['keyword' => 'Dubai Winter Festival']],
            [['keyword' => 'Lahbab Red Dunes desert safari Dubai']],
            false
        );

        $this->assertTrue($goodRes['passed'], 'Expected clean draft to pass: ' . json_encode($goodRes['errors']));
        $this->assertSame(0, $goodRes['dash_count']);
        $this->assertSame(0, $goodRes['emoji_count']);
        $this->assertEmpty($goodRes['cliches_found']);
        $this->assertEmpty($goodRes['broken_links']);
    }

    public function test_four_layer_uniqueness_blocks_duplicate_title_slug_focus_keyword_and_body(): void
    {
        $catId = BlogCategory::first()->id;
        $existingBody = $this->buildCleanEnglishHtml();

        $existing = new BlogPost([
            'slug' => 'dubai-winter-lahbab-safari-guide',
            'category_id' => $catId,
            'focus_keyword' => 'dubai winter lahbab desert guide',
            'status' => 'published',
        ]);
        $existing->setTranslation('title', 'en', 'Dubai Winter Lahbab Red Dunes Safari Planning Guide');
        $existing->setTranslation('content', 'en', $existingBody);
        $existing->save();

        /** @var BlogUniquenessService $uniq */
        $uniq = app(BlogUniquenessService::class);

        $dup = $uniq->verifyUniqueness([
            'title' => 'Dubai Winter Lahbab Red Dunes Safari Planning Guide',
            'slug' => 'dubai-winter-lahbab-safari-guide',
            'focus_keyword' => 'dubai winter lahbab desert guide',
            'content_html' => $existingBody,
        ]);

        $this->assertFalse($dup['is_unique']);
        $this->assertNotEmpty($dup['collisions']);

        $fresh = $uniq->verifyUniqueness([
            'title' => 'Hatta Dam Kayaking and Al Qudra Cycling Trail Morning Planner',
            'slug' => 'hatta-dam-kayaking-al-qudra-cycling-planner',
            'focus_keyword' => 'hatta dam kayaking al qudra cycling',
            'content_html' => '<h2>Hajar Mountain Kayaking Logistics</h2><p>Paddlers departing early toward Hatta Dam navigate turquoise reservoir channels carved between jagged Hajar mountain ridges before stopping for traditional Emirati breakfast near the restored fort village and mountain bike loops.</p>',
        ]);

        $this->assertTrue($fresh['is_unique'], 'Expected fresh article to pass uniqueness: ' . json_encode($fresh['collisions']));
    }

    public function test_full_11_stage_pipeline_with_retry_stock_dam_and_arabic_rtl_approval_publish(): void
    {
        /** @var AutoBlogSettingsService $settings */
        $settings = app(AutoBlogSettingsService::class);
        $settings->update([
            'auto_blog_enabled' => '1',
            'auto_blog_publish_mode' => 'approval_queue',
            'auto_blog_llm_provider' => 'gemini',
            'auto_blog_llm_model' => 'gemini-2.5-pro',
            'auto_blog_llm_api_key' => 'test-secret-gemini-key-987654',
            'auto_blog_critic_provider' => 'same',
            'auto_blog_critic_model' => 'gemini-2.5-flash',
            'auto_blog_pexels_api_key' => 'test-pexels-key-12345',
            'auto_blog_stock_priority' => 'pexels,dam_fallback',
            'auto_blog_images_per_post' => '2',
            'auto_blog_auto_indexnow' => '0',
            'auto_blog_notify_admin' => '0',
        ]);

        // Verify secret key is stored encrypted at rest in raw DB table, and transparently decrypted via SettingsService
        $rawStoredKey = \Illuminate\Support\Facades\DB::table('settings')->where('setting_key', 'auto_blog_llm_api_key')->value('setting_value');
        $this->assertStringStartsWith('enc::', (string) $rawStoredKey);
        $this->assertSame('test-secret-gemini-key-987654', $settings->get('auto_blog_llm_api_key'));

        // Create a real valid 1200x800 JPEG image in memory for mocked stock download
        $img = imagecreatetruecolor(1200, 800);
        $sand = imagecolorallocate($img, 214, 134, 72);
        imagefill($img, 0, 0, $sand);
        ob_start();
        imagejpeg($img, null, 85);
        $jpegBytes1 = (string) ob_get_clean();
        imagedestroy($img);

        $img2 = imagecreatetruecolor(1200, 800);
        $sky = imagecolorallocate($img2, 42, 85, 140);
        imagefill($img2, 0, 0, $sky);
        ob_start();
        imagejpeg($img2, null, 85);
        $jpegBytes2 = (string) ob_get_clean();
        imagedestroy($img2);

        $cleanEnHtml = $this->buildCleanEnglishHtml();
        $cleanArHtml = $this->buildCleanArabicHtml();

        $rssXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss xmlns:ht="https://trends.google.com/trending/rss" version="2.0">
  <channel>
    <item><title>Dubai Winter Festival</title><ht:approx_traffic>25000+</ht:approx_traffic></item>
    <item><title>Global Village Dubai Season</title><ht:approx_traffic>15000+</ht:approx_traffic></item>
    <item><title>Abu Dhabi Cultural Weekend</title><ht:approx_traffic>10000+</ht:approx_traffic></item>
  </channel>
</rss>
XML;

        $writerCallCount = 0;
        $criticCallCount = 0;

        Http::fake(function ($request) use ($rssXml, $jpegBytes1, $jpegBytes2, $cleanEnHtml, $cleanArHtml, &$writerCallCount, &$criticCallCount) {
            $url = $request->url();

            if (str_contains($url, 'trends.google.com')) {
                return Http::response($rssXml, 200);
            }
            if (str_contains($url, 'news.google.com')) {
                return Http::response('<rss><channel></channel></rss>', 200);
            }
            if (str_contains($url, 'api.pexels.com')) {
                return Http::response([
                    'photos' => [
                        [
                            'id' => 1001,
                            'width' => 1600,
                            'height' => 1067,
                            'url' => 'https://www.pexels.com/photo/dubai-dunes-1001',
                            'photographer' => 'Rashid Photo',
                            'photographer_url' => 'https://www.pexels.com/@rashid',
                            'alt' => 'Golden red sand dunes in Lahbab desert Dubai at sunset',
                            'src' => ['large2x' => 'https://images.pexels.com/photos/1001/dunes-1.jpg'],
                        ],
                        [
                            'id' => 1002,
                            'width' => 1600,
                            'height' => 1067,
                            'url' => 'https://www.pexels.com/photo/dubai-camp-1002',
                            'photographer' => 'Layla Lens',
                            'photographer_url' => 'https://www.pexels.com/@layla',
                            'alt' => 'Traditional Bedouin camp lanterns in Dubai winter evening',
                            'src' => ['large2x' => 'https://images.pexels.com/photos/1002/dunes-2.jpg'],
                        ],
                    ],
                ], 200);
            }
            if (str_contains($url, 'dunes-1.jpg')) {
                return Http::response($jpegBytes1, 200, ['Content-Type' => 'image/jpeg']);
            }
            if (str_contains($url, 'dunes-2.jpg')) {
                return Http::response($jpegBytes2, 200, ['Content-Type' => 'image/jpeg']);
            }

            if (str_contains($url, 'generativelanguage.googleapis.com')) {
                $bodyStr = json_encode($request->data());

                // Critic / Triage / Semantic Uniqueness calls use gemini-2.5-flash
                if (str_contains($url, 'gemini-2.5-flash')) {
                    if (str_contains($bodyStr, 'Score each UAE Google Trend')) {
                        return $this->geminiJsonResponse([
                            'scores' => [
                                ['id' => 1, 'score' => 90, 'angle' => 'Winter desert plans during Dubai Winter Festival', 'safe' => true],
                                ['id' => 2, 'score' => 88, 'angle' => 'Combining afternoon Global Village with evening safari', 'safe' => true],
                                ['id' => 3, 'score' => 84, 'angle' => 'Planning Abu Dhabi weekend visits from Dubai', 'safe' => true],
                            ],
                        ]);
                    }
                    if (str_contains($bodyStr, 'existing_catalog')) {
                        return $this->geminiJsonResponse([
                            'is_unique' => true,
                            'overlapping_post_id' => null,
                            'overlap_score_0_to_100' => 12,
                            'reason' => 'Distinct winter festival and desert timing guide.',
                        ]);
                    }

                    $criticCallCount++;
                    // Reject Attempt #1 so we explicitly test the automated topic retry loop!
                    if ($criticCallCount === 1) {
                        return $this->geminiJsonResponse([
                            'scores' => [
                                'human_authenticity' => 62,
                                'trend_bridge_naturalness' => 60,
                                'factual_grounding' => 80,
                                'reader_utility_seo' => 70,
                                'zero_ai_cadence' => 65,
                                'commercial_taste' => 75,
                            ],
                            'overall_score' => 69,
                            'verdict' => 'reject_topic',
                            'issues' => ['Opening felt forced and missed concrete local Lahbab pickup details.'],
                            'summary' => 'Reject topic and re-angle around practical winter itinerary timing.',
                        ]);
                    }

                    return $this->geminiJsonResponse([
                        'scores' => [
                            'human_authenticity' => 92,
                            'trend_bridge_naturalness' => 90,
                            'factual_grounding' => 94,
                            'reader_utility_seo' => 91,
                            'zero_ai_cadence' => 93,
                            'commercial_taste' => 90,
                        ],
                        'overall_score' => 92,
                        'verdict' => 'approve',
                        'strengths' => ['Grounded local details, zero clichés, natural winter bridge.'],
                        'issues' => [],
                        'summary' => 'Ready for publication.',
                    ]);
                }

                // Translation call for ANY active non-English locale (ar, ru, es, it, etc.)
                $reqArr = $request->data();
                $rawPromptText = (string) ($reqArr['contents'][0]['parts'][0]['text'] ?? '');
                if (preg_match('/"target_locale":"([a-z\-]+)"/', $rawPromptText, $lm)) {
                    $tLoc = $lm[1];
                    $faqs = [];
                    if (preg_match_all('/"id":(\d+),"question":/', $rawPromptText, $fm)) {
                        foreach ($fm[1] as $fid) {
                            $faqs[] = [
                                'id' => (int) $fid,
                                'question' => $tLoc === 'ar'
                                    ? 'ما هو أفضل وقت لحجز رحلة سفاري صحراوي في دبي خلال موسم الشتاء؟'
                                    : "[{$tLoc}] Best time to book Lahbab desert safari in winter?",
                                'answer' => $tLoc === 'ar'
                                    ? 'أفضل وقت للحجز هو الفترة المسائية من الساعة الثالثة عصراً للاستمتاع بغروب الشمس في كثبان لهباب الحمراء مع وجبة شواء عربية أصيلة.'
                                    : "[{$tLoc}] Afternoon pickup around 14:45 reaches Lahbab dunes before sunset with camp dinner included.",
                            ];
                        }
                    }

                    if ($tLoc === 'ar') {
                        return $this->geminiJsonResponse([
                            'title' => 'دليل عطلة الشتاء في دبي: تنسيق رحلة كثبان لهباب الحمراء والفعاليات المسائية',
                            'subtitle' => 'مواعيد الانطلاق العملية ونصائح الملابس وتخطيط الرحلات العائلية في صحراء دبي خلال موسم الشتاء.',
                            'excerpt' => 'دليل ميداني شامل يشرح كيفية الجمع بين فعاليات الشتاء في دبي ورحلة سفاري مسائية في كثبان لهباب الحمراء مع سيارات الدفع الرباعي الخاصة.',
                            'content' => $cleanArHtml,
                            'meta_title' => 'دليل سفاري صحراء دبي الشتوي وكثبان لهباب الحمراء',
                            'meta_desc' => 'خطط لعطلتك الشتوية في دبي مع دليل عملي لمواعيد سفاري كثبان لهباب الحمراء وخدمة التوصيل من الفنادق والأنشطة العائلية.',
                            'meta_keywords' => 'سفاري دبي الشتوي, كثبان لهباب الحمراء, سياحة دبي, رحلات صحراوية عائلية',
                            'author_bio' => 'مرشد سياحي معتمد في دبي بخبرة تزيد عن اثني عشر عاماً في قيادة رحلات الصحراء والجولات الثقافية.',
                            'ai_summary' => 'يوضح هذا الدليل كيفية التوفيق بين فعاليات الشتاء في دبي ورحلات سفاري كثبان لهباب الحمراء بجدول زمني مريح ومناسب للعائلات.',
                            'faqs' => $faqs,
                            'tags' => [],
                        ]);
                    }

                    return $this->geminiJsonResponse([
                        'title' => strtoupper($tLoc) . ' Guide: Winter Festival Schedule and Lahbab Red Dunes Safari',
                        'subtitle' => strtoupper($tLoc) . ' practical timings and winter packing guide for Dubai desert visitors.',
                        'excerpt' => strtoupper($tLoc) . ' practical local guide to timing your Lahbab Red Dunes afternoon excursion in Dubai.',
                        'content' => $cleanEnHtml,
                        'meta_title' => strtoupper($tLoc) . ' Dubai Winter Festival and Lahbab Safari Guide',
                        'meta_desc' => strtoupper($tLoc) . ' guide to planning Lahbab Red Dunes desert safaris alongside Dubai Winter Festival visits.',
                        'meta_keywords' => 'Dubai, Lahbab, Safari, ' . strtoupper($tLoc),
                        'author_bio' => strtoupper($tLoc) . ' licensed Dubai safari marshal and UAE travel editor.',
                        'ai_summary' => strtoupper($tLoc) . ' summary of winter desert safari pickup timings and Lahbab comfort.',
                        'faqs' => $faqs,
                        'tags' => [],
                    ]);
                }

                // Writer calls (gemini-2.5-pro)
                $writerCallCount++;
                // Read selected niche keywords from prompt so draft satisfies deterministic coverage check
                $reqArr = $request->data();
                $promptTxt = (string) ($reqArr['contents'][0]['parts'][0]['text'] ?? '');
                $injectedNicheLine = '';
                if (preg_match('/"required_niche_keywords_3":(\[[^\]]+\])/', $promptTxt, $km)) {
                    $kws = json_decode($km[1], true) ?: [];
                    $injectedNicheLine = '<p>Many visitors combine ' . implode(', ', array_map('e', $kws)) . ' with practical Dubai Winter Festival, Global Village Dubai Season, and Abu Dhabi Cultural Weekend scheduling across the Emirates.</p>';
                }

                $attemptHtml = $cleanEnHtml . "\n" . $injectedNicheLine;

                return $this->geminiJsonResponse([
                    'topic_angle' => 'Connects Dubai Winter Festival and Global Village peak season crowds with smarter afternoon red dune scheduling.',
                    'title' => $writerCallCount === 1
                        ? 'Generic Attempt One Dubai Desert Post'
                        : 'Dubai Winter Festival Schedule: Combining Lahbab Dunes and Evening Plans',
                    'subtitle' => 'Real pickup windows, highway transit times, and winter temperature advice for UAE visitors.',
                    'slug' => 'dubai-winter-festival-lahbab-evening-schedule-' . $writerCallCount,
                    'category_slug' => 'desert-safari',
                    'focus_keyword' => 'dubai winter festival lahbab evening schedule',
                    'secondary_keywords' => ['Dubai Winter Festival', 'Lahbab Red Dunes', 'Evening Desert Safari Dubai', 'Global Village timing'],
                    'meta_title' => 'Dubai Winter Festival and Lahbab Desert Safari Timing Guide',
                    'meta_desc' => 'Learn how to plan Lahbab Red Dunes desert safaris alongside Dubai Winter Festival and Global Village visits with real pickup times and winter packing advice.',
                    'meta_keywords' => 'Dubai Winter Festival, Lahbab Red Dunes, Dubai evening safari, Global Village Dubai',
                    'excerpt' => 'A practical local guide to timing your Lahbab Red Dunes afternoon excursion alongside Dubai Winter Festival evenings without rushing hotel transfers.',
                    'ai_summary' => 'Dubai winter visitors can comfortably pair morning sightseeing with a 14:45 Lahbab Red Dunes safari pickup, returning by 21:15 in mild 18 C evening weather.',
                    'tags' => ['Dubai Winter', 'Lahbab Dunes', 'Desert Planning'],
                    'content_html' => $attemptHtml,
                    'chart_spec' => [
                        'title' => 'Dubai Winter Excursion Comfort Score by Time Slot',
                        'subtitle' => 'Based on average December temperatures and dune lighting',
                        'unit' => '%',
                        'bars' => [
                            ['label' => 'Morning Sunrise Slot (07:00)', 'value' => 88, 'display' => '88% Comfort', 'note' => 'Crisp sand and zero crowds'],
                            ['label' => 'Evening Sunset Safari (14:45)', 'value' => 96, 'display' => '96% Comfort', 'note' => 'Peak golden hour light and camp dinner'],
                            ['label' => 'Midday Open Desert (12:30)', 'value' => 64, 'display' => '64% Comfort', 'note' => 'Brighter overhead glare for photos'],
                        ],
                    ],
                    'faqs' => [
                        ['question' => 'Can you visit Global Village and do a desert safari on the same day?', 'answer' => 'It is better to split them across two evenings because evening safaris run from 14:45 until 21:15 while Global Village opens at 16:00.'],
                        ['question' => 'What clothing works best for Dubai winter desert evenings?', 'answer' => 'Wear breathable cotton layers for afternoon dune driving and carry a light jacket or shawl once temperatures dip near 15 C after sunset.'],
                        ['question' => 'Are hotel pickups included from Dubai Marina and Downtown?', 'answer' => 'Yes, licensed 4x4 drivers collect guests directly from hotel lobbies across Marina, Palm Jumeirah, Downtown, and Deira.'],
                    ],
                    'image_search_queries' => ['Dubai red sand dunes sunset', 'Bedouin camp desert evening Dubai'],
                ]);
            }

            return Http::response([], 404);
        });

        /** @var AutoBlogPipelineOrchestrator $orchestrator */
        $orchestrator = app(AutoBlogPipelineOrchestrator::class);
        $run = $orchestrator->createRun('manual', $this->admin->id);

        try {
            $finished = $orchestrator->runFull($run);

            $stepTrace = $finished->steps->map(fn ($s) => "{$s->stage_key}#{$s->attempt_number}[{$s->status}]: {$s->summary}")->implode(' || ');
            $this->assertSame('awaiting_approval', $finished->status, 'Run error: ' . ($finished->error_message ?? 'none') . ' | Steps: ' . $stepTrace);
            $this->assertSame(2, $finished->attempts_count, 'Expected Attempt #1 rejection and Attempt #2 approval.');
            $this->assertNotNull($finished->blog_post_id);
            $this->assertSame(92, $finished->overall_quality_score);
            $this->assertTrue((bool) ($finished->verification_report_json['all_passed'] ?? false));

            // Verify DAM MediaAsset records were created and physical files exist
            $this->assertGreaterThanOrEqual(2, MediaAsset::where('category', 'blogs')->count());
            $draftPost = BlogPost::with('faqs')->findOrFail($finished->blog_post_id);
            $this->assertSame('draft', $draftPost->status);
            $this->assertTrue($draftPost->hasTranslation('content', 'ar'));
            $this->assertStringContainsString('data-editorial-chart="1"', (string) $draftPost->getTranslation('content', 'en', false));
            $this->assertStringContainsString('<figure', (string) $draftPost->getTranslation('content', 'en', false));

            // Approve & publish via CMS controller
            $approveRes = $this->actingAs($this->admin)->post("/admin/blog-automation/runs/{$finished->id}/approve");
            $approveRes->assertRedirect("/admin/blog-automation/runs/{$finished->id}");

            $draftPost->refresh();
            $this->assertSame('published', $draftPost->status);
            $this->assertSame('published', $finished->fresh()->status);

            // Live public routes render HTTP 200 in BOTH English and Arabic RTL
            $this->get('/blog/' . $draftPost->slug)->assertOk()->assertSee('Dubai Winter Festival');
            $this->get('/ar/blog/' . $draftPost->slug)->assertOk()->assertSee('دليل عطلة الشتاء في دبي');
        } finally {
            // Clean up generated test image files (WebP/AVIF) from public/images/blog even on assertion failure
            foreach (MediaAsset::where('category', 'blogs')->get() as $asset) {
                $full = public_path(ltrim((string) $asset->file_path, '/'));
                foreach (array_filter([$full, $asset->avif_path ? public_path(ltrim((string) $asset->avif_path, '/')) : null]) as $p) {
                    if (File::exists($p)) {
                        @File::delete($p);
                    }
                }
            }
        }
    }

    public function test_admin_blog_automation_cms_routes_keyword_crud_settings_and_rbac(): void
    {
        foreach (['runs', 'approvals', 'keywords', 'trends', 'settings'] as $tab) {
            $this->actingAs($this->admin)
                ->get('/admin/blog-automation?tab=' . $tab)
                ->assertOk()
                ->assertSee('Autonomous Blog Studio');
        }

        // Add single keyword & bulk import
        $this->actingAs($this->admin)->post('/admin/blog-automation/keywords', [
            'keyword' => 'Hatta mountain kayak and desert combo Dubai',
            'cluster' => 'seasonal_dubai',
            'target_tour_slug' => 'evening-desert-safari-dubai',
            'priority_weight' => 8,
        ])->assertRedirect();
        $this->assertDatabaseHas('auto_blog_keywords', ['keyword' => 'Hatta mountain kayak and desert combo Dubai']);

        $this->actingAs($this->admin)->post('/admin/blog-automation/keywords/bulk', [
            'bulk_keywords' => "Al Qudra desert lakes cycling\nDubai Creek heritage photography walk",
            'cluster' => 'city_tours',
            'priority_weight' => 7,
        ])->assertRedirect();
        $this->assertDatabaseHas('auto_blog_keywords', ['keyword' => 'Al Qudra desert lakes cycling']);

        // Toggle autopilot master kill switch
        $this->actingAs($this->admin)->post('/admin/blog-automation/toggle-master')->assertRedirect();
        $this->assertTrue(app(AutoBlogSettingsService::class)->isEnabled());

        // Read-only viewer blocked from mutating settings or starting runs
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true]);
        $this->actingAs($viewer)->post('/admin/blog-automation/toggle-master')->assertStatus(403);
        $this->actingAs($viewer)->post('/admin/blog-automation/run', ['mode' => 'manual'])->assertStatus(403);
    }

    protected function geminiJsonResponse(array $payload)
    {
        return Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => json_encode($payload, JSON_UNESCAPED_UNICODE)],
                        ],
                    ],
                ],
            ],
            'usageMetadata' => [
                'promptTokenCount' => 500,
                'candidatesTokenCount' => 700,
            ],
        ], 200);
    }

    protected function buildCleanEnglishHtml(): string
    {
        $para = '<p>Planning a winter afternoon across Dubai requires realistic travel buffers between coastal hotels and the open red sand ridges of Lahbab. Highway traffic heading east along Emirates Road E611 picks up shortly after 15:00 during busy December weekends, especially when international travelers arrive for major seasonal events and outdoor markets. Booking a licensed 4x4 hotel transfer with pickup around 14:45 gives your driver enough cushion to deflate tires at the desert staging station before golden hour light hits the tall slip faces. Families traveling with younger children or senior parents often prefer requesting a dedicated private Land Cruiser so the marshal can adjust dune incline angles on demand and skip abrupt crest drops whenever needed. Every licensed vehicle operated by Dunes Discovery Tourism carries roll cages, working seatbelts, cold bottled mineral water, and commercial passenger insurance under DET licensing standards.</p>';

        return <<<HTML
<h2>Timing Your Winter Afternoon Around Dubai Seasonal Crowds</h2>
{$para}
<p>Travelers visiting for the Dubai Winter Festival and Global Village season frequently try to squeeze too many stops into a single evening. A smarter itinerary pairs a relaxed morning coastal walk or Old Dubai souk visit with an afternoon <a href="/evening-desert-safari-dubai">Evening Desert Safari Dubai</a> excursion. You avoid midday highway congestion, reach Lahbab Red Dunes while daylight is warm and crisp, and return to your hotel lobby before 21:30 with energy left for the next morning.</p>
<ul>
    <li><strong>Hotel Lobby Pickup Window:</strong> Expect collection between 14:30 and 15:00 across Dubai Marina, Palm Jumeirah, Downtown, and Deira.</li>
    <li><strong>Staging Area Tire Adjustment:</strong> A quick 15 minute stop lets marshals lower tire pressure for soft sand grip while guests use clean restrooms or rent optional self drive quad bikes.</li>
    <li><strong>Sunset Dune Ridge Stop:</strong> Drivers pause on an elevated crest around 17:15 for crisp photography and sandboarding down smooth slip faces.</li>
    <li><strong>Bedouin Camp Hospitality:</strong> Fresh Arabic coffee, sweet dates, grilled meats, vegetarian mezze, and live Tanoura and fire performances unfold under clear winter skies.</li>
</ul>
<h2>Comparing Morning, Evening, and Private Family Desert Schedules</h2>
<p>Choosing the right slot depends on your travel party age mix, port or flight connections, and appetite for evening camp dining. Use the quick schedule and value reference table below when finalizing your winter Dubai calendar.</p>
<table>
    <thead>
        <tr><th>Safari Option</th><th>Pickup Window</th><th>Return Time</th><th>Typical Rate (AED)</th><th>Best Match</th></tr>
    </thead>
    <tbody>
        <tr><td>Morning Red Dune Safari</td><td>07:00 to 07:30</td><td>11:15</td><td>AED 140 to 220</td><td>Cruise passengers and early risers</td></tr>
        <tr><td>Evening BBQ Camp Safari</td><td>14:30 to 15:00</td><td>21:15</td><td>AED 150 to 350</td><td>First time Dubai visitors and couples</td></tr>
        <tr><td>Private Family 4x4</td><td>Flexible custom slot</td><td>Flexible</td><td>AED 750 to 1100</td><td>Families with toddlers or seniors</td></tr>
    </tbody>
</table>
<h3>Winter Packing Advice From Local Desert Marshals</h3>
<p>Daytime sunshine in Dubai during December and January hovers comfortably around 24 degrees Celsius, tempting visitors to board their 4x4 in thin summer tees. Once the sun clears the horizon in open desert terrain outside the city, wind chill drops temperatures swiftly toward 15 degrees Celsius. Pack a lightweight fleece, comfortable closed sneakers for sandboarding climbs, sunglasses with UV protection, and a portable phone battery pack because cooler air drains smartphone charge faster during sunset video recording.</p>
<h2>Practical Safety Checks and Smart Booking Logistics</h2>
<p>Before confirming any desert trip online, check whether door to door 4x4 hotel pickup is actually included rather than shared roadside bus meeting points. Confirm child booster seat availability in advance, eat a light lunch at least two hours before off road dune driving, and verify transparent 24 hour free cancellation terms in case your flight or Abu Dhabi Cultural Weekend plans shift unexpectedly. Visitors who prefer smooth paved transfer straight to the Bedouin camp without off road bouncing can request direct camp access while still enjoying sunset camel rides, henna art, falcon photos, and full open flame dinner service alongside their family.</p>
<p>Taking ten minutes to match your hotel district, family comfort preferences, and seasonal weather realities ensures your time in the Arabian desert remains calm, organized, and memorable without hidden camp surcharges or rushed transit across town.</p>
<h3>Coordinating Dinner Reservations and Return Drops Across Dubai</h3>
<p>Travelers staying along Jumeirah Beach Residence, Palm Jumeirah, or Business Bay should remember that Friday and Saturday evening traffic returning toward the Marina can add twenty minutes to coastal drop offs. Letting your driver know whether you prefer hotel lobby arrival or direct drop off at Dubai Mall makes the return journey smoother for everyone in the cabin. Guests who plan to dine late after a morning excursion can schedule a relaxed afternoon pool break before stepping out along Marina Walk or Al Seef creek promenade. Families arriving from Riyadh, Doha, Kuwait, London, or Mumbai consistently note that splitting desert activities and city sightseeing across separate days removes rushed transfers and keeps children rested throughout a three or four night holiday. Keeping digital booking vouchers handy on your phone, wearing breathable cotton outfits with closed walking shoes, and confirming vehicle tier details twenty four hours ahead eliminates last minute confusion at pickup time.</p>
<p>Direct local operators communicate driver plate numbers and exact lobby arrival times over WhatsApp roughly thirty minutes before departure, allowing parents to finish coffee or pack camera lenses comfortably upstairs rather than waiting outside in lobby traffic. By aligning realistic highway drive durations, mild December evening air, and transparent per vehicle or per guest pricing, your Dubai winter itinerary flows effortlessly from skyline landmarks out into the crimson dunes of Lahbab and back before bedtime.</p>
HTML;
    }

    protected function buildCleanArabicHtml(): string
    {
        $arPara = '<p>يتطلب التخطيط لرحلة مسائية في صحراء دبي خلال موسم الشتاء مراعاة مواعيد الحركة المرورية بين فنادق مرسى دبي ووسط المدينة وبين كثبان لهباب الحمراء المفتوحة. تزداد حركة السير على طريق الإمارات بعد الساعة الثالثة عصراً خلال عطلات نهاية الأسبوع في فصل الشتاء، ولذلك فإن الحجز المبكر لخدمة التوصيل بسيارة دفع رباعي مرخصة من بهو الفندق يمنح السائق وقتاً كافياً للوصول إلى محطة الاستراحة وتخفيف ضغط الإطارات قبل غروب الشمس. تفضل الكثير من العائلات الخليجية والعربية اختيار سيارة خاصة لتحديد سرعة القيادة فوق الكثبان بما يناسب الأطفال وكبار السن، مع توفر جميع وسائل السلامة ومياه الشرب الباردة والتأمين التجاري الشامل.</p>';

        return <<<HTML
<h2>تنظيم جدول رحلتك الشتوية في دبي وكثبان لهباب الحمراء</h2>
{$arPara}
<p>يحاول الكثير من الزوار الجمع بين عدة وجهات في مساء واحد، ولكن الأفضل دائماً تخصيص الصباح لجولة المدينة وتخصيص فترة ما بعد الظهر لرحلة <a href="/evening-desert-safari-dubai">سفاري صحراء دبي المسائي</a> للاستمتاع بأجواء الغروب ووجبة الشواء العربية والعروض التراثية الحية في المخيم البدوي.</p>
<ul>
    <li><strong>موعد التوصيل من الفندق:</strong> بين الساعة الثانية والنصف والثالثة عصراً من جميع مناطق دبي الرئيسية.</li>
    <li><strong>استراحة تجهيز الإطارات:</strong> توقف سريع لمدة ربع ساعة قبل دخول الكثبان الحمراء مع إمكانية تجربة الدراجات الرباعية.</li>
    <li><strong>وقفة تصوير الغروب:</strong> التوقف فوق قمم الكثبان الرملية لالتقاط صور تذكارية وممارسة التزلج على الرمال.</li>
    <li><strong>الضيافة البدوية والعشاء:</strong> القهوة العربية والتمور والمشويات الطازجة وعروض التنورة والنار تحت سماء الشتاء الصافية.</li>
</ul>
<h2>مقارنة مواعيد رحلات السفاري الصباحية والمسائية والخاصة</h2>
<p>يعتمد اختيار الباقة المناسبة على أعمار أفراد العائلة وبرنامج الرحلة اليومي في دبي وأبوظبي، ويوفر الجدول التالي مقارنة سريعة وواضحة للأسعار والمواعيد.</p>
<table>
    <thead>
        <tr><th>نوع الرحلة</th><th>وقت الانطلاق</th><th>العودة</th><th>السعر التقريبي</th></tr>
    </thead>
    <tbody>
        <tr><td>السفاري الصباحي</td><td>07:00 صباحاً</td><td>11:15 صباحاً</td><td>140 إلى 220 درهم</td></tr>
        <tr><td>السفاري المسائي مع العشاء</td><td>02:45 عصراً</td><td>09:15 مساءً</td><td>150 إلى 350 درهم</td></tr>
        <tr><td>سيارة دفع رباعي خاصة</td><td>توقيت مرن</td><td>مرن</td><td>750 إلى 1100 درهم</td></tr>
    </tbody>
</table>
<h3>نصائح الملابس والطقس الشتوي في الصحراء</h3>
<p>تبلغ درجات الحرارة نهاراً في دبي خلال الشتاء نحو أربع وعشرين درجة مئوية، ولكن الهواء الصحراوي يبرد بسرعة بعد غروب الشمس ليقارب خمس عشرة درجة مئوية. لذلك يُنصح بإحضار سترة خفيفة وأحذية رياضية مريحة للتزلج على الرمال ونظارات شمسية وشاحن متنقل للهاتف لتصوير الغروب دون قلق.</p>
<h2>إرشادات السلامة والحجز المباشر في دبي</h2>
<p>تأكد دائماً عند الحجز من شمول التوصيل المباشر من الفندق بسيارة دفع رباعي مرخصة بدلاً من نقاط التجمع العامة، واطلب مقاعد الأطفال مسبقاً مع تناول وجبة خفيفة قبل موعد القيادة بساعتين. كما يمكن للسيدات الحوامل وكبار السن طلب التوصيل المباشر إلى المخيم البدوي عبر الطرق الممهدة للاستمتاع بركوب الجمال والعشاء والعروض التراثية بكل راحة وأمان طوال الأمسية.</p>
<p>ينصح خبراء السياحة في دبي أيضاً بالتأكد من تفاصيل الإلغاء المجاني قبل أربع وعشرين ساعة من موعد الرحلة لمرونة التعديل عند تغير مواعيد الطيران أو برامج الجولات الأخرى في أبوظبي والقرية العالمية. ويحرص السائقون المرخصون على إرسال رقم لوحة السيارة وتوقيت الوصول الدقيق عبر تطبيق واتساب قبل نصف ساعة من الانطلاق، مما يوفر للعائلات والضيوف تجربة منظمة ومريحة منذ لحظة المغادرة من الفندق وحتى العودة مساءً بكل سلاسة واطمئنان.</p>
<p>سواء كنت تزور دولة الإمارات العربية المتحدة في عطلة نهاية أسبوع قصيرة من المملكة العربية السعودية أو الكويت أو قطر أو في إجازة عائلية أطول من أوروبا وآسيا، فإن اختيار التوقيت المناسب لرحلة كثبان لهباب الحمراء يمنحك فرصة مثالية لاكتشاف جمال الصحراء العربية الأصيلة مع خدمات ضيافة راقية وجودة عالية تناسب جميع الأعمار وتلبي تطلعات المسافرين الباحثين عن تجربة موثوقة ومنظمة.</p>
HTML;
    }
}
