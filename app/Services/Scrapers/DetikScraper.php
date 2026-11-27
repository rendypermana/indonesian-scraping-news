<?php

namespace App\Services\Scrapers;

use App\Services\UrlNormalizer;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DetikScraper
{
    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/133.0.0.0 Safari/537.36';

    public function __construct(
        private readonly UrlNormalizer $normalizer
    ) {}

    /**
     * Scrapes a Detik.com article.
     * Returns array with keys: title, description, content, content_partial, author, category, image_url, published_at
     */
    public function scrapeArticle(string $url): array
    {
        // Detik supports ?single=1 for multi-page articles
        $fetchUrl = $url;
        if (!str_contains($fetchUrl, 'single=1')) {
            $fetchUrl .= (str_contains($fetchUrl, '?') ? '&' : '?') . 'single=1';
        }

        $response = Http::withHeaders([
            'User-Agent' => self::USER_AGENT,
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
        ])->timeout(20)->get($fetchUrl);

        if (!$response->successful()) {
            throw new Exception("Gagal mengambil artikel Detik (HTTP {$response->status()}): {$url}");
        }

        $html = $response->body();
        return $this->parseArticleHtml($html, $url);
    }

    /**
     * Scrapes a Detik listing page and extracts article URLs.
     */
    public function scrapeListing(string $url): array
    {
        $response = Http::withHeaders([
            'User-Agent' => self::USER_AGENT,
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        ])->timeout(20)->get($url);

        if (!$response->successful()) {
            throw new Exception("Gagal mengambil listing Detik (HTTP {$response->status()}): {$url}");
        }

        $html = $response->body();
        return $this->extractListingUrls($html);
    }

    public function parseArticleHtml(string $html, string $url): array
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);

        // 1. Title
        $title = $this->queryMeta($xpath, 'og:title')
            ?: $this->queryText($xpath, "//h1[contains(@class, 'detail__title')]")
            ?: $this->queryText($xpath, "//h1");
        $title = trim(preg_replace('/\s+/', ' ', $title ?? ''));
        // Remove Detik suffix if present
        $title = preg_replace('/\s*-\s*detik[a-zA-Z]*$/i', '', $title);

        // 2. Description
        $description = $this->queryMeta($xpath, 'og:description')
            ?: $this->queryText($xpath, "//div[contains(@class, 'detail__sub-title')]")
            ?: $this->queryMeta($xpath, 'description');
        $description = trim(preg_replace('/\s+/', ' ', $description ?? ''));

        // 3. Author
        $author = $this->queryMeta($xpath, 'author')
            ?: $this->queryMeta($xpath, 'dable:author')
            ?: $this->queryText($xpath, "//div[contains(@class, 'detail__author')]")
            ?: $this->queryText($xpath, "//span[contains(@class, 'author')]");
        $author = trim(preg_replace('/\s+/', ' ', $author ?? ''));
        // Clean "detikNews - " or prefix
        $author = preg_replace('/^[a-zA-Z]+\s*-\s*/', '', $author);

        // 4. Category
        $category = null;
        $breadcrumb = $this->queryText($xpath, "//div[contains(@class, 'page__breadcrumb')]");
        if ($breadcrumb) {
            $parts = array_map('trim', explode('>', $breadcrumb));
            if (count($parts) >= 2) {
                $category = $parts[1];
            }
        }
        if (!$category) {
            $category = $this->extractCategoryFromUrl($url);
        }

        // 5. Image URL
        $imageUrl = $this->queryMeta($xpath, 'og:image');

        // 6. Published Date
        $dateRaw = $this->queryMeta($xpath, 'publishdate')
            ?: $this->queryMeta($xpath, 'dable:item_id')
            ?: $this->queryText($xpath, "//div[contains(@class, 'detail__date')]")
            ?: $this->queryText($xpath, "//div[contains(@class, 'date')]");
        $publishedAt = $this->parseIndonesianDate($dateRaw);

        // 7. Content
        $contentNode = $xpath->query("//div[contains(@class, 'detail__body-text')]")->item(0)
            ?: $xpath->query("//div[contains(@class, 'detail__body')]")->item(0);

        $content = '';
        $contentPartial = false;

        if ($contentNode) {
            // Clean up unnecessary tags
            $junkQueries = [
                ".//script",
                ".//style",
                ".//table[contains(@class, 'linksisip')]",
                ".//div[contains(@class, 'detail__read-too')]",
                ".//div[contains(@class, 'paradetiksik')]",
                ".//div[contains(@class, 'clearfix') and contains(@class, 'mb20')]",
                ".//div[contains(@class, 'video-container')]",
                ".//iframe",
            ];
            foreach ($junkQueries as $jq) {
                $junkNodes = $xpath->query($jq, $contentNode);
                foreach ($junkNodes as $jn) {
                    $jn->parentNode?->removeChild($jn);
                }
            }

            $paragraphs = [];
            $pNodes = $xpath->query(".//p", $contentNode);
            if ($pNodes->length > 0) {
                foreach ($pNodes as $p) {
                    $pText = trim(preg_replace('/\s+/', ' ', $p->textContent));
                    // Skip editorial ads or "Simak selengkapnya"
                    if (str_starts_with($pText, 'Simak Video') || str_starts_with($pText, '(Gambas:') || empty($pText)) {
                        continue;
                    }
                    $paragraphs[] = $pText;
                }
                $content = implode("\n\n", $paragraphs);
            } else {
                $content = trim(preg_replace('/\s+/', ' ', $contentNode->textContent));
            }
        }

        if (empty($content) && !empty($description)) {
            $content = $description;
            $contentPartial = true;
        }

        libxml_clear_errors();

        return [
            'title' => $title ?: 'Tanpa Judul',
            'description' => $description ?: null,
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
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);

        $urls = [];
        $nodes = $xpath->query("//a[@href]");
        foreach ($nodes as $node) {
            $href = trim($node->getAttribute('href'));
            if (preg_match('#https?://[a-zA-Z0-9.-]*detik\.com/[a-zA-Z0-9_-]+/d-\d+#', $href)) {
                try {
                    $normalized = $this->normalizer->normalize($href);
                    $urls[$normalized] = true;
                } catch (Exception) {
                    // skip invalid
                }
            }
        }

        libxml_clear_errors();
        return array_keys($urls);
    }

    private function queryMeta(DOMXPath $xpath, string $property): ?string
    {
        $node = $xpath->query("//meta[@property='{$property}']/@content")->item(0)
            ?: $xpath->query("//meta[@name='{$property}']/@content")->item(0);
        return $node ? trim($node->nodeValue) : null;
    }

    private function queryText(DOMXPath $xpath, string $query): ?string
    {
        $node = $xpath->query($query)->item(0);
        return $node ? trim($node->textContent) : null;
    }

    private function extractCategoryFromUrl(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST) ?? '';
        $subdomain = explode('.', $host)[0] ?? '';
        if ($subdomain && !in_array($subdomain, ['www', 'detik'])) {
            return ucfirst($subdomain);
        }

        $path = trim(parse_url($url, PHP_URL_PATH) ?? '', '/');
        $segments = explode('/', $path);
        return isset($segments[0]) ? ucfirst($segments[0]) : null;
    }

    public function parseIndonesianDate(?string $raw): ?string
    {
        if (!$raw) {
            return null;
        }

        // Standard ISO date already?
        try {
            return Carbon::parse($raw)->toDateTimeString();
        } catch (Exception) {
            // Proceed to Indonesian regex matching
        }

        // Example: "Kamis, 27 Feb 2025 14:30 WIB"
        $months = [
            'januari' => '01', 'jan' => '01',
            'februari' => '02', 'feb' => '02',
            'maret' => '03', 'mar' => '03',
            'april' => '04', 'apr' => '04',
            'mei' => '05',
            'juni' => '06', 'jun' => '06',
            'juli' => '07', 'jul' => '07',
            'agustus' => '08', 'agt' => '08', 'agu' => '08',
            'september' => '09', 'sep' => '09',
            'oktober' => '10', 'okt' => '10',
            'november' => '11', 'nov' => '11',
            'desember' => '12', 'des' => '12',
        ];

        $pattern = '/(\d{1,2})\s+([a-zA-Z]+)\s+(\d{4})\s+(\d{1,2}:\d{2})(:\d{2})?\s*(WIB|WITA|WIT)?/i';
        if (preg_match($pattern, $raw, $matches)) {
            $day = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
            $monthName = strtolower($matches[2]);
            $month = $months[$monthName] ?? '01';
            $year = $matches[3];
            $time = $matches[4];
            if (empty($matches[5])) {
                $time .= ':00';
            } else {
                $time .= $matches[5];
            }
            $tz = strtoupper($matches[6] ?? 'WIB');
            $tzMap = ['WIB' => '+07:00', 'WITA' => '+08:00', 'WIT' => '+09:00'];
            $offset = $tzMap[$tz] ?? '+07:00';

            try {
                return Carbon::parse("{$year}-{$month}-{$day}T{$time}{$offset}")->timezone('Asia/Jakarta')->toDateTimeString();
            } catch (Exception) {
                return null;
            }
        }

        return null;
    }
}