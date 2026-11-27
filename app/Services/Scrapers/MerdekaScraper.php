<?php

namespace App\Services\Scrapers;

use App\Services\UrlNormalizer;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Exception;
use Illuminate\Support\Facades\Http;

class MerdekaScraper
{
    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/133.0.0.0 Safari/537.36';

    public function __construct(private readonly UrlNormalizer $normalizer) {}

    public function scrapeListing(string $url): array
    {
        $response = $this->request($url);
        return $this->extractListingUrls($response->body());
    }

    public function scrapeArticle(string $url): array
    {
        $response = $this->request($url);
        return $this->parseArticleHtml($response->body(), $url);
    }

    private function request(string $url): \Illuminate\Http\Client\Response
    {
        $response = Http::withHeaders([
            'User-Agent' => self::USER_AGENT,
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
        ])->timeout(20)->get($url);

        if (!$response->successful()) {
            throw new Exception("Gagal mengambil halaman Merdeka (HTTP {$response->status()}): {$url}");
        }

        return $response;
    }

    public function extractListingUrls(string $html): array
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $urls = [];

        foreach ($xpath->query('//a[@href]') as $node) {
            $href = trim($node->getAttribute('href'));
            if (str_starts_with($href, '/')) {
                $href = 'https://www.merdeka.com'.$href;
            }
            if (!preg_match('~^https?://(?:www\.)?merdeka\.com/[^/]+/read/\d+/[^/?#]+~i', $href, $matches)) {
                continue;
            }
            try {
                $normalized = $this->normalizer->normalize($matches[0]);
                $urls[$normalized] = true;
            } catch (Exception) {
                // Skip malformed links.
            }
        }

        libxml_clear_errors();
        return array_keys($urls);
    }

    public function parseArticleHtml(string $html, string $url): array
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $jsonLd = $this->findNewsArticle($this->extractJsonLd($xpath));

        $title = $jsonLd['headline'] ?? $this->queryMeta($xpath, 'og:title') ?? $this->queryText($xpath, '//h1');
        $description = $jsonLd['description'] ?? $this->queryMeta($xpath, 'og:description') ?? $this->queryMeta($xpath, 'description');
        $author = $this->extractAuthor($jsonLd['author'] ?? null) ?? $this->queryMeta($xpath, 'author');
        $imageUrl = $this->extractImage($jsonLd['image'] ?? null) ?? $this->queryMeta($xpath, 'og:image');
        $category = $this->extractCategoryFromUrl($url);
        $publishedAt = $this->parseDate($jsonLd['datePublished'] ?? $this->queryMeta($xpath, 'article:published_time'));

        $paragraphs = [];
        $nodes = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' articles-content__body ')]//p");
        foreach ($nodes as $node) {
            $text = trim(preg_replace('/\s+/u', ' ', $node->textContent));
            if ($text !== '' && !preg_match('/^(ADVERTISEMENT|Baca juga:|Simak Video)/i', $text)) {
                $paragraphs[$text] = true;
            }
        }

        $content = implode("\n\n", array_keys($paragraphs));
        $contentPartial = false;
        if ($content === '' && $description) {
            $content = $description;
            $contentPartial = true;
        }

        libxml_clear_errors();
        return [
            'title' => trim((string) $title) ?: 'Tanpa Judul',
            'description' => $description ? trim($description) : null,
            'content' => $content ?: null,
            'content_partial' => $contentPartial,
            'author' => $author,
            'category' => $category,
            'image_url' => $imageUrl,
            'published_at' => $publishedAt,
        ];
    }

    private function extractJsonLd(DOMXPath $xpath): array
    {
        $items = [];
        foreach ($xpath->query("//script[@type='application/ld+json']") as $node) {
            $decoded = json_decode(html_entity_decode($node->textContent, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
            if (is_array($decoded)) {
                $items[] = $decoded;
            }
        }
        return $items;
    }

    private function findNewsArticle(array $node): ?array
    {
        if (($node['@type'] ?? null) === 'NewsArticle') {
            return $node;
        }
        foreach ($node as $value) {
            if (is_array($value) && ($article = $this->findNewsArticle($value))) {
                return $article;
            }
        }
        return null;
    }

    private function extractAuthor(mixed $author): ?string
    {
        if (is_string($author)) {
            return trim($author) ?: null;
        }
        if (!is_array($author)) {
            return null;
        }
        if (!empty($author['name'])) {
            return trim($author['name']);
        }
        foreach ($author as $item) {
            if (is_array($item) && !empty($item['name'])) {
                return trim($item['name']);
            }
        }
        return null;
    }

    private function extractImage(mixed $image): ?string
    {
        if (is_string($image)) {
            return $image;
        }
        if (!is_array($image)) {
            return null;
        }
        return $image['url'] ?? (is_string($image[0] ?? null) ? $image[0] : ($image[0]['url'] ?? null));
    }

    private function parseDate(?string $date): ?string
    {
        if (!$date) {
            return null;
        }
        try {
            return Carbon::parse($date)->timezone('Asia/Jakarta')->toDateTimeString();
        } catch (Exception) {
            return null;
        }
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
        $segments = explode('/', trim(parse_url($url, PHP_URL_PATH) ?? '', '/'));
        return isset($segments[0]) ? ucfirst(str_replace('-', ' ', $segments[0])) : null;
    }
}
