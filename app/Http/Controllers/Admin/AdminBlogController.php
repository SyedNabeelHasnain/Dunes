<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SitemapController;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogPostFaq;
use App\Models\BlogTag;
use App\Models\Language;
use App\Services\MediaManagerService;
use App\Traits\NormalizesLocalizedInputs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AdminBlogController extends Controller
{
    use NormalizesLocalizedInputs;

    /**
     * Display a listing of blog posts.
     */
    public function index()
    {
        $posts = BlogPost::with('category')->orderBy('created_at', 'desc')->get();

        return view('admin.blogs.index', compact('posts'));
    }

    /**
     * Show the form for creating a new post.
     */
    public function create()
    {
        $categories = BlogCategory::where('status', 'active')->orderBy('priority', 'asc')->get();
        $tags = BlogTag::all();
        $languages = Language::getActive();

        return view('admin.blogs.create', compact('categories', 'tags', 'languages'));
    }

    /**
     * Store a newly created post.
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required',
            'content' => 'required',
            'excerpt' => 'required',
            'category_id' => 'required|integer|exists:blog_categories,id',
            'status' => 'required|string|in:draft,published,scheduled',
            'featured_image' => $request->hasFile('featured_image') ? 'file|mimes:jpeg,png,jpg,webp,avif|max:8192' : 'nullable|string|max:500',
            'og_image' => $request->hasFile('og_image') ? 'file|mimes:jpeg,png,jpg,webp,avif|max:8192' : 'nullable|string|max:500',
        ]);

        $data = $this->normalizeLocalizedData(
            $request->except(['tags', 'featured_image', 'og_image']),
            ['title', 'subtitle', 'excerpt', 'content', 'meta_title', 'meta_desc', 'meta_keywords', 'author_bio', 'ai_summary']
        );
        $baseSlug = Str::slug($this->extractSlugSource($request->title)) ?: 'article';
        $slug = $baseSlug;
        $counter = 1;
        while (BlogPost::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$counter;
            $counter++;
        }
        $data['slug'] = $slug;

        if ($request->hasFile('featured_image')) {
            $data['featured_image'] = $request->file('featured_image')->store('blogs', 'public');
            try {
                app(MediaManagerService::class)->scanAndSyncFile(public_path('storage/'.$data['featured_image']), 'blogs');
            } catch (\Throwable $e) {
                Log::debug('AdminBlogController featured_image media sync failed on create', ['error' => $e->getMessage()]);
            }
        } elseif ($request->filled('featured_image')) {
            $data['featured_image'] = ltrim(trim($request->input('featured_image')), '/');
        }

        if ($request->hasFile('og_image')) {
            $data['og_image'] = $request->file('og_image')->store('blogs', 'public');
            try {
                app(MediaManagerService::class)->scanAndSyncFile(public_path('storage/'.$data['og_image']), 'blogs');
            } catch (\Throwable $e) {
                Log::debug('AdminBlogController og_image media sync failed on create', ['error' => $e->getMessage()]);
            }
        } elseif ($request->filled('og_image')) {
            $data['og_image'] = ltrim(trim($request->input('og_image')), '/');
        }

        if ($request->input('status') === 'published' && empty($request->input('published_at'))) {
            $data['published_at'] = now();
        }

        $post = BlogPost::create($data);

        // Sync tags
        if ($request->has('tags')) {
            $tagsInput = (array) $request->input('tags', []);
            $tagIds = [];
            foreach ($tagsInput as $rawTag) {
                foreach (explode(',', (string) $rawTag) as $tagName) {
                    $trimmedTag = trim($tagName);
                    if ($trimmedTag !== '' && Str::slug($trimmedTag) !== '') {
                        $tag = BlogTag::firstOrCreate(
                            ['slug' => Str::slug($trimmedTag)],
                            ['name' => $trimmedTag]
                        );
                        $tagIds[] = $tag->id;
                    }
                }
            }
            $post->tags()->sync(array_values(array_unique($tagIds)));
        }

        Cache::forget('sitemap_blogs_xml');
        Cache::forget('sitemap_images_xml');
        SitemapController::flushAllSitemapCaches();

        return redirect()->route('admin.blogs.index')->with('success', 'Blog post created successfully.');
    }

    /**
     * Show the form for editing the specified post.
     */
    public function edit(string $id)
    {
        $post = BlogPost::with(['tags', 'faqs' => fn ($q) => $q->orderBy('priority')->orderBy('id')])->findOrFail($id);
        $categories = BlogCategory::where('status', 'active')->orderBy('priority', 'asc')->get();
        $tags = BlogTag::all();
        $languages = Language::getActive();

        return view('admin.blogs.edit', compact('post', 'categories', 'tags', 'languages'));
    }

    /**
     * Update the specified post.
     */
    public function update(Request $request, string $id)
    {
        $post = BlogPost::findOrFail($id);

        $request->validate([
            'title' => 'required',
            'content' => 'required',
            'excerpt' => 'required',
            'category_id' => 'required|integer|exists:blog_categories,id',
            'status' => 'required|string|in:draft,published,scheduled',
            'featured_image' => $request->hasFile('featured_image') ? 'file|mimes:jpeg,png,jpg,webp,avif|max:8192' : 'nullable|string|max:500',
            'og_image' => $request->hasFile('og_image') ? 'file|mimes:jpeg,png,jpg,webp,avif|max:8192' : 'nullable|string|max:500',
        ]);

        $data = $this->normalizeLocalizedData(
            $request->except(['tags', 'featured_image', 'og_image']),
            ['title', 'subtitle', 'excerpt', 'content', 'meta_title', 'meta_desc', 'meta_keywords', 'author_bio', 'ai_summary'],
            $post
        );
        if ($request->filled('slug') || empty($post->slug)) {
            $slugSource = $request->filled('slug') ? $request->input('slug') : $this->extractSlugSource($request->title);
            $baseSlug = Str::slug($slugSource) ?: 'article';
            $slug = $baseSlug;
            $counter = 1;
            while (BlogPost::where('slug', $slug)->where('id', '!=', $post->id)->exists()) {
                $slug = $baseSlug.'-'.$counter;
                $counter++;
            }
            $data['slug'] = $slug;
        } else {
            unset($data['slug']);
        }

        if ($request->hasFile('featured_image')) {
            $data['featured_image'] = $request->file('featured_image')->store('blogs', 'public');
            try {
                app(MediaManagerService::class)->scanAndSyncFile(public_path('storage/'.$data['featured_image']), 'blogs');
            } catch (\Throwable $e) {
                Log::debug('AdminBlogController featured_image media sync failed on update', ['post_id' => $post->id, 'error' => $e->getMessage()]);
            }
        } elseif ($request->filled('featured_image')) {
            $data['featured_image'] = ltrim(trim($request->input('featured_image')), '/');
        }

        if ($request->hasFile('og_image')) {
            $data['og_image'] = $request->file('og_image')->store('blogs', 'public');
            try {
                app(MediaManagerService::class)->scanAndSyncFile(public_path('storage/'.$data['og_image']), 'blogs');
            } catch (\Throwable $e) {
                Log::debug('AdminBlogController og_image media sync failed on update', ['post_id' => $post->id, 'error' => $e->getMessage()]);
            }
        } elseif ($request->filled('og_image')) {
            $data['og_image'] = ltrim(trim($request->input('og_image')), '/');
        }

        if ($request->input('status') === 'published' && empty($post->published_at)) {
            $data['published_at'] = now();
        }

        $post->update($data);

        try {
            if (method_exists($post, 'recordRevision')) {
                $post->refresh();
                $post->recordRevision('Updated blog article via CMS editor');
            }
        } catch (\Throwable $e) {
            Log::debug('AdminBlogController revision recording failed', ['post_id' => $post->id, 'error' => $e->getMessage()]);
        }

        // Sync tags
        if ($request->has('tags')) {
            $tagsInput = (array) $request->input('tags', []);
            $tagIds = [];
            foreach ($tagsInput as $rawTag) {
                foreach (explode(',', (string) $rawTag) as $tagName) {
                    $trimmedTag = trim($tagName);
                    if ($trimmedTag !== '' && Str::slug($trimmedTag) !== '') {
                        $tag = BlogTag::firstOrCreate(
                            ['slug' => Str::slug($trimmedTag)],
                            ['name' => $trimmedTag]
                        );
                        $tagIds[] = $tag->id;
                    }
                }
            }
            $post->tags()->sync(array_values(array_unique($tagIds)));
        }

        Cache::forget('sitemap_blogs_xml');
        Cache::forget('sitemap_images_xml');
        SitemapController::flushAllSitemapCaches();

        return redirect()->route('admin.blogs.index')->with('success', 'Blog post updated successfully.');
    }

    /**
     * Remove the specified post.
     */
    public function destroy(string $id)
    {
        $post = BlogPost::findOrFail($id);
        $post->delete();

        Cache::forget('sitemap_blogs_xml');
        Cache::forget('sitemap_images_xml');
        SitemapController::flushAllSitemapCaches();

        return redirect()->route('admin.blogs.index')->with('success', 'Blog post deleted successfully.');
    }

    /**
     * Toggle published/draft status of a blog post.
     */
    public function toggleStatus(string $id)
    {
        $post = BlogPost::findOrFail($id);
        $post->status = $post->status === 'published' ? 'draft' : 'published';
        if ($post->status === 'published' && empty($post->published_at)) {
            $post->published_at = now();
        }
        $post->save();

        Cache::forget('sitemap_blogs_xml');
        Cache::forget('sitemap_images_xml');
        SitemapController::flushAllSitemapCaches();

        return response()->json([
            'success' => true,
            'status' => $post->status,
            'message' => 'Article status updated to '.ucfirst($post->status).'.',
        ]);
    }

    /**
     * Store a new FAQ item for a blog post.
     */
    public function storeFaq(Request $request, string $id)
    {
        $post = BlogPost::findOrFail($id);
        $request->validate([
            'question' => 'required',
            'answer' => 'required',
            'priority' => 'nullable|integer|min:0',
        ]);

        $data = $this->normalizeLocalizedData($request->only(['question', 'answer']), ['question', 'answer']);
        $data['post_id'] = $post->id;
        $data['priority'] = (int) $request->input('priority', 0);

        BlogPostFaq::create($data);

        return redirect()->route('admin.blogs.edit', $post->id)->with('success', 'Blog FAQ added successfully.');
    }

    /**
     * Update an existing blog post FAQ item.
     */
    public function updateFaq(Request $request, string $faqId)
    {
        $faq = BlogPostFaq::findOrFail($faqId);
        $request->validate([
            'question' => 'required',
            'answer' => 'required',
            'priority' => 'nullable|integer|min:0',
        ]);

        $data = $this->normalizeLocalizedData($request->only(['question', 'answer']), ['question', 'answer'], $faq);
        $data['priority'] = (int) $request->input('priority', $faq->priority);

        $faq->update($data);

        return redirect()->route('admin.blogs.edit', $faq->post_id)->with('success', 'Blog FAQ updated successfully.');
    }

    /**
     * Delete a blog post FAQ item.
     */
    public function destroyFaq(string $faqId)
    {
        $faq = BlogPostFaq::findOrFail($faqId);
        $postId = $faq->post_id;
        $faq->delete();

        return redirect()->route('admin.blogs.edit', $postId)->with('success', 'Blog FAQ deleted successfully.');
    }
}
