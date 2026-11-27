<x-admin-layout>
    <div class="space-y-6">
        <!-- Page Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Dashboard Ringkasan</h1>
                <p class="text-sm text-slate-500 mt-1">Pantau statistik scraping, antrean target, dan berita terbaru.</p>
            </div>
            <div class="flex items-center gap-3">
                <a href="{{ route('targets.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Tambah Target URL</span>
                </a>
            </div>
        </div>

        <!-- Metrics Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6 gap-4 sm:gap-6">
            <!-- Total News -->
            <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm relative overflow-hidden">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Berita</p>
                        <h3 class="text-3xl font-extrabold text-slate-900 mt-2">{{ number_format($totalNews, 0, ',', '.') }}</h3>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z" />
                        </svg>
                    </div>
                </div>
                <p class="text-xs text-slate-400 mt-3">Semua berita tersimpan di database</p>
            </div>

            <!-- Detik.com -->
            <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm relative overflow-hidden">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Detik.com</p>
                        <h3 class="text-3xl font-extrabold text-blue-600 mt-2">{{ number_format($detikNewsCount, 0, ',', '.') }}</h3>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold text-sm">
                        DETIK
                    </div>
                </div>
                <p class="text-xs text-slate-400 mt-3">Artikel dari jaringan detik.com</p>
            </div>

            <!-- Kumparan.com -->
            <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm relative overflow-hidden">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Kumparan.com</p>
                        <h3 class="text-3xl font-extrabold text-teal-600 mt-2">{{ number_format($kumparanNewsCount, 0, ',', '.') }}</h3>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center font-bold text-sm">
                        KUM
                    </div>
                </div>
                <p class="text-xs text-slate-400 mt-3">Artikel dari kumparan.com</p>
            </div>

            <!-- Hari Ini -->
            <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm relative overflow-hidden">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Media Indonesia</p>
                        <h3 class="text-3xl font-extrabold text-orange-600 mt-2">{{ number_format($mediaIndonesiaNewsCount, 0, ',', '.') }}</h3>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-orange-50 text-orange-600 flex items-center justify-center font-bold text-xs">MI</div>
                </div>
                <p class="text-xs text-slate-400 mt-3">Politik dan hukum</p>
            </div>

            <!-- Hari Ini -->
            <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm relative overflow-hidden">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Merdeka.com</p>
                        <h3 class="text-3xl font-extrabold text-red-600 mt-2">{{ number_format($merdekaNewsCount, 0, ',', '.') }}</h3>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-red-50 text-red-600 flex items-center justify-center font-bold text-xs">MDK</div>
                </div>
                <p class="text-xs text-slate-400 mt-3">Artikel dari merdeka.com</p>
            </div>

            <!-- Hari Ini -->
            <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm relative overflow-hidden">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Berita Hari Ini</p>
                        <h3 class="text-3xl font-extrabold text-emerald-600 mt-2">{{ number_format($todayNewsCount, 0, ',', '.') }}</h3>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                    </div>
                </div>
                <p class="text-xs text-slate-400 mt-3">Berhasil di-scrape hari ini</p>
            </div>
        </div>

        <!-- Scrape Queue Status & Last Scraped Info -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 pb-4 border-b border-slate-100">
                <div class="flex items-center gap-2">
                    <span class="relative flex h-3 w-3">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-3 w-3 bg-emerald-500"></span>
                    </span>
                    <h2 class="text-base font-semibold text-slate-800">Status Antrean Target Scrape</h2>
                </div>
                <div class="text-xs text-slate-500">
                    Scrape terakhir yang berhasil: <span class="font-semibold text-slate-700">{{ $lastScrapedAt }}</span>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mt-4">
                <div class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200/60">
                    <div class="text-xs font-medium text-amber-700">Pending</div>
                    <div class="text-2xl font-bold text-amber-900 mt-1">{{ number_format($targetStats['pending'], 0, ',', '.') }}</div>
                </div>
                <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-200/60">
                    <div class="text-xs font-medium text-blue-700">Processing</div>
                    <div class="text-2xl font-bold text-blue-900 mt-1">{{ number_format($targetStats['processing'], 0, ',', '.') }}</div>
                </div>
                <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200/60">
                    <div class="text-xs font-medium text-emerald-700">Done</div>
                    <div class="text-2xl font-bold text-emerald-900 mt-1">{{ number_format($targetStats['done'], 0, ',', '.') }}</div>
                </div>
                <div class="p-3.5 rounded-xl bg-rose-50/70 border border-rose-200/60">
                    <div class="text-xs font-medium text-rose-700">Failed</div>
                    <div class="text-2xl font-bold text-rose-900 mt-1">{{ number_format($targetStats['failed'], 0, ',', '.') }}</div>
                </div>
            </div>
        </div>

        <!-- Latest 10 News -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="p-5 flex items-center justify-between border-b border-slate-100">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">10 Berita Terbaru</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Klik judul untuk membuka artikel pada situs sumber asli</p>
                </div>
                <a href="{{ route('news.index') }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 transition-colors flex items-center gap-1">
                    <span>Lihat Semua Berita</span>
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                </a>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse ($latestNews as $item)
                    <div class="p-4 hover:bg-slate-50/80 transition-colors flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 mb-1">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider {{ match($item->source) { 'detik' => 'bg-blue-100 text-blue-700', 'kumparan' => 'bg-teal-100 text-teal-700', 'merdeka' => 'bg-red-100 text-red-700', default => 'bg-orange-100 text-orange-700' } }}">
                                    {{ $item->source }}
                                </span>
                                @if ($item->category)
                                    <span class="text-xs text-slate-400">•</span>
                                    <span class="text-xs text-slate-500 font-medium">{{ $item->category }}</span>
                                @endif
                                @if ($item->content_partial)
                                    <span class="text-xs text-slate-400">•</span>
                                    <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[10px] font-medium bg-amber-100 text-amber-800">konten parsial</span>
                                @endif
                            </div>
                            <a href="{{ $item->url }}" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-slate-900 hover:text-indigo-600 transition-colors line-clamp-1 group flex items-center gap-1.5">
                                <span>{{ $item->title }}</span>
                                <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-indigo-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                </svg>
                            </a>
                        </div>
                        <div class="flex items-center gap-4 text-xs text-slate-500 flex-shrink-0">
                            <span>{{ $item->scraped_at ? \Carbon\Carbon::parse($item->scraped_at)->timezone('Asia/Jakarta')->format('H:i') . ' WIB' : '-' }}</span>
                            <a href="{{ route('news.show', $item) }}" class="px-2.5 py-1 text-xs font-medium text-slate-700 hover:text-indigo-600 bg-slate-100 hover:bg-indigo-50 rounded-md transition-colors">
                                Detail
                            </a>
                        </div>
                    </div>
                @empty
                    <div class="p-12 text-center">
                        <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z" />
                            </svg>
                        </div>
                        <h4 class="text-sm font-semibold text-slate-800">Belum ada berita</h4>
                        <p class="text-xs text-slate-500 mt-1 max-w-sm mx-auto">Tambahkan URL target di menu Target URL untuk memulai pengumpulan berita otomatis.</p>
                        <a href="{{ route('targets.index') }}" class="inline-flex items-center gap-2 mt-4 px-3.5 py-1.5 text-xs font-semibold bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors">
                            Tambah Target
                        </a>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</x-admin-layout>
