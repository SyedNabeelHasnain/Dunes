<?php

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\Faq;
use App\Models\Language;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\WikiPillar;
use App\Services\LocationLandingService;
use App\Services\ReviewMediaGalleryService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LlmsController extends Controller
{
    public function index(): Response
    {
        return $this->directory(false);
    }

    public function full(): Response
    {
        return $this->directory(true);
    }

    private function directory(bool $full): Response
    {
        $key = $full ? 'site_llms_full_txt' : 'site_llms_txt';
        $content = Cache::remember($key, 3600, fn () => $this->buildMarkdown($full));

        return response($content, 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function discoverable(Model $entity): bool
    {
        $meta = $entity->seoMeta;
        $robots = strtolower((string) ($meta?->robots_directive ?: $entity->robots));

        return $meta?->include_in_sitemap !== false
            && ! in_array($meta?->editorial_status, ['draft', 'in_review', 'needs_revision', 'archived'], true)
            && ! str_contains($robots, 'noindex');
    }

    private function buildMarkdown(bool $full): string
    {
        $contactFields = [
            'site_phone' => 'Phone', 'site_email' => 'Email', 'site_address' => 'Office address',
            'company_license_number' => 'Tourism license number', 'site_whatsapp' => 'WhatsApp',
        ];
        $settings = Setting::whereIn('setting_key', ['site_name', ...array_keys($contactFields)])
            ->pluck('setting_value', 'setting_key');
        $siteName = $settings->get('site_name') ?: 'Dunes Discovery Tourism';
        $lines = ["# {$siteName}", ''];
        foreach ($contactFields as $key => $label) {
            if (filled($settings->get($key))) {
                $lines[] = "- {$label}: ".$settings->get($key);
            }
        }

        $summary = Review::publiclyVisible()->ratingAggregate()->first();
        if ($summary->review_count > 0) {
            $lines[] = "- {$summary->review_count} guest reviews submitted directly (".number_format($summary->rating, 1).'/5 average)';
        }

        $lines[] = '';
        $lines[] = $full ? '## SECTION 2: COMMERCIAL TOURS CATALOG' : '## Desert Safaris & Off-Road Adventures, City Tours and Cruises';
        $lines[] = '- [Tours catalog]('.url('/tours').')';
        $relations = $full
            ? ['seoMeta', 'category', 'itineraries', 'contentItems', 'tiers' => fn ($q) => $q->where('tiers.status', 'active')]
            : ['seoMeta'];
        $languages = Language::getActive();
        $tours = Tour::where('status', 'active')->with($relations)->orderBy('priority')->get();
        foreach ($tours as $tour) {
            if (! $this->discoverable($tour)) {
                continue;
            }
            $link = "[{$tour->name}](".url('/'.$tour->slug).')';
            if ($full) {
                $lines[] = '';
                $lines[] = "### {$link}";
                array_push($lines, ...$this->tourDetails($tour, $languages));
            } else {
                $description = trim(strip_tags(resolve_pricing_tokens((string) $tour->short_desc, $tour)));
                $lines[] = '- '.$link.($description === '' ? '' : ': '.$description);
            }
        }

        $lines[] = '';
        $lines[] = '## Hotel pickup hubs';
        foreach (LocationLandingService::getLocations() as $hub) {
            $lines[] = "- [{$hub['name']}](".url('/'.$hub['slug']).')';
            if ($full) {
                foreach ($hub['schedules'] ?? [] as $type => $schedule) {
                    $times = [];
                    foreach (['pickup' => 'Pickup', 'return' => 'Return'] as $field => $label) {
                        if (filled($schedule[$field] ?? null)) {
                            $times[] = $label.' '.$schedule[$field];
                        }
                    }
                    if ($times !== []) {
                        $lines[] = '  - '.Str::headline($type).': '.implode(', ', $times);
                    }
                }
            }
        }

        $lines[] = '';
        $lines[] = '## Travel guides';
        $lines[] = '- [Blog]('.url('/blog').')';
        $blogs = BlogPost::publiclyPublished()->with('seoMeta')->orderByDesc('published_at')->orderByDesc('id')
            ->lazy(20)->filter(fn ($post) => $this->discoverable($post))->take(8);
        foreach ($blogs as $post) {
            $lines[] = "- [{$post->title}](".url('/blog/'.$post->slug).')';
        }

        $lines[] = '';
        $lines[] = '## Company information and support';
        foreach (['About' => '/about', 'Contact' => '/contact', 'Guest videos' => '/gallery?category=videos', 'Frequently asked questions' => '/faq', 'Cancellation and refund policy' => '/cancellation-refund-policy'] as $label => $path) {
            $lines[] = "- [{$label}](".url($path).')';
        }
        if ($full) {
            $faqs = Faq::where('status', 'active')->whereHas('assignments', fn ($q) => $q->where('entity_type', 'general'))->orderBy('priority')->get();
            foreach ($faqs as $faq) {
                $lines[] = '';
                $lines[] = '### '.strip_tags(resolve_pricing_tokens($faq->question));
                $lines[] = trim(strip_tags(resolve_pricing_tokens($faq->answer)));
            }

            $videos = app(ReviewMediaGalleryService::class)->getCustomerVideoReviews(['placement' => 'gallery']);
            foreach ($videos as $video) {
                if (filled($video['transcript'])) {
                    $lines[] = '';
                    $lines[] = '### '.$video['title'];
                    $lines[] = trim(strip_tags($video['transcript']));
                }
            }
        }

        $lines[] = '';
        $lines[] = $full ? '## SECTION 7: GLOBAL MULTILINGUAL PORTALS' : '## International portals';
        foreach ($languages as $language) {
            $label = $full ? "{$language->name} (`{$language->code}`)" : "{$language->name} Portal";
            $lines[] = "- [{$label}](".localized_route('home', [], $language->code).')';
            $lines[] = '  - [Tours catalog]('.localized_route('tours.index', [], $language->code).')';
        }

        $lines[] = '';
        $lines[] = $full ? '## SECTION 8: KNOWLEDGE PORTAL' : '## Knowledge Portal & Desert Safari Wiki';
        $lines[] = '- [Knowledge portal]('.url('/wiki').')';
        $lines[] = '- [Glossary]('.url('/wiki/glossary').')';
        $pillars = WikiPillar::where('status', 'active')->with(['seoMeta', 'articles' => fn ($q) => $q->published()->with('seoMeta')->orderBy('priority')])->orderBy('priority')->get();
        foreach ($pillars as $pillar) {
            if (! $this->discoverable($pillar)) {
                continue;
            }
            $path = '/wiki/'.$pillar->slug;
            $lines[] = "- [{$pillar->name}](".url($path).')';
            $articles = $pillar->articles->filter(fn ($article) => $this->discoverable($article));
            foreach ($full ? $articles : $articles->take(2) as $article) {
                $description = trim(strip_tags((string) $article->excerpt));
                $lines[] = "  - [{$article->title}](".url($path.'/'.$article->slug).')'.($description === '' ? '' : ': '.$description);
            }
        }

        $lines[] = '';
        $lines[] = '## Further information';
        $lines[] = '- [Sitemap]('.url('/sitemap_index.xml').')';
        if (! $full) {
            $lines[] = '- [Full directory]('.url('/llms-full.txt').')';
        }

        return implode("\n", $lines)."\n";
    }

    private function tourDetails(Tour $tour, Collection $languages): array
    {
        $lines = [];
        $fields = [
            'Category' => $tour->category?->name, 'Duration' => $tour->duration,
            'Pickup' => $tour->pickup_time, 'Return' => $tour->dropoff_time,
            'Minimum age (years)' => $tour->min_age, 'Group size' => $tour->group_size,
            'Overview' => $tour->full_desc ?: $tour->short_desc,
        ];
        foreach ($fields as $label => $value) {
            if (filled($value)) {
                $lines[] = "- {$label}: ".trim(strip_tags(resolve_pricing_tokens((string) $value, $tour)));
            }
        }
        foreach ($tour->tiers as $tier) {
            $price = $tier->pivot->price;
            if (is_numeric($price) && $price > 0) {
                $unit = Tier::normalizePriceType($tier->pivot->price_type, $tour);
                $lines[] = "- {$tier->name}: AED {$price} {$unit}";
            }
        }
        foreach ($tour->contentItems->whereIn('type', ['inclusion', 'exclusion'])->sortBy('priority') as $item) {
            $tier = $item->pivot->tier_id ? $tour->tiers->find($item->pivot->tier_id) : null;
            if ($item->pivot->tier_id && ! $tier) {
                continue;
            }
            $label = $item->type === 'inclusion' ? 'Included' : 'Excluded';
            $package = $tier ? " ({$tier->name})" : '';
            $lines[] = "- {$label}{$package}: ".resolve_pricing_tokens($item->title, $tour);
        }
        foreach ($tour->itineraries as $step) {
            $lines[] = '- '.resolve_pricing_tokens($step->title, $tour).': '.trim(strip_tags(resolve_pricing_tokens((string) $step->description, $tour)));
        }
        foreach ($languages as $language) {
            $lines[] = "- [{$language->name} booking page](".localized_route('tours.show', $tour->slug, $language->code).')';
        }

        return $lines;
    }
}
