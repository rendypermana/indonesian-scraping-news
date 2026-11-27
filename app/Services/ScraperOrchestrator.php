<?php

namespace App\Services;

use App\Models\News;
use App\Models\ScrapeTarget;
use App\Services\Scrapers\DetikScraper;
use App\Services\Scrapers\KumparanScraper;
use App\Services\Scrapers\MerdekaScraper;
use App\Services\Scrapers\MediaIndonesiaScraper;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ScraperOrchestrator
{
    private array $lastDomainRequestTime = [];
    private array $lastRunMessages = [];

    public function __construct(
        private readonly UrlNormalizer $normalizer,
        private readonly DetikScraper $detikScraper,
        private readonly KumparanScraper $kumparanScraper,
        private readonly MerdekaScraper $merdekaScraper,
        private readonly MediaIndonesiaScraper $mediaIndonesiaScraper,
    ) {}

    /**
     * Runs the scraping worker on pending/eligible targets.
     * Returns count of processed targets.
     */
    public function processPendingTargets(int $limit = 10, ?string $source = null): int
    {
        $this->lastRunMessages = [];
        $now = Carbon::now();

        if ($source !== null) {
            $this->ensureDefaultHomepage($source);
        }

        // Find recurring targets that are ready to run again
        $recurringTargets = ScrapeTarget::where('is_recurring', true)
            ->where('status', 'done')
            ->whereNotNull('last_scraped_at');
        if ($source !== null) {
            $recurringTargets->where('source', $source);
        }
        $recurringTargets->each(function (ScrapeTarget $target) use ($now) {
                $interval = $target->recurring_interval_minutes ?: 30;
                if ($target->last_scraped_at->addMinutes($interval)->lte($now)) {
                    $target->update([
                        'status' => 'pending',
                        'attempts' => 0,
                        'next_attempt_at' => null,
                    ]);
                }
        });

        // Get pending or retry-eligible targets
        $targets = ScrapeTarget::where(function ($query) use ($now) {
            $query->where('status', 'pending')
                ->orWhere(function ($q) use ($now) {
                    $q->where('status', 'failed')
                        ->where('attempts', '<', 3)
                        ->whereNotNull('next_attempt_at')
                        ->where('next_attempt_at', '<=', $now);
                })
                ->orWhere(function ($q) use ($now) {
                    // Stale processing recovery (> 15 minutes)
                    $q->where('status', 'processing')
                        ->where('started_at', '<=', $now->subMinutes(15));
                });
        });
        if ($source !== null) {
            $targets->where('source', $source);
        }
        $targets = $targets
        ->orderBy('attempts', 'asc')
        ->orderBy('created_at', 'asc')
        ->limit($limit)
        ->get();

        $processedCount = 0;

        foreach ($targets as $target) {
            $this->processSingleTarget($target);
            $processedCount++;
        }

        return $processedCount;
    }

    private function ensureDefaultHomepage(string $source): void
    {
        $url = match ($source) {
            'detik' => 'https://news.detik.com/',
            'kumparan' => 'https://kumparan.com/',
            'merdeka' => 'https://www.merdeka.com/',
            'mediaindonesia' => 'https://mediaindonesia.com/politik-dan-hukum',
            default => throw new Exception("Sumber '{$source}' tidak didukung."),
        };
        $hash = $this->normalizer->hash($url);
        $target = ScrapeTarget::where('url_hash', $hash)->first();

        if (!$target) {
            ScrapeTarget::create([
                'url' => $url,
                'url_hash' => $hash,
                'source' => $source,
                'type' => 'listing',
                'status' => 'pending',
                'is_recurring' => true,
                'recurring_interval_minutes' => 5,
            ]);
            return;
        }

        if ($target->type !== 'listing' || !$target->is_recurring) {
            $target->update([
                'type' => 'listing',
                'is_recurring' => true,
                'recurring_interval_minutes' => 5,
            ]);
        }
    }

    /** @return list<string> */
    public function getLastRunMessages(): array
    {
        return $this->lastRunMessages;
    }

    public function processSingleTarget(ScrapeTarget $target): void
    {
        // Atomic lock to processing
        $affected = ScrapeTarget::where('id', $target->id)
            ->whereIn('status', ['pending', 'failed', 'processing'])
            ->update([
                'status' => 'processing',
                'started_at' => Carbon::now(),
            ]);

        if ($affected === 0) {
            return;
        }

        // Rate limiting cooldown (1 second per host)
        $this->respectPolitenessDelay($target->url);

        try {
            if ($target->type === 'listing') {
                $this->handleListingTarget($target);
            } else {
                $this->handleArticleTarget($target);
            }

            $target->update([
                'status' => 'done',
                'last_scraped_at' => Carbon::now(),
                'error_message' => null,
            ]);
        } catch (Throwable $e) {
            $this->handleTargetFailure($target, $e->getMessage());
        }
    }

    private function handleListingTarget(ScrapeTarget $target): void
    {
        $articleUrls = match ($target->source) {
            'detik' => $this->detikScraper->scrapeListing($target->url),
            'kumparan' => $this->kumparanScraper->scrapeListing($target->url),
            'merdeka' => $this->merdekaScraper->scrapeListing($target->url),
            'mediaindonesia' => $this->mediaIndonesiaScraper->scrapeListing($target->url),
            default => throw new Exception("Sumber '{$target->source}' tidak didukung."),
        };

        $newTargetsCount = 0;
        foreach ($articleUrls as $rawUrl) {
            try {
                $normalized = $this->normalizer->normalize($rawUrl);
                $hash = $this->normalizer->hash($normalized);

                $existingTarget = ScrapeTarget::where('url_hash', $hash)->first();

                if (!$existingTarget) {
                    ScrapeTarget::create([
                        'parent_id' => $target->id,
                        'url' => $normalized,
                        'url_hash' => $hash,
                        'source' => $target->source,
                        'type' => 'article',
                        'status' => 'pending',
                        'is_recurring' => false,
                        'created_by' => $target->created_by,
                    ]);
                    $newTargetsCount++;
                } elseif (
                    $existingTarget->type === 'article'
                    && $existingTarget->status === 'done'
                    && !$existingTarget->news()->exists()
                ) {
                    // A news row may have been deleted while its source target
                    // remains. Requeue it so a listing retry can restore data.
                    $existingTarget->update([
                        'parent_id' => $existingTarget->parent_id ?: $target->id,
                        'status' => 'pending',
                        'attempts' => 0,
                        'next_attempt_at' => null,
                        'error_message' => null,
                    ]);
                    $newTargetsCount++;
                }
            } catch (Exception) {
                // skip invalid
            }
        }

        Log::info("Listing scrape complete for {$target->url}. Found " . count($articleUrls) . " URLs, queued {$newTargetsCount} new.");
        $this->lastRunMessages[] = "DONE listing: {$target->url} - ditemukan "
            . count($articleUrls) . ", antrean baru {$newTargetsCount}";
    }

    private function handleArticleTarget(ScrapeTarget $target): void
    {
        $data = match ($target->source) {
            'detik' => $this->detikScraper->scrapeArticle($target->url),
            'kumparan' => $this->kumparanScraper->scrapeArticle($target->url),
            'merdeka' => $this->merdekaScraper->scrapeArticle($target->url),
            'mediaindonesia' => $this->mediaIndonesiaScraper->scrapeArticle($target->url),
            default => throw new Exception("Sumber '{$target->source}' tidak didukung."),
        };

        News::updateOrCreate(
            ['url_hash' => $target->url_hash],
            [
                'scrape_target_id' => $target->id,
                'source' => $target->source,
                'url' => $target->url,
                'title' => $data['title'] ?? 'Tanpa Judul',
                'description' => $data['description'] ?? null,
                'content' => $data['content'] ?? null,
                'content_partial' => (bool) ($data['content_partial'] ?? false),
                'author' => $data['author'] ?? null,
                'category' => $data['category'] ?? null,
                'image_url' => $data['image_url'] ?? null,
                'published_at' => $data['published_at'] ?? null,
                'scraped_at' => Carbon::now(),
            ]
        );

        $title = $data['title'] ?? 'Tanpa Judul';
        $this->lastRunMessages[] = "DONE artikel [{$target->source}]: {$title}";
    }

    private function handleTargetFailure(ScrapeTarget $target, string $errorMessage): void
    {
        $attempts = $target->attempts + 1;

        // Backoff delays: Attempt 1: 5 min, Attempt 2: 15 min, Attempt 3: terminal fail
        $backoffMinutes = match ($attempts) {
            1 => 5,
            2 => 15,
            default => null,
        };

        $nextAttempt = $backoffMinutes ? Carbon::now()->addMinutes($backoffMinutes) : null;

        $target->update([
            'status' => 'failed',
            'attempts' => $attempts,
            'next_attempt_at' => $nextAttempt,
            'error_message' => substr($errorMessage, 0, 1000),
        ]);

        $this->lastRunMessages[] = "GAGAL [{$target->source}]: {$target->url} - {$errorMessage}";

        Log::warning("Target ID {$target->id} failed (attempt {$attempts}/3): {$errorMessage}");
    }

    private function respectPolitenessDelay(string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST) ?? 'general';
        $now = microtime(true);

        if (isset($this->lastDomainRequestTime[$host])) {
            $elapsed = $now - $this->lastDomainRequestTime[$host];
            if ($elapsed < 1.0) {
                // Sleep remaining time up to 1 second
                usleep((int) ((1.0 - $elapsed) * 1000000));
            }
        }

        $this->lastDomainRequestTime[$host] = microtime(true);
    }
}
