<?php

namespace App\Jobs;

use App\Models\MediaAsset;
use App\Services\ImageOptimizationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class OptimizeMediaAssetJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public int $mediaAssetId) {}

    public function handle(ImageOptimizationService $optimizer): void
    {
        $asset = MediaAsset::find($this->mediaAssetId);
        if (! $asset || ! $asset->is_image) {
            return;
        }

        $absPath = public_path(ltrim((string) $asset->file_path, '/'));
        if (! is_file($absPath)) {
            return;
        }

        try {
            $ext = strtolower((string) pathinfo($absPath, PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'avif'], true) && method_exists($optimizer, 'optimizeFile')) {
                $optimizer->optimizeFile($absPath);
            } elseif (in_array($ext, ['jpg', 'jpeg', 'png'], true) && function_exists('imagewebp')) {
                // Generate companion WebP sibling if GD supports it
                $webpPath = preg_replace('/\.(jpe?g|png)$/i', '.webp', $absPath);
                if ($webpPath && ! is_file($webpPath)) {
                    $img = $ext === 'png' ? @imagecreatefrompng($absPath) : @imagecreatefromjpeg($absPath);
                    if ($img) {
                        @imagewebp($img, $webpPath, 82);
                        @imagedestroy($img);
                    }
                }
            }

            $newSize = @filesize($absPath);
            $asset->update([
                'is_optimized' => true,
                'file_size_bytes' => $newSize !== false ? (int) $newSize : $asset->file_size_bytes,
            ]);
        } catch (\Throwable $e) {
            Log::warning("OptimizeMediaAssetJob failed for MediaAsset #{$this->mediaAssetId}: ".$e->getMessage());
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("OptimizeMediaAssetJob permanently failed for MediaAsset #{$this->mediaAssetId}: ".$exception->getMessage());
    }
}
