<x-admin-layout>
    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Target URL Tambahan</h1>
                <p class="text-sm text-slate-500 mt-1">Detik, Kumparan, Merdeka, dan kanal Media Indonesia diproses otomatis bergantian. Form ini digunakan untuk URL tambahan.</p>
            </div>
        </div>

        <!-- Form Tambah Target URL (US-02, US-03, US-04) -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200/80 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Tambah Target URL Tambahan</h2>
            <form method="POST" action="{{ route('targets.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="url" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider">URL Target Tambahan</label>
                    <div class="mt-1 relative">
                        <input type="url" name="url" id="url" value="{{ old('url') }}" required placeholder="URL Detik, Kumparan, Merdeka, atau Media Indonesia"
                               class="block w-full rounded-xl border-slate-200 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm py-2.5 px-3.5">
                    </div>
                    <p class="text-xs text-slate-500 mt-1.5">Sistem otomatis mendeteksi apakah URL berupa <strong>artikel langsung</strong> atau <strong>halaman indeks/listing</strong>.</p>
                    <p class="text-xs text-indigo-600 mt-1">Sumber bawaan otomatis dijalankan berkala untuk menemukan artikel terbaru.</p>
                    @error('url')
                        <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pt-2 border-t border-slate-100">
                    <div class="flex items-center gap-6">
                        <label class="inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="is_recurring" value="1" {{ old('is_recurring') ? 'checked' : '' }} class="rounded border-slate-300 text-indigo-600 shadow-sm focus:ring-indigo-500 h-4 w-4">
                            <span class="ms-2 text-xs font-medium text-slate-700">Jalankan Berkala (Recurring)</span>
                        </label>
                        <div class="flex items-center gap-2 text-xs text-slate-600">
                            <span>Interval:</span>
                            <input type="number" name="recurring_interval_minutes" min="5" max="1440" value="{{ old('recurring_interval_minutes', 30) }}" class="w-20 rounded-lg border-slate-200 text-xs py-1 px-2">
                            <span>menit</span>
                        </div>
                    </div>
                    <button type="submit" class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl shadow-sm transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Tambahkan ke Antrean</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Filter & Table Antrean Target URL (US-08, US-09) -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="p-4 sm:p-5 border-b border-slate-100 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Daftar Target & Status Antrean</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Total {{ $targets->total() }} target terdaftar</p>
                </div>

                <!-- Filter Bar -->
                <form method="GET" action="{{ route('targets.index') }}" class="flex flex-wrap items-center gap-2">
                    <select name="source" onchange="this.form.submit()" class="rounded-lg border-slate-200 text-xs py-1.5 px-2.5">
                        <option value="">Semua Sumber</option>
                        <option value="detik" {{ request('source') === 'detik' ? 'selected' : '' }}>Detik</option>
                        <option value="kumparan" {{ request('source') === 'kumparan' ? 'selected' : '' }}>Kumparan</option>
                        <option value="merdeka" {{ request('source') === 'merdeka' ? 'selected' : '' }}>Merdeka</option>
                        <option value="mediaindonesia" {{ request('source') === 'mediaindonesia' ? 'selected' : '' }}>Media Indonesia</option>
                    </select>
                    <select name="type" onchange="this.form.submit()" class="rounded-lg border-slate-200 text-xs py-1.5 px-2.5">
                        <option value="">Semua Tipe</option>
                        <option value="article" {{ request('type') === 'article' ? 'selected' : '' }}>Article</option>
                        <option value="listing" {{ request('type') === 'listing' ? 'selected' : '' }}>Listing</option>
                    </select>
                    <select name="status" onchange="this.form.submit()" class="rounded-lg border-slate-200 text-xs py-1.5 px-2.5">
                        <option value="">Semua Status</option>
                        <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                        <option value="processing" {{ request('status') === 'processing' ? 'selected' : '' }}>Processing</option>
                        <option value="done" {{ request('status') === 'done' ? 'selected' : '' }}>Done</option>
                        <option value="failed" {{ request('status') === 'failed' ? 'selected' : '' }}>Failed</option>
                    </select>
                    @if(request()->anyFilled(['source', 'type', 'status']))
                        <a href="{{ route('targets.index') }}" class="text-xs text-rose-600 hover:underline px-1.5">Reset</a>
                    @endif
                </form>
            </div>

            <!-- Table -->
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left">
                    <thead class="bg-slate-50/70 text-slate-500 text-[11px] uppercase tracking-wider">
                        <tr>
                            <th class="py-3 px-4 font-semibold">URL Target</th>
                            <th class="py-3 px-3 font-semibold">Sumber</th>
                            <th class="py-3 px-3 font-semibold">Tipe</th>
                            <th class="py-3 px-3 font-semibold">Status</th>
                            <th class="py-3 px-3 font-semibold">Percobaan</th>
                            <th class="py-3 px-3 font-semibold">Scrape Terakhir</th>
                            <th class="py-3 px-4 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs text-slate-700">
                        @forelse ($targets as $target)
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="py-3.5 px-4 max-w-xs md:max-w-md">
                                    <a href="{{ $target->url }}" target="_blank" rel="noopener noreferrer" class="font-medium text-slate-900 hover:text-indigo-600 truncate block">
                                        {{ $target->url }}
                                    </a>
                                    @if ($target->error_message)
                                        <p class="text-[11px] text-rose-600 mt-1 line-clamp-1" title="{{ $target->error_message }}">
                                            Error: {{ $target->error_message }}
                                        </p>
                                    @endif
                                </td>
                                <td class="py-3.5 px-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ match($target->source) { 'detik' => 'bg-blue-100 text-blue-700', 'kumparan' => 'bg-teal-100 text-teal-700', 'merdeka' => 'bg-red-100 text-red-700', default => 'bg-orange-100 text-orange-700' } }}">
                                        {{ $target->source }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-3">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold {{ $target->type === 'listing' ? 'bg-purple-100 text-purple-700' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $target->type }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-3">
                                    @php
                                        $badgeStyles = [
                                            'pending' => 'bg-amber-100 text-amber-800',
                                            'processing' => 'bg-blue-100 text-blue-800',
                                            'done' => 'bg-emerald-100 text-emerald-800',
                                            'failed' => 'bg-rose-100 text-rose-800',
                                        ];
                                    @endphp
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $badgeStyles[$target->status] ?? 'bg-slate-100 text-slate-700' }}">
                                        {{ $target->status }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-3 text-slate-500">
                                    {{ $target->attempts }}/3
                                </td>
                                <td class="py-3.5 px-3 text-slate-500 whitespace-nowrap">
                                    {{ $target->last_scraped_at ? $target->last_scraped_at->timezone('Asia/Jakarta')->format('d M H:i') : '-' }}
                                </td>
                                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-2">
                                        @if ($target->status === 'failed')
                                            <form method="POST" action="{{ route('targets.retry', $target) }}">
                                                @csrf
                                                <button type="submit" class="px-2 py-1 text-xs font-semibold text-amber-700 bg-amber-50 hover:bg-amber-100 rounded-lg transition-colors" title="Ulangi antrean">
                                                    Retry
                                                </button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('targets.destroy', $target) }}" onsubmit="return confirm('Yakin ingin menghapus target URL ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="p-1 text-slate-400 hover:text-rose-600 transition-colors" title="Hapus target">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-8 text-center text-slate-400">
                                    Belum ada target URL yang didaftarkan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            @if ($targets->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $targets->links() }}
                </div>
            @endif
        </div>
    </div>
</x-admin-layout>
