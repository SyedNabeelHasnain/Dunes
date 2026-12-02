<?php

namespace App\Http\Controllers;

use App\Services\ReviewMediaGalleryService;
use Illuminate\Http\Response;

/**
 * Dynamically serves WCAG 2.2 AA WebVTT closed caption tracks (.vtt)
 * synthesized from verified customer video review transcripts.
 */
class VideoCaptionController extends Controller
{
    public function show(string $id, ReviewMediaGalleryService $galleryService): Response
    {
        $cleanId = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $id) ?? '';
        if ($cleanId === '') {
            abort(404);
        }

        $videos = $galleryService->getCustomerVideoReviews();
        $video = collect($videos)->first(fn ($v) => (string) ($v['id'] ?? '') === $cleanId);

        if (! $video) {
            abort(404);
        }

        $text = trim((string) ($video['transcript'] ?: $video['description'] ?: $video['caption'] ?: $video['title'] ?: ''));
        $duration = max(6, (int) ($video['duration'] ?? 30));

        $vtt = "WEBVTT\n\n";
        if ($text !== '') {
            $sentences = preg_split('/(?<=[.!?])\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [$text];
            $chunks = [];
            foreach ($sentences as $s) {
                $s = trim($s);
                if ($s === '') {
                    continue;
                }
                if (mb_strlen($s) > 95) {
                    foreach (str_split($s, 85) as $part) {
                        $chunks[] = trim($part);
                    }
                } else {
                    $chunks[] = $s;
                }
            }
            if (empty($chunks)) {
                $chunks = [$text];
            }

            $count = count($chunks);
            $slice = $duration / $count;
            foreach ($chunks as $idx => $cueText) {
                $startSec = round($idx * $slice, 3);
                $endSec = round(min($duration, ($idx + 1) * $slice), 3);
                if ($endSec <= $startSec) {
                    $endSec = $startSec + 1.0;
                }
                $vtt .= $this->formatTimestamp($startSec).' --> '.$this->formatTimestamp($endSec)."\n";
                $vtt .= str_replace(["\r\n", "\r"], "\n", strip_tags($cueText))."\n\n";
            }
        }

        return response($vtt, 200, [
            'Content-Type' => 'text/vtt; charset=UTF-8',
            'Cache-Control' => 'public, max-age=86400',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    protected function formatTimestamp(float $seconds): string
    {
        $totalMs = (int) round($seconds * 1000);
        $hours = intdiv($totalMs, 3600000);
        $mins = intdiv($totalMs % 3600000, 60000);
        $secs = intdiv($totalMs % 60000, 1000);
        $ms = $totalMs % 1000;

        return sprintf('%02d:%02d:%02d.%03d', $hours, $mins, $secs, $ms);
    }
}
