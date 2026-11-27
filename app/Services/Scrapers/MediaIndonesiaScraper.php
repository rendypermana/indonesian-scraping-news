<?php

namespace App\Services\Scrapers;

use App\Services\UrlNormalizer;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Exception;
use Illuminate\Support\Facades\Http;

class MediaIndonesiaScraper
{
    private const SITEMAP_URL = 'https://mediaindonesia.com/sitemap-news.xml';
    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/133.0.0.0 Safari/537.36';
    private ?string $sitemapXml = null;

    public function __construct(private readonly UrlNormalizer $normalizer) {}

    public function scrapeListing(string $url): array
    {
        $path = trim(parse_url($url, PHP_URL_PATH) ?? '', '/');
        $prefix = $path !== '' ? "https://mediaindonesia.com/{$path}/" : 'https://mediaindonesia.com/';

        return array_values(array_map(
            fn (array $entry) => $entry['url'],
            array_filter($this->sitemapEntries(), fn (array $entry) => str_starts_with($entry['url'], $prefix))
        ));
    }

    public function scrapeArticle(string $url): array
    {
        $response = Http::withHeaders([
            'User-Agent' => self::USER_AGENT,
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
        ])->timeout(20)->get($url);

        if ($response->successful() && !str_contains($response->body(), 'challenges.cloudflare.com')) {
            return $this->parseArticleHtml($response->body(), $url);
        }

        // Media Indonesia currently protects article pages with Cloudflare.
        // Use its publicly advertised news sitemap as a safe metadata fallback.
        foreach ($this->sitemapEntries() as $entry) {
            if ($entry['url'] === $url) {
                return [
                    'title' => $entry['title'],
                    'description' => null,
                    'content' => null,
                    'content_partial' => true,
                    'author' => 'Media Indonesia',
                    'category' => $this->categoryFromUrl($url),
                    'image_url' => $entry['image_url'],
                    'published_at' => $entry['published_at'],
                ];
            }
        }

        throw new Exception("Artikel Media Indonesia tidak dapat diakses (HTTP {$response->status()}): {$url}");
    }

    public function parseArticleHtml(string $html, string $url): array
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $jsonLd = $this->findArticleJsonLd($xpath);

        $title = $jsonLd['headline'] ?? $this->meta($xpath, 'og:title') ?? $this->text($xpath, '//h1');
        $description = $jsonLd['description'] ?? $this->meta($xpath, 'og:description') ?? $this->meta($xpath, 'description');
        $body = $jsonLd['articleBody'] ?? null;

        $paragraphs = [];
        if (is_string($body) && trim($body) !== '') {
            $paragraphs[] = trim(preg_replace('/\s+/u', ' ', strip_tags($body)));
        }
        if ($paragraphs === []) {
            $nodes = $xpath->query("//article//p | //div[contains(@class, 'article-content')]//p | //div[contains(@class, 'detail-content')]//p | //div[contains(@class, 'news-content')]//p");
            foreach ($nodes as $node) {
                $text = trim(preg_replace('/\s+/u', ' ', $node->textContent));
                if ($text !== '' && !preg_match('/^(ADVERTISEMENT|Baca juga:)/i', $text)) {
                    $paragraphs[$text] = $text;
                }
            }
            $paragraphs = array_values($paragraphs);
        }

        $content = implode("\n\n", $paragraphs);
        return [
            'title' => trim((string) $title) ?: 'Tanpa Judul',
            'description' => $description ?: null,
            'content' => $content ?: null,
            'content_partial' => $content === '',
            'author' => $this->author($jsonLd['author'] ?? null) ?? $this->meta($xpath, 'author'),
            'category' => $this->categoryFromUrl($url),
            'image_url' => $this->image($jsonLd['image'] ?? null) ?? $this->meta($xpath, 'og:image'),
            'published_at' => $this->date($jsonLd['datePublished'] ?? $this->meta($xpath, 'article:published_time')),
        ];
    }

    /** @return list<array{url:string,title:string,image_url:?string,published_at:?string}> */
    private function sitemapEntries(): array
    {
        if ($this->sitemapXml === null) {
            $response = Http::withHeaders(['User-Agent' => self::USER_AGENT, 'Accept' => 'application/xml,text/xml'])->timeout(20)->get(self::SITEMAP_URL);
            if (!$response->successful()) {
                throw new Exception("Gagal mengambil sitemap Media Indonesia (HTTP {$response->status()}).");
            }
            $this->sitemapXml = $response->body();
        }

        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadXML($this->sitemapXml, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $entries = [];

        foreach ($xpath->query("//*[local-name()='url']") as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            $url = trim($xpath->evaluate("string(./*[local-name()='loc'])", $node));
            if ($url === '') {
                continue;
            }
            $entries[] = [
                'url' => $this->normalizer->normalize($url),
                'title' => trim($xpath->evaluate("string(.//*[local-name()='title'])", $node)) ?: 'Tanpa Judul',
                'image_url' => trim($xpath->evaluate("string(.//*[local-name()='image']/*[local-name()='loc'])", $node)) ?: null,
                'published_at' => $this->date(trim($xpath->evaluate("string(.//*[local-name()='publication_date'])", $node))),
            ];
        }

        libxml_clear_errors();
        return $entries;
    }

    private function findArticleJsonLd(DOMXPath $xpath): array
    {
        foreach ($xpath->query("//script[@type='application/ld+json']") as $node) {
            $decoded = json_decode(html_entity_decode($node->textContent, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
            if (is_array($decoded) && ($article = $this->findArticle($decoded))) {
                return $article;
            }
        }
        return [];
    }

    private function findArticle(array $node): ?array
    {
        if (in_array($node['@type'] ?? null, ['NewsArticle', 'Article'], true)) {
            return $node;
        }
        foreach ($node as $value) {
            if (is_array($value) && ($article = $this->findArticle($value))) {
                return $article;
            }
        }
        return null;
    }

    private function meta(DOMXPath $xpath, string $name): ?string
    {
        $node = $xpath->query("//meta[@property='{$name}' or @name='{$name}']/@content")->item(0);
        return $node ? trim($node->nodeValue) : null;
    }

    private function text(DOMXPath $xpath, string $query): ?string
    {
        $node = $xpath->query($query)->item(0);
        return $node ? trim($node->textContent) : null;
    }

    private function author(mixed $value): ?string
    {
        if (is_string($value)) return trim($value) ?: null;
        if (!is_array($value)) return null;
        return $value['name'] ?? $value[0]['name'] ?? null;
    }

    private function image(mixed $value): ?string
    {
        if (is_string($value)) return $value;
        if (!is_array($value)) return null;
        return $value['url'] ?? $value[0] ?? null;
    }

    private function date(?string $value): ?string
    {
        if (!$value) return null;
        try {
            return Carbon::parse($value)->timezone('Asia/Jakarta')->toDateTimeString();
        } catch (Exception) {
            return null;
        }
    }

    private function categoryFromUrl(string $url): ?string
    {
        $segment = explode('/', trim(parse_url($url, PHP_URL_PATH) ?? '', '/'))[0] ?? null;
        return $segment ? ucwords(str_replace('-', ' ', $segment)) : null;
    }
}
