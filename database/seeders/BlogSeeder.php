<?php

namespace Database\Seeders;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogPostFaq;
use App\Models\BlogTag;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class BlogSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Seed Blog Categories
        $catsPath = database_path('seeders/data/blog_categories.json');
        if (File::exists($catsPath)) {
            $cats = json_decode(File::get($catsPath), true);
            foreach ($cats as $cat) {
                BlogCategory::firstOrCreate(
                    ['id' => $cat['id']],
                    [
                        'name' => $cat['name'],
                        'slug' => $cat['slug'],
                        'description' => $cat['description'] ?? null,
                        'meta_title' => $cat['meta_title'] ?? null,
                        'meta_desc' => $cat['meta_desc'] ?? null,
                        'og_image' => $cat['og_image'] ?? null,
                        'priority' => (int) ($cat['priority'] ?? 99),
                        'status' => $cat['status'] ?? 'active',
                    ]
                );
            }
        }

        // 2. Seed Blog Tags
        $tagsPath = database_path('seeders/data/blog_tags.json');
        if (File::exists($tagsPath)) {
            $tags = json_decode(File::get($tagsPath), true);
            foreach ($tags as $tag) {
                BlogTag::firstOrCreate(
                    ['id' => $tag['id']],
                    [
                        'name' => $tag['name'],
                        'slug' => $tag['slug'],
                    ]
                );
            }
        }

        // 3. Seed Blog Posts (preserve canonical JSON IDs across MySQL 8 transaction rollbacks)
        $postsByJsonId = [];
        $postsPath = database_path('seeders/data/blog_posts.json');
        if (File::exists($postsPath)) {
            $posts = json_decode(File::get($postsPath), true);
            $defaultCatId = BlogCategory::value('id');

            foreach ($posts as $p) {
                $targetCatId = ! empty($p['category_id']) ? (BlogCategory::where('id', $p['category_id'])->value('id') ?? $defaultCatId) : $defaultCatId;
                $postAttrs = [
                    'slug' => $p['slug'],
                    'title' => $p['title'],
                    'subtitle' => $p['subtitle'] ?? null,
                    'category_id' => $targetCatId,
                    'excerpt' => $p['excerpt'] ?? null,
                    'content' => $p['content'] ?? '',
                    'author_name' => $p['author_name'] ?? 'Dunes Discovery Tourism',
                    'author_title' => $p['author_title'] ?? null,
                    'author_bio' => $p['author_bio'] ?? null,
                    'author_avatar' => $p['author_avatar'] ?? null,
                    'featured_image' => $p['featured_image'] ?? null,
                    'featured_image_alt' => $p['featured_image_alt'] ?? null,
                    'featured_image_caption' => $p['featured_image_caption'] ?? null,
                    'read_time' => (int) ($p['read_time'] ?? 5),
                    'status' => $p['status'] ?? 'published',
                    'is_featured' => (bool) ($p['is_featured'] ?? false),
                    'priority' => (int) ($p['priority'] ?? 99),
                    'published_at' => ! empty($p['published_at']) ? date('Y-m-d H:i:s', strtotime($p['published_at'])) : now(),
                    'meta_title' => $p['meta_title'] ?? null,
                    'meta_desc' => $p['meta_desc'] ?? null,
                    'meta_keywords' => $p['meta_keywords'] ?? null,
                    'focus_keyword' => $p['focus_keyword'] ?? null,
                    'canonical_url' => $p['canonical_url'] ?? null,
                    'robots' => $p['robots'] ?? 'index, follow',
                    'og_title' => $p['og_title'] ?? null,
                    'og_desc' => $p['og_desc'] ?? null,
                    'og_image' => $p['og_image'] ?? null,
                    'og_type' => $p['og_type'] ?? 'article',
                    'schema_type' => $p['schema_type'] ?? 'BlogPosting',
                    'ai_summary' => $p['ai_summary'] ?? null,
                ];

                $post = BlogPost::where('slug', $p['slug'])->first();
                if ($post) {
                    $post->fill($postAttrs)->save();
                } else {
                    $targetId = isset($p['id']) ? (int) $p['id'] : 0;
                    if ($targetId > 0 && ! BlogPost::whereKey($targetId)->exists()) {
                        $post = new BlogPost;
                        $post->forceFill(array_merge(['id' => $targetId], $postAttrs))->save();
                    } else {
                        $post = BlogPost::create($postAttrs);
                    }
                }

                if (! empty($p['id'])) {
                    $postsByJsonId[(int) $p['id']] = (int) $post->id;
                }
            }
        }

        // 4. Seed Blog Post Tags Relationships
        $validPostIds = BlogPost::pluck('id', 'id')->map(static fn ($id): int => (int) $id)->all();
        $validTagIds = BlogTag::pluck('id', 'id')->map(static fn ($id): int => (int) $id)->all();
        $postTagsPath = database_path('seeders/data/blog_post_tags.json');
        if (File::exists($postTagsPath)) {
            $postTags = json_decode(File::get($postTagsPath), true);
            foreach ($postTags as $pt) {
                $jsonPostId = (int) $pt['post_id'];
                $tagId = (int) $pt['tag_id'];
                $actualPostId = $postsByJsonId[$jsonPostId] ?? ($validPostIds[$jsonPostId] ?? null);
                if ($actualPostId === null || ! isset($validTagIds[$tagId])) {
                    continue;
                }
                DB::table('blog_post_tags')->insertOrIgnore(
                    ['post_id' => $actualPostId, 'tag_id' => $tagId]
                );
            }
        }

        // 5. Seed Blog Post FAQs
        $postFaqsPath = database_path('seeders/data/blog_post_faqs.json');
        if (File::exists($postFaqsPath)) {
            $postFaqs = json_decode(File::get($postFaqsPath), true);
            foreach ($postFaqs as $pf) {
                $jsonPostId = (int) $pf['post_id'];
                $actualPostId = $postsByJsonId[$jsonPostId] ?? ($validPostIds[$jsonPostId] ?? null);
                if ($actualPostId === null) {
                    continue;
                }
                BlogPostFaq::updateOrCreate(
                    ['id' => $pf['id']],
                    [
                        'post_id' => $actualPostId,
                        'question' => $pf['question'],
                        'answer' => $pf['answer'],
                        'priority' => (int) ($pf['priority'] ?? 99),
                    ]
                );
            }
        }
    }
}
