<?php

namespace App\Services\Scrapers;

use App\Services\UrlNormalizer;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Exception;
use Illuminate\Support\Facades\Http;

class KumparanScraper
{
    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/133.0.0.0 Safari/537.36';

    public function __construct(
        private readonly UrlNormalizer $normalizer
    ) {}

    /**
     * Scrapes Kumparan article.
     */
    public function scrapeArticle(string $url): array
    {
        $response = Http::withHeaders([
            'User-Agent' => self::USER_AGENT,
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
        ])->timeout(20)->get($url);

        if (!$response->successful()) {
            throw new Exception("Gagal mengambil artikel Kumparan (HTTP {$response->status()}): {$url}");
        }

        $html = $response->body();
        return $this->parseArticleHtml($html, $url);
    }

    /**
     * Scrapes Kumparan listing/topic/trending and extracts article URLs.
     */
    public function scrapeListing(string $url): array
    {
        $response = Http::withHeaders([
            'User-Agent' => self::USER_AGENT,
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        ])->timeout(20)->get($url);

        if (!$response->successful()) {
            throw new Exception("Gagal mengambil listing Kumparan (HTTP {$response->status()}): {$url}");
        }

        $html = $response->body();
        $urls = $this->extractListingUrls($html);

        // The homepage currently renders its news cards client-side, so its
        // initial HTML mostly contains topic/navigation links. Kumparan's
        // official news sitemap provides the server-readable latest articles.
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        if ($path === '/') {
            $urls = array_values(array_unique(array_merge($urls, $this->latestNewsFromSitemap())));
        }

        return $urls;
    }

    public function parseArticleHtml(string $html, string $url): array
    {
        $candidates = [];

        // Attempt 1: Parse from __NEXT_DATA__ script.
        $nextData = $this->extractNextData($html);
        if ($nextData) {
            $candidates[] = $this->parseFromNextData($nextData, $url);
        }

        // Attempt 2: JSON-LD commonly exposes the complete articleBody even
        // when the visible page body is rendered by JavaScript.
        $jsonLd = $this->parseFromJsonLd($html, $url);
        if ($jsonLd) {
            $candidates[] = $jsonLd;
        }

        // Attempt 3: Parse from DOM / Meta.
        $candidates[] = $this->parseFromDom($html, $url);

        // Do not stop at a description fallback. Choose the source containing
        // the most article text, then fill missing metadata from other sources.
        usort($candidates, fn (array $a, array $b) =>
            mb_strlen((string) ($b['content'] ?? '')) <=> mb_strlen((string) ($a['content'] ?? ''))
        );
        $best = array_shift($candidates);

        foreach ($candidates as $candidate) {
            foreach ($best as $key => $value) {
                if (($value === null || $value === '') && !empty($candidate[$key])) {
                    $best[$key] = $candidate[$key];
                }
            }
        }

        return $best;
    }

    private function extractNextData(string $html): ?array
    {
        if (preg_match('#<script id="__NEXT_DATA__" type="application/json">(.*?)</script>#s', $html, $matches)) {
            $json = json_decode($matches[1], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
                return $json;
            }
        }
        return null;
    }

    private function parseFromNextData(array $json, string $url): array
    {
        $props = $json['props']['pageProps'] ?? [];
        $story = $props['story'] ?? $props['data'] ?? [];
        if (!is_array($story) || $story === [] || empty($story['title'] ?? $story['headline'] ?? null)) {
            $story = $this->findStoryPayload($props) ?? [];
        }

        $title = $story['title'] ?? $story['headline'] ?? null;
        $description = $story['description'] ?? $story['summary'] ?? null;
        $author = $story['author']['name'] ?? $story['user']['name'] ?? null;
        $category = $story['topic']['name'] ?? $story['category']['name'] ?? $story['channel']['name'] ?? null;

        $imageUrl = $story['cover']['url'] ?? $story['image']['url'] ?? null;
        if ($imageUrl && !str_starts_with($imageUrl, 'http')) {
            $imageUrl = 'https://blue.kumparan.com/image/upload/' . ltrim($imageUrl, '/');
        }

        $publishedAt = null;
        $pubRaw = $story['publishedAt'] ?? $story['createdAt'] ?? null;
        if ($pubRaw) {
            try {
                $publishedAt = Carbon::parse($pubRaw)->timezone('Asia/Jakarta')->toDateTimeString();
            } catch (Exception) {
                $publishedAt = null;
            }
        }

        // Kumparan has used several editor payload shapes over time. Content can
        // be a HTML string, an array of blocks, or nested below data/children.
        $paragraphs = $this->extractContentParagraphs(
            $story['content'] ?? $story['body'] ?? $story['storyContent'] ?? null
        );

        $content = implode("\n\n", $paragraphs);
        $contentPartial = false;

        if (empty($content) && !empty($description)) {
            $content = $description;
            $contentPartial = true;
        }

        return [
            'title' => $title,
            'description' => $description,
            'content' => $content,
            'content_partial' => $contentPartial,
            'author' => $author,
            'category' => $category,
            'image_url' => $imageUrl,
            'published_at' => $publishedAt,
        ];
    }

