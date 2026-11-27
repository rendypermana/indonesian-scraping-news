<x-admin-layout>
    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Daftar Berita Terkumpul</h1>
                <p class="text-sm text-slate-500 mt-1">Semua artikel hasil scraping tersimpan di database.</p>
            </div>
            <div class="text-xs text-slate-500">
                Menampilkan {{ $news->total() }} berita
            </div>
        </div>

        <!-- Filter & Search (PRD Section 5.3) -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm">
            <form method="GET" action="{{ route('news.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <!-- Search Input -->
                <div class="lg:col-span-2">
                    <label class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-1">Pencarian Judul</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Ketik kata kunci judul..."
                           class="w-full rounded-xl border-slate-200 text-xs py-2 px-3 focus:border-indigo-500 focus:ring-indigo-500">
                </div>

                <!-- Source Filter -->
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-1">Sumber</label>
                    <select name="source" class="w-full rounded-xl border-slate-200 text-xs py-2 px-3 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Semua Sumber</option>
                        <option value="detik" {{ request('source') === 'detik' ? 'selected' : '' }}>Detik.com</option>
                        <option value="kumparan" {{ request('source') === 'kumparan' ? 'selected' : '' }}>Kumparan.com</option>
                        <option value="merdeka" {{ request('source') === 'merdeka' ? 'selected' : '' }}>Merdeka.com</option>
                        <option value="mediaindonesia" {{ request('source') === 'mediaindonesia' ? 'selected' : '' }}>Media Indonesia</option>
                    </select>
                </div>

                <!-- Category Filter -->
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-1">Kategori</label>
                    <select name="category" class="w-full rounded-xl border-slate-200 text-xs py-2 px-3 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Semua Kategori</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat }}" {{ request('category') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Filter Button -->
                <div class="flex items-end gap-2">
                    <button type="submit" class="flex-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold py-2 px-3 transition-colors">
                        Terapkan
                    </button>
                    @if(request()->anyFilled(['q', 'source', 'category', 'date_from', 'date_to']))
                        <a href="{{ route('news.index') }}" class="px-3 py-2 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors">
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <!-- Table Berita -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left">
                    <thead class="bg-slate-50/70 text-slate-500 text-[11px] uppercase tracking-wider">
                        <tr>
                            <th class="py-3.5 px-4 font-semibold">Judul Berita (Klik untuk Buka Link Asli)</th>
                            <th class="py-3.5 px-3 font-semibold">Sumber</th>
                            <th class="py-3.5 px-3 font-semibold">Kategori</th>
                            <th class="py-3.5 px-3 font-semibold">Penulis</th>
                            <th class="py-3.5 px-3 font-semibold">Tgl Terbit</th>
                            <th class="py-3.5 px-3 font-semibold">Waktu Scrape</th>
                            <th class="py-3.5 px-4 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs text-slate-700">
                        @forelse ($news as $item)
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="py-3.5 px-4 max-w-sm md:max-w-md">
                                    <a href="{{ $item->url }}" target="_blank" rel="noopener noreferrer" class="font-medium text-slate-900 hover:text-indigo-600 line-clamp-2 transition-colors flex items-center gap-1.5 group">
                                        <span>{{ $item->title }}</span>
                                        <svg class="w-3.5 h-3.5 text-slate-400 group-hover:text-indigo-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                        </svg>
                                    </a>
                                    @if ($item->content_partial)
                                        <span class="inline-block mt-1 px-1.5 py-0.2 rounded text-[10px] font-medium bg-amber-100 text-amber-800">konten parsial</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ match($item->source) { 'detik' => 'bg-blue-100 text-blue-700', 'kumparan' => 'bg-teal-100 text-teal-700', 'merdeka' => 'bg-red-100 text-red-700', default => 'bg-orange-100 text-orange-700' } }}">
                                        {{ $item->source }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-3 text-slate-600">
                                    {{ $item->category ?: '-' }}
                                </td>
                                <td class="py-3.5 px-3 text-slate-600 max-w-[120px] truncate">
                                    {{ $item->author ?: '-' }}
                                </td>
                                <td class="py-3.5 px-3 text-slate-500 whitespace-nowrap">
                                    {{ $item->published_at ? $item->published_at->timezone('Asia/Jakarta')->format('d M Y H:i') : '-' }}
                                </td>
                                <td class="py-3.5 px-3 text-slate-500 whitespace-nowrap">
                                    {{ $item->scraped_at ? $item->scraped_at->timezone('Asia/Jakarta')->format('d M H:i') : '-' }}
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('news.show', $item) }}" class="px-2.5 py-1 text-xs font-medium text-slate-700 hover:text-indigo-600 bg-slate-100 hover:bg-indigo-50 rounded-lg transition-colors">
                                        Lihat
                                    </a>
                                    <form method="POST" action="{{ route('news.destroy', $item) }}" onsubmit="return confirm('Yakin ingin menghapus berita ini? Data yang sudah dihapus tidak dapat dikembalikan.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2.5 py-1 text-xs font-medium text-red-700 bg-red-50 hover:bg-red-100 rounded-lg transition-colors">
                                            Hapus
                                        </button>
                                    </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-12 text-center text-slate-400">
                                    Tidak ada berita yang sesuai dengan filter atau belum ada data yang di-scrape.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            @if ($news->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $news->links() }}
                </div>
            @endif
        </div>
    </div>
</x-admin-layout>
