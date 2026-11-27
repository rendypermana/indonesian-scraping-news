<?php

namespace App\Http\Controllers;

use App\Models\News;
use App\Models\ScrapeTarget;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $today = Carbon::today('Asia/Jakarta');

        $totalNews = News::count();
        $detikNewsCount = News::where('source', 'detik')->count();
        $kumparanNewsCount = News::where('source', 'kumparan')->count();
        $merdekaNewsCount = News::where('source', 'merdeka')->count();
        $mediaIndonesiaNewsCount = News::where('source', 'mediaindonesia')->count();
        $todayNewsCount = News::whereDate('scraped_at', $today)->count();

        $targetStats = [
            'pending' => ScrapeTarget::where('status', 'pending')->count(),
            'processing' => ScrapeTarget::where('status', 'processing')->count(),
            'done' => ScrapeTarget::where('status', 'done')->count(),
            'failed' => ScrapeTarget::where('status', 'failed')->count(),
        ];

        $lastScraped = News::max('scraped_at');
        $lastScrapedAt = $lastScraped ? Carbon::parse($lastScraped)->timezone('Asia/Jakarta')->translatedFormat('d M Y H:i') . ' WIB' : 'Belum ada data';

        $latestNews = News::orderByDesc('scraped_at')
            ->limit(10)
            ->get();

        return view('dashboard', compact(
            'totalNews',
            'detikNewsCount',
            'kumparanNewsCount',
            'merdekaNewsCount',
            'mediaIndonesiaNewsCount',
            'todayNewsCount',
            'targetStats',
            'lastScrapedAt',
            'latestNews'
        ));
    }
}
