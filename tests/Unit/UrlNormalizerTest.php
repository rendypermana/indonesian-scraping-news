<?php

namespace Tests\Unit;

use App\Services\UrlNormalizer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class UrlNormalizerTest extends TestCase
{
    private UrlNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->normalizer = new UrlNormalizer();
    }

    public function test_normalizes_url_and_removes_tracking_params(): void
    {
        $raw = 'https://news.detik.com/berita/d-8773124/polisi-ungkap-cara?utm_source=facebook&utm_medium=cpc&ref=twitter&fbclid=123';
        $normalized = $this->normalizer->normalize($raw);

        $this->assertEquals('https://news.detik.com/berita/d-8773124/polisi-ungkap-cara', $normalized);
    }

    public function test_detects_detik_sources_and_subdomains(): void
    {
        $this->assertEquals('detik', $this->normalizer->detectSource('https://news.detik.com/berita/d-1234/test'));
        $this->assertEquals('detik', $this->normalizer->detectSource('https://finance.detik.com/bursa/d-5678/market'));
        $this->assertEquals('detik', $this->normalizer->detectSource('https://detik.com/indeks'));
    }

    public function test_detects_kumparan_sources(): void
    {
        $this->assertEquals('kumparan', $this->normalizer->detectSource('https://kumparan.com/kumparannews/berita-terbaru-123'));
    }

    public function test_detects_merdeka_source_and_type(): void
    {
        $article = 'https://www.merdeka.com/uang/read/8344089/judul-artikel';

        $this->assertEquals('merdeka', $this->normalizer->detectSource($article));
        $this->assertEquals('article', $this->normalizer->detectType($article, 'merdeka'));
        $this->assertEquals('listing', $this->normalizer->detectType('https://www.merdeka.com/', 'merdeka'));
        $this->assertEquals('listing', $this->normalizer->detectType('https://www.merdeka.com/politik', 'merdeka'));
    }

    public function test_detects_media_indonesia_source_and_type(): void
    {
        $article = 'https://mediaindonesia.com/politik-dan-hukum/961348/judul-artikel';

        $this->assertEquals('mediaindonesia', $this->normalizer->detectSource($article));
        $this->assertEquals('article', $this->normalizer->detectType($article, 'mediaindonesia'));
        $this->assertEquals('listing', $this->normalizer->detectType('https://mediaindonesia.com/politik-dan-hukum', 'mediaindonesia'));
    }

    public function test_rejects_unsupported_domains(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->normalizer->detectSource('https://kompas.com/berita-baru');
    }

    public function test_detects_detik_article_vs_listing(): void
    {
        $article = 'https://news.detik.com/berita/d-8773124/polisi-ungkap-cara';
        $listing = 'https://news.detik.com/indeks';
        $tagListing = 'https://news.detik.com/tag/tambang-emas';

        $this->assertEquals('article', $this->normalizer->detectType($article, 'detik'));
        $this->assertEquals('listing', $this->normalizer->detectType($listing, 'detik'));
        $this->assertEquals('listing', $this->normalizer->detectType($tagListing, 'detik'));
    }

    public function test_detects_kumparan_article_vs_listing(): void
    {
        $article = 'https://kumparan.com/kumparannews/polda-metro-bongkar-kasus-1abcde';
        $listing = 'https://kumparan.com/topic/pemilu-2024';
        $trending = 'https://kumparan.com/trending';

        $this->assertEquals('article', $this->normalizer->detectType($article, 'kumparan'));
        $this->assertEquals('listing', $this->normalizer->detectType('https://kumparan.com/channel/bola-sports', 'kumparan'));
        $this->assertEquals('listing', $this->normalizer->detectType('https://kumparan.com/topic/green-initiative', 'kumparan'));
        $this->assertEquals('listing', $this->normalizer->detectType($listing, 'kumparan'));
        $this->assertEquals('listing', $this->normalizer->detectType($trending, 'kumparan'));
    }

    public function test_hash_is_deterministic_and_sha256(): void
    {
        $url = 'https://news.detik.com/berita/d-1234/test';
        $hash1 = $this->normalizer->hash($url);
        $hash2 = $this->normalizer->hash($url);

        $this->assertEquals($hash1, $hash2);
        $this->assertEquals(64, strlen($hash1));
    }
}
