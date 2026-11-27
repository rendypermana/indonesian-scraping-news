<?php

namespace Tests\Feature;

use App\Models\News;
use App\Models\ScrapeTarget;
use App\Models\User;
use App\Services\Scrapers\DetikScraper;
use App\Services\Scrapers\KumparanScraper;
use App\Services\Scrapers\MerdekaScraper;
use App\Services\Scrapers\MediaIndonesiaScraper;
use App\Services\ScraperOrchestrator;
use App\Services\UrlNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ScraperTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_add_detik_article_target(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('targets.store'), [
            'url' => 'https://news.detik.com/berita/d-8773124/polisi-ungkap-cara?utm_source=fb',
        ]);

        $response->assertRedirect(route('targets.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('scrape_targets', [
            'url' => 'https://news.detik.com/berita/d-8773124/polisi-ungkap-cara',
            'source' => 'detik',
            'type' => 'article',
            'status' => 'pending',
        ]);
    }

    public function test_admin_can_add_detik_listing_target(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('targets.store'), [
            'url' => 'https://news.detik.com/indeks',
            'is_recurring' => '1',
            'recurring_interval_minutes' => '45',
        ]);

        $response->assertRedirect(route('targets.index'));

        $this->assertDatabaseHas('scrape_targets', [
            'url' => 'https://news.detik.com/indeks',
            'source' => 'detik',
            'type' => 'listing',
            'is_recurring' => true,
            'recurring_interval_minutes' => 45,
        ]);
    }

    public function test_homepage_is_automatically_recurring_and_can_be_reactivated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('targets.store'), [
            'url' => 'https://news.detik.com/',
            'recurring_interval_minutes' => 15,
        ])->assertSessionHas('success');

        $target = ScrapeTarget::where('url', 'https://news.detik.com/')->firstOrFail();
        $this->assertSame('listing', $target->type);
        $this->assertTrue($target->is_recurring);
        $this->assertSame(15, $target->recurring_interval_minutes);

        $target->update(['status' => 'done']);

        $this->actingAs($user)->post(route('targets.store'), [
            'url' => 'https://news.detik.com/',
            'recurring_interval_minutes' => 10,
        ])->assertSessionHas('success', 'Homepage diaktifkan kembali sebagai listing berkala.');

        $target->refresh();
        $this->assertSame('pending', $target->status);
        $this->assertTrue($target->is_recurring);
        $this->assertSame(10, $target->recurring_interval_minutes);
    }

    public function test_rejects_unsupported_domain_target(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('targets.store'), [
            'url' => 'https://cnnindonesia.com/nasional',
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseCount('scrape_targets', 0);
    }

    public function test_admin_can_retry_failed_target(): void
    {
        $user = User::factory()->create();
        $target = ScrapeTarget::create([
            'url' => 'https://news.detik.com/berita/d-123/sample',
            'url_hash' => hash('sha256', 'https://news.detik.com/berita/d-123/sample'),
            'source' => 'detik',
            'type' => 'article',
            'status' => 'failed',
            'attempts' => 3,
            'error_message' => 'Connection timed out',
        ]);

        $response = $this->actingAs($user)->post(route('targets.retry', $target));
        $response->assertSessionHas('success');

        $target->refresh();
        $this->assertEquals('pending', $target->status);
        $this->assertEquals(0, $target->attempts);
        $this->assertNull($target->error_message);
    }

    public function test_admin_can_delete_target(): void
    {
        $user = User::factory()->create();
        $target = ScrapeTarget::create([
            'url' => 'https://news.detik.com/berita/d-123/sample',
            'url_hash' => hash('sha256', 'https://news.detik.com/berita/d-123/sample'),
            'source' => 'detik',
            'type' => 'article',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($user)->delete(route('targets.destroy', $target));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('scrape_targets', ['id' => $target->id]);
    }

    public function test_admin_can_delete_news(): void
    {
        $user = User::factory()->create();
        $news = News::create([
            'source' => 'kumparan',
            'url' => 'https://kumparan.com/kumparannews/sample-123abc',
            'url_hash' => hash('sha256', 'https://kumparan.com/kumparannews/sample-123abc'),
            'title' => 'Berita yang akan dihapus',
            'content' => 'Isi berita.',
            'scraped_at' => now(),
        ]);

        $response = $this->actingAs($user)
            ->from(route('news.index'))
            ->delete(route('news.destroy', $news));

        $response->assertRedirect(route('news.index'));
        $response->assertSessionHas('success', 'Data berita berhasil dihapus.');
        $this->assertDatabaseMissing('news', ['id' => $news->id]);
    }

    public function test_detik_html_parsing(): void
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html>
<head>
    <meta property="og:title" content="Polisi Ungkap Kasus Tambang Emas">
    <meta property="og:description" content="Polisi berhasil mengamankan pelaku tambang emas ilegal.">
    <meta property="og:image" content="https://akcdn.detik.net.id/visual/sample.jpg">
    <meta name="publishdate" content="2025-02-27 15:30:00">
    <meta name="author" content="Rendy Pratama">
</head>
<body>
    <div class="detail__body-text">
        <p>Paragraf pertama berita mengenai investigasi tambang emas.</p>
        <p>Paragraf kedua berita menjelaskan langkah hukum selanjutnya.</p>
    </div>
</body>
</html>
HTML;

        $scraper = new DetikScraper(new UrlNormalizer());
        $parsed = $scraper->parseArticleHtml($html, 'https://news.detik.com/berita/d-12345/uji');

        $this->assertEquals('Polisi Ungkap Kasus Tambang Emas', $parsed['title']);
        $this->assertEquals('Polisi berhasil mengamankan pelaku tambang emas ilegal.', $parsed['description']);
        $this->assertEquals('Rendy Pratama', $parsed['author']);
        $this->assertStringContainsString('Paragraf pertama', $parsed['content']);
        $this->assertStringContainsString('Paragraf kedua', $parsed['content']);
        $this->assertEquals('https://akcdn.detik.net.id/visual/sample.jpg', $parsed['image_url']);
    }

    public function test_kumparan_next_data_parsing(): void
    {
        $nextDataJson = json_encode([
            'props' => [
                'pageProps' => [
                    'story' => [
                        'title' => 'KPK Geledah Kantor Terkait Dugaan Korupsi',
                        'description' => 'Penyidik menyita sejumlah dokumen penting.',
                        'author' => ['name' => 'Tim Kumparan'],
                        'topic' => ['name' => 'Hukum'],
                        'cover' => ['url' => 'https://blue.kumparan.com/image/kpk.jpg'],
                        'publishedAt' => '2025-02-27T08:00:00.000Z',
                        'content' => [
                            ['type' => 'paragraph', 'text' => 'Penyidik KPK mendatangi kantor sejak pagi.'],
                            ['type' => 'paragraph', 'text' => 'Pemeriksaan berlangsung selama 5 jam.'],
                        ],
                    ],
                ],
            ],
        ]);

        $html = "<!DOCTYPE html><html><head><script id=\"__NEXT_DATA__\" type=\"application/json\">{$nextDataJson}</script></head><body></body></html>";

        $scraper = new KumparanScraper(new UrlNormalizer());
        $parsed = $scraper->parseArticleHtml($html, 'https://kumparan.com/kumparannews/kpk-geledah-kantor-123abc');

        $this->assertEquals('KPK Geledah Kantor Terkait Dugaan Korupsi', $parsed['title']);
        $this->assertEquals('Penyidik menyita sejumlah dokumen penting.', $parsed['description']);
        $this->assertEquals('Tim Kumparan', $parsed['author']);
        $this->assertEquals('Hukum', $parsed['category']);
        $this->assertStringContainsString('Penyidik KPK mendatangi', $parsed['content']);
    }

    public function test_kumparan_parses_nested_and_html_content_blocks(): void
    {
        $nextDataJson = json_encode([
            'props' => ['pageProps' => ['story' => [
                'title' => 'Artikel Kumparan Lengkap',
                'content' => [
                    ['type' => 'unstyled', 'data' => ['text' => '<p>Paragraf pertama.</p>']],
                    ['type' => 'paragraph', 'html' => '<p>Paragraf kedua.</p><p>Paragraf ketiga.</p>'],
                ],
            ]]],
        ]);

        $html = "<script id=\"__NEXT_DATA__\" type=\"application/json\">{$nextDataJson}</script>";
        $parsed = (new KumparanScraper(new UrlNormalizer()))
            ->parseArticleHtml($html, 'https://kumparan.com/kumparannews/artikel-lengkap-123abc');

        $this->assertStringContainsString('Paragraf pertama.', $parsed['content']);
        $this->assertStringContainsString('Paragraf kedua.', $parsed['content']);
        $this->assertStringContainsString('Paragraf ketiga.', $parsed['content']);
        $this->assertFalse($parsed['content_partial']);
    }

    public function test_kumparan_dom_falls_back_to_article_paragraphs(): void
    {
        $html = '<html><head><meta property="og:title" content="Artikel DOM"></head>'
            . '<body><article><p>Isi pertama.</p><p>Isi kedua.</p></article></body></html>';

        $parsed = (new KumparanScraper(new UrlNormalizer()))
            ->parseArticleHtml($html, 'https://kumparan.com/kumparannews/artikel-dom-123abc');

        $this->assertSame("Isi pertama.\n\nIsi kedua.", $parsed['content']);
    }

    public function test_kumparan_prefers_complete_json_ld_article_body(): void
    {
        $nextData = json_encode(['props' => ['pageProps' => ['story' => [
            'title' => 'Artikel JSON-LD',
            'description' => 'Ringkasan pendek.',
        ]]]]);
        $jsonLd = json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'NewsArticle',
            'headline' => 'Artikel JSON-LD',
            'description' => 'Ringkasan pendek.',
            'articleBody' => "Paragraf lengkap pertama.\nParagraf lengkap kedua.",
            'author' => ['@type' => 'Person', 'name' => 'Penulis Kumparan'],
        ]);
        $html = '<script id="__NEXT_DATA__" type="application/json">'.$nextData.'</script>'
            . '<script type="application/ld+json">'.$jsonLd.'</script>';

        $parsed = (new KumparanScraper(new UrlNormalizer()))
            ->parseArticleHtml($html, 'https://kumparan.com/kumparannews/artikel-json-123abc');

        $this->assertStringContainsString('Paragraf lengkap kedua.', $parsed['content']);
        $this->assertSame('Penulis Kumparan', $parsed['author']);
        $this->assertFalse($parsed['content_partial']);
    }

    public function test_kumparan_homepage_uses_news_sitemap_for_latest_articles(): void
    {
        Http::fake([
            'https://kumparan.com/' => Http::response('<a href="/topic/news">News</a>'),
            'https://kumparan.com/sitemap_channel_news.xml' => Http::response(<<<'XML'
                <urlset><url><loc><![CDATA[https://kumparan.com/kumparannews/berita-terbaru-28eiI5NtcyE]]></loc></url></urlset>
                XML),
        ]);

        $urls = (new KumparanScraper(new UrlNormalizer()))->scrapeListing('https://kumparan.com/');

        $this->assertSame(['https://kumparan.com/kumparannews/berita-terbaru-28eiI5NtcyE'], $urls);
    }

    public function test_merdeka_listing_and_full_article_parsing(): void
    {
        $scraper = new MerdekaScraper(new UrlNormalizer());
        $articleUrl = 'https://www.merdeka.com/uang/read/8344089/judul-artikel';
        $listingHtml = '<a href="/politik">Politik</a><a href="'.$articleUrl.'?utm_source=test">Artikel</a>';

        $this->assertSame([$articleUrl], $scraper->extractListingUrls($listingHtml));

        $jsonLd = json_encode([[
            '@context' => 'https://schema.org',
            '@type' => 'NewsArticle',
            'headline' => 'Judul Artikel Merdeka',
            'description' => 'Deskripsi artikel.',
            'image' => ['https://example.com/image.jpg'],
            'datePublished' => '2026-11-28T08:00:00+07:00',
            'author' => [['@type' => 'Person', 'name' => 'Reporter Merdeka']],
        ]]);
        $html = '<script type="application/ld+json">'.$jsonLd.'</script>'
            . '<div class="articles-content__body prose"><p>Paragraf pertama.</p><p>Paragraf kedua.</p></div>';
        $parsed = $scraper->parseArticleHtml($html, $articleUrl);

        $this->assertSame('Judul Artikel Merdeka', $parsed['title']);
        $this->assertSame('Reporter Merdeka', $parsed['author']);
        $this->assertSame('Uang', $parsed['category']);
        $this->assertSame("Paragraf pertama.\n\nParagraf kedua.", $parsed['content']);
        $this->assertFalse($parsed['content_partial']);
    }

    public function test_merdeka_source_run_creates_default_homepage(): void
    {
        Http::fake(['https://www.merdeka.com/' => Http::response('<html></html>')]);

        $this->artisan('scrape:run', ['--source' => 'merdeka', '--limit' => 1])
            ->expectsOutputToContain('Memulai scraping sumber merdeka')
            ->assertSuccessful();

        $this->assertDatabaseHas('scrape_targets', [
            'url' => 'https://www.merdeka.com/',
            'source' => 'merdeka',
            'type' => 'listing',
            'status' => 'done',
            'is_recurring' => true,
        ]);
    }

    public function test_media_indonesia_uses_channel_sitemap_and_metadata_fallback(): void
    {
        $articleUrl = 'https://mediaindonesia.com/politik-dan-hukum/961348/judul-artikel';
        $sitemap = <<<XML
            <urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
              <url><loc>{$articleUrl}</loc><news:news><news:publication_date>2026-11-28T08:00:00+07:00</news:publication_date><news:title>Judul Media Indonesia</news:title></news:news><image:image><image:loc>https://example.com/image.jpg</image:loc></image:image></url>
              <url><loc>https://mediaindonesia.com/ekonomi/123/artikel-lain</loc><news:news><news:title>Artikel Lain</news:title></news:news></url>
            </urlset>
            XML;
        Http::fake([
            'https://mediaindonesia.com/sitemap-news.xml' => Http::response($sitemap),
            $articleUrl => Http::response('Just a moment... challenges.cloudflare.com', 403),
        ]);

        $scraper = new MediaIndonesiaScraper(new UrlNormalizer());
        $this->assertSame([$articleUrl], $scraper->scrapeListing('https://mediaindonesia.com/politik-dan-hukum'));

        $parsed = $scraper->scrapeArticle($articleUrl);
        $this->assertSame('Judul Media Indonesia', $parsed['title']);
        $this->assertSame('Politik Dan Hukum', $parsed['category']);
        $this->assertSame('https://example.com/image.jpg', $parsed['image_url']);
        $this->assertNull($parsed['content']);
        $this->assertTrue($parsed['content_partial']);
    }

    public function test_media_indonesia_source_run_creates_default_channel(): void
    {
        Http::fake([
            'https://mediaindonesia.com/sitemap-news.xml' => Http::response('<urlset></urlset>'),
        ]);

        $this->artisan('scrape:run', ['--source' => 'mediaindonesia', '--limit' => 1])
            ->expectsOutputToContain('Memulai scraping sumber mediaindonesia')
            ->assertSuccessful();

        $this->assertDatabaseHas('scrape_targets', [
            'url' => 'https://mediaindonesia.com/politik-dan-hukum',
            'source' => 'mediaindonesia',
            'type' => 'listing',
            'status' => 'done',
            'is_recurring' => true,
        ]);
    }

    public function test_listing_requeues_done_article_when_news_was_deleted(): void
    {
        Http::fake([
            'https://kumparan.com/' => Http::response('<html></html>'),
            'https://kumparan.com/sitemap_channel_news.xml' => Http::response(<<<'XML'
                <urlset><url><loc>https://kumparan.com/kumparannews/berita-terbaru-28eiI5NtcyE</loc></url></urlset>
                XML),
        ]);

        $listing = ScrapeTarget::create([
            'url' => 'https://kumparan.com/',
            'url_hash' => hash('sha256', 'https://kumparan.com/'),
            'source' => 'kumparan',
            'type' => 'listing',
            'status' => 'pending',
        ]);
        $article = ScrapeTarget::create([
            'parent_id' => $listing->id,
            'url' => 'https://kumparan.com/kumparannews/berita-terbaru-28eiI5NtcyE',
            'url_hash' => hash('sha256', 'https://kumparan.com/kumparannews/berita-terbaru-28eiI5NtcyE'),
            'source' => 'kumparan',
            'type' => 'article',
            'status' => 'done',
        ]);

        app(ScraperOrchestrator::class)->processSingleTarget($listing);

        $this->assertSame('pending', $article->fresh()->status);
        $this->assertSame('done', $listing->fresh()->status);
    }

    public function test_scrape_run_artisan_command_executes(): void
    {
        $this->artisan('scrape:run', ['--limit' => 5])
            ->expectsOutputToContain('Memulai scraping sumber semua')
            ->assertSuccessful();
    }

    public function test_source_run_automatically_creates_recurring_homepage(): void
    {
        Http::fake([
            'https://news.detik.com/' => Http::response('<html></html>'),
        ]);

        $this->artisan('scrape:run', ['--source' => 'detik', '--limit' => 1])
            ->expectsOutputToContain('Memulai scraping sumber detik')
            ->assertSuccessful();

        $this->assertDatabaseHas('scrape_targets', [
            'url' => 'https://news.detik.com/',
            'source' => 'detik',
            'type' => 'listing',
            'status' => 'done',
            'is_recurring' => true,
            'recurring_interval_minutes' => 5,
        ]);
    }

    public function test_scrape_command_displays_completed_article_title(): void
    {
        $url = 'https://news.detik.com/berita/d-123/judul-contoh';
        ScrapeTarget::create([
            'url' => $url,
            'url_hash' => hash('sha256', $url),
            'source' => 'detik',
            'type' => 'article',
            'status' => 'pending',
        ]);
        Http::fake([
            '*' => Http::response(<<<'HTML'
                <html><head><meta property="og:title" content="Judul Artikel Selesai"></head>
                <body><div class="detail__body-text"><p>Isi artikel lengkap.</p></div></body></html>
                HTML),
        ]);

        $this->artisan('scrape:run', ['--limit' => 1])
            ->expectsOutputToContain('DONE artikel [detik]: Judul Artikel Selesai')
            ->assertSuccessful();
    }
}