    private function parseFromJsonLd(string $html, string $url): ?array
    {
        if (!preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $matches)) {
            return null;
        }

        foreach ($matches[1] as $rawJson) {
            $json = json_decode(html_entity_decode($rawJson, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
            if (!is_array($json)) {
                continue;
            }

            $article = $this->findJsonLdArticle($json);
            if (!$article) {
                continue;
            }

            $author = $article['author'] ?? null;
            if (is_array($author)) {
                $author = isset($author['name']) ? $author['name'] : ($author[0]['name'] ?? null);
            }

            $image = $article['image'] ?? null;
            if (is_array($image)) {
                $image = $image['url'] ?? $image[0] ?? null;
            }

            $publishedAt = null;
            if (!empty($article['datePublished'])) {
                try {
                    $publishedAt = Carbon::parse($article['datePublished'])->timezone('Asia/Jakarta')->toDateTimeString();
                } catch (Exception) {
                    $publishedAt = null;
                }
            }

            $paragraphs = $this->extractContentParagraphs($article['articleBody'] ?? null);

            return [
                'title' => $article['headline'] ?? $article['name'] ?? null,
                'description' => $article['description'] ?? null,
                'content' => $paragraphs ? implode("\n\n", $paragraphs) : null,
                'content_partial' => $paragraphs === [],
                'author' => is_string($author) ? $author : null,
                'category' => $article['articleSection'] ?? $this->extractCategoryFromUrl($url),
                'image_url' => is_string($image) ? $image : null,
                'published_at' => $publishedAt,
            ];
        }

        return null;
    }

    private function findJsonLdArticle(array $node): ?array
    {
        $type = $node['@type'] ?? null;
        $types = is_array($type) ? $type : [$type];
        if (array_intersect($types, ['NewsArticle', 'Article', 'ReportageNewsArticle'])) {
            return $node;
        }

        foreach ($node as $value) {
            if (is_array($value) && ($article = $this->findJsonLdArticle($value))) {
                return $article;
            }
        }

        return null;
    }

    private function findStoryPayload(array $node): ?array
    {
        if (
            !empty($node['title'] ?? $node['headline'] ?? null)
            && (
                array_key_exists('content', $node)
                || !empty($node['body'] ?? $node['storyContent'] ?? null)
            )
        ) {
            return $node;
        }

        foreach ($node as $value) {
            if (is_array($value) && ($story = $this->findStoryPayload($value))) {
                return $story;
            }
        }

        return null;
    }

    public function parseFromDom(string $html, string $url): array
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);

        $title = $this->queryMeta($xpath, 'og:title')
            ?: $this->queryText($xpath, "//h1")
            ?: 'Tanpa Judul';
        $title = preg_replace('/\s*\|\s*kumparan.*$/i', '', trim($title));

        $description = $this->queryMeta($xpath, 'og:description')
            ?: $this->queryMeta($xpath, 'description');

        $author = $this->queryMeta($xpath, 'author')
            ?: $this->queryText($xpath, "//span[contains(@class, 'Author')]");

        $category = $this->queryMeta($xpath, 'article:section')
            ?: $this->extractCategoryFromUrl($url);

        $imageUrl = $this->queryMeta($xpath, 'og:image');

        $pubRaw = $this->queryMeta($xpath, 'article:published_time');
        $publishedAt = null;
        if ($pubRaw) {
            try {
                $publishedAt = Carbon::parse($pubRaw)->timezone('Asia/Jakarta')->toDateTimeString();
            } catch (Exception) {
                $publishedAt = null;
            }
        }

        // Article body paragraphs
        $paragraphs = [];
        $pNodes = $xpath->query("//div[contains(@data-qa-id, 'story-content')]//p");
        if (!$pNodes || $pNodes->length === 0) {
            $pNodes = $xpath->query("//article//p");
        }

        if ($pNodes && $pNodes->length > 0) {
            foreach ($pNodes as $p) {
                $t = trim(preg_replace('/\s+/', ' ', $p->textContent));
                if (!empty($t) && !str_starts_with($t, 'ADVERTISEMENT')) {
                    $paragraphs[] = $t;
                }
            }
        }

        $content = implode("\n\n", $paragraphs);
        $contentPartial = false;

        if (empty($content) && !empty($description)) {
            $content = $description;
            $contentPartial = true;
        }

        libxml_clear_errors();

