<x-admin-layout>
    <div class="space-y-6 max-w-4xl mx-auto">
        <!-- Top Action & Breadcrumb -->
        <div class="flex items-center justify-between">
            <a href="{{ route('news.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-indigo-600 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                <span>Kembali ke Daftar Berita</span>
            </a>

            <a href="{{ $news->url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-medium rounded-lg shadow-sm transition-colors">
                <span>Buka Berita Asli</span>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                </svg>
            </a>
        </div>

        <!-- Article Card -->
        <article class="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200/80 shadow-sm space-y-6">
            <!-- Metadata Header -->
            <div class="space-y-3 pb-6 border-b border-slate-100">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-bold uppercase tracking-wider {{ $news->source === 'detik' ? 'bg-blue-100 text-blue-700' : 'bg-teal-100 text-teal-700' }}">
                        {{ $news->source }}
                    </span>
                    @if ($news->category)
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-slate-100 text-slate-700">
                            {{ $news->category }}
                        </span>
                    @endif
                    @if ($news->content_partial)
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-amber-100 text-amber-800">
                            Konten Parsial
                        </span>
                    @endif
                </div>

                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 leading-tight">
                    {{ $news->title }}
                </h1>

                <div class="flex flex-wrap items-center gap-y-2 gap-x-4 text-xs text-slate-500 pt-1">
                    @if ($news->author)
                        <div class="flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            <span class="font-medium text-slate-700">{{ $news->author }}</span>
                        </div>
                    @endif
                    <div class="flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        <span>Terbit: {{ $news->published_at ? $news->published_at->timezone('Asia/Jakarta')->format('d F Y, H:i') . ' WIB' : '-' }}</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>Scraped: {{ $news->scraped_at ? $news->scraped_at->timezone('Asia/Jakarta')->format('d F Y, H:i') . ' WIB' : '-' }}</span>
                    </div>
                </div>
            </div>

            <!-- Article Image -->
            @if ($news->image_url)
                <div class="rounded-xl overflow-hidden bg-slate-100 border border-slate-100">
                    <img src="{{ $news->image_url }}" alt="{{ $news->title }}" class="w-full max-h-96 object-cover" loading="lazy" onerror="this.parentElement.style.display='none'">
                </div>
            @endif

            <!-- Lead Description -->
            @if ($news->description)
                <div class="p-4 rounded-xl bg-slate-50 border-l-4 border-indigo-500 text-slate-700 text-sm font-medium leading-relaxed">
                    {{ $news->description }}
                </div>
            @endif

            <!-- Content Body -->
            <div class="prose prose-slate max-w-none text-slate-800 text-sm leading-relaxed whitespace-pre-line">
                {{ $news->content ?: 'Konten artikel tidak tersedia atau belum berhasil diekstrak.' }}
            </div>
        </article>
    </div>
</x-admin-layout>