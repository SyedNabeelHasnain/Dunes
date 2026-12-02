<?php

namespace App\Console\Commands;

use App\Http\Controllers\SitemapController;
use App\Models\BlogPost;
use App\Services\Governance\ConfigAuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class PublishScheduledBlogsCommand extends Command
{
    protected $signature = 'blog:publish-scheduled';

    protected $description = 'Transition scheduled BlogPost entries whose published_at timestamp has elapsed into live published status.';

    public function handle(ConfigAuditService $audit): int
    {
        $due = BlogPost::where('status', 'scheduled')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->get();

        if ($due->isEmpty()) {
            $this->info('No scheduled blog posts due for publishing.');

            return self::SUCCESS;
        }

        $count = 0;
        foreach ($due as $post) {
            $post->update(['status' => 'published']);
            if ($post->seoMeta && $post->seoMeta->editorial_status !== 'published') {
                $post->seoMeta->update(['editorial_status' => 'published']);
            }
            $audit->log(
                section: 'editorial',
                action: 'scheduled_publish',
                settingKey: "blog_post:{$post->id}",
                oldValue: 'scheduled',
                newValue: 'published',
                entityType: BlogPost::class,
                entityId: $post->id,
                summary: "Auto-published scheduled blog post #{$post->id}: {$post->title}",
            );
            $count++;
        }

        Cache::forget('site_home_cache');
        Cache::forget('site_llms_txt');
        Cache::forget('site_llms_full_txt');
        SitemapController::flushAllSitemapCaches();

        $this->info("Published {$count} scheduled blog post(s).");

        return self::SUCCESS;
    }
}