        return [
            'title' => $title,
            'description' => $description,
            'content' => $content ?: null,
            'content_partial' => $contentPartial,
            'author' => $author ?: null,
            'category' => $category ?: null,
            'image_url' => $imageUrl ?: null,
            'published_at' => $publishedAt,
        ];
    }

    public function extractListingUrls(string $html): array
    {
        $urls = [];

        // Try extracting from __NEXT_DATA__ first
        $nextData = $this->extractNextData($html);
        if ($nextData) {
            $jsonString = json_encode($nextData);
            if (preg_match_all('#https?://kumparan\.com/[a-zA-Z0-9_-]+/[a-zA-Z0-9_-]+-[a-zA-Z0-9]{5,}#', $jsonString, $matches)) {
                foreach ($matches[0] as $m) {
                    try {
                    $normalized = $this->normalizer->normalize($m);
                    if ($this->normalizer->detectType($normalized, 'kumparan') === 'article') {
                        $urls[$normalized] = true;
                    }
                    } catch (Exception) {}
                }
            }
        }

        // Also inspect HTML DOM links
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);

        $nodes = $xpath->query("//a[@href]");
        foreach ($nodes as $node) {
            $href = trim($node->getAttribute('href'));
            if (str_starts_with($href, '/')) {
                $href = 'https://kumparan.com' . $href;
            }

            // Kumparan story slug format: /{user|channel}/{slug-title}-{hash}
            if (preg_match('#^https://kumparan\.com/[a-zA-Z0-9_-]+/[a-zA-Z0-9_-]+-[a-zA-Z0-9]{5,}$#', $href)) {
                try {
                    $normalized = $this->normalizer->normalize($href);
                    if ($this->normalizer->detectType($normalized, 'kumparan') === 'article') {
                        $urls[$normalized] = true;
                    }
                } catch (Exception) {}
            }
        }

        libxml_clear_errors();
        return array_keys($urls);
    }

    /** @return list<string> */
    private function latestNewsFromSitemap(int $limit = 25): array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => self::USER_AGENT,
                'Accept' => 'application/xml,text/xml;q=0.9,*/*;q=0.8',
            ])->timeout(20)->get('https://kumparan.com/sitemap_channel_news.xml');

            if (!$response->successful()) {
                return [];
            }

            preg_match_all('#<loc>\s*(?:<!\[CDATA\[)?\s*(https://kumparan\.com/[^<\]\s]+)#i', $response->body(), $matches);
            $urls = [];
            foreach ($matches[1] ?? [] as $rawUrl) {
                $normalized = $this->normalizer->normalize(html_entity_decode($rawUrl, ENT_QUOTES | ENT_XML1, 'UTF-8'));
                if ($this->normalizer->detectType($normalized, 'kumparan') === 'article') {
                    $urls[] = $normalized;
                }
                if (count($urls) >= $limit) {
                    break;
                }
            }

            return array_values(array_unique($urls));
        } catch (Exception) {
            return [];
        }
    }

    private function queryMeta(DOMXPath $xpath, string $property): ?string
    {
        $node = $xpath->query("//meta[@property='{$property}']/@content")->item(0)
            ?: $xpath->query("//meta[@name='{$property}']/@content")->item(0);
        return $node ? trim($node->nodeValue) : null;
    }

    /** @return list<string> */
    private function extractContentParagraphs(mixed $content): array
    {
        if (is_string($content)) {
            $decoded = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $this->extractContentParagraphs($decoded);
            }

            return $this->paragraphsFromHtmlOrText($content);
        }

        if (!is_array($content)) {
            return [];
        }

        $paragraphs = [];
        $type = strtolower((string) ($content['type'] ?? ''));

        foreach (['text', 'html', 'value'] as $key) {
            if (isset($content[$key]) && is_string($content[$key])) {
                $paragraphs = array_merge($paragraphs, $this->paragraphsFromHtmlOrText($content[$key]));
            }
        }

        if (isset($content['data']) && is_string($content['data']) && in_array($type, ['paragraph', 'text', 'unstyled', ''], true)) {
            $paragraphs = array_merge($paragraphs, $this->paragraphsFromHtmlOrText($content['data']));
        }

        foreach ($content as $key => $value) {
            if (in_array($key, ['text', 'html', 'value'], true) || ($key === 'data' && is_string($value))) {
                continue;
            }
            if (is_array($value)) {
                $paragraphs = array_merge($paragraphs, $this->extractContentParagraphs($value));
            }
        }

        return array_values(array_filter(array_unique($paragraphs)));
    }

    /** @return list<string> */
    private function paragraphsFromHtmlOrText(string $value): array
    {
        $value = html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($value === '') {
            return [];
        }

        if (str_contains($value, '<')) {
            $value = preg_replace('#<br\s*/?>#i', "\n", $value);
            $value = preg_replace('#</(?:p|div|li|blockquote|h[1-6])>#i', "\n", $value);
            $value = strip_tags($value);
        }

        $parts = preg_split('/\R{1,}/u', $value) ?: [];
        return array_values(array_filter(array_map(
            fn (string $part) => trim(preg_replace('/\s+/u', ' ', $part)),
            $parts
        )));
    }

    private function queryText(DOMXPath $xpath, string $query): ?string
    {
        $node = $xpath->query($query)->item(0);
        return $node ? trim($node->textContent) : null;
    }

    private function extractCategoryFromUrl(string $url): ?string
    {
        $path = trim(parse_url($url, PHP_URL_PATH) ?? '', '/');
        $segments = explode('/', $path);
        return isset($segments[0]) ? ucfirst(str_replace('-', ' ', $segments[0])) : null;
    }
}
