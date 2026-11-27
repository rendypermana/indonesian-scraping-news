<?php

namespace App\Http\Controllers;

use App\Models\ScrapeTarget;
use App\Services\UrlNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class TargetController extends Controller
{
    public function __construct(
        private readonly UrlNormalizer $normalizer
    ) {}

    public function index(Request $request): View
    {
        $query = ScrapeTarget::query()->with('creator');

        if ($request->filled('source')) {
            $query->where('source', $request->input('source'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $targets = $query->latest()->paginate(15)->withQueryString();

        return view('targets.index', compact('targets'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'url' => ['required', 'url', 'max:2048'],
            'is_recurring' => ['nullable', 'boolean'],
            'recurring_interval_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
        ]);

        try {
            $normalizedUrl = $this->normalizer->normalize($request->input('url'));
            $source = $this->normalizer->detectSource($normalizedUrl);
            $type = $this->normalizer->detectType($normalizedUrl, $source);
            $urlHash = $this->normalizer->hash($normalizedUrl);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $isHomepage = $type === 'listing'
            && in_array(parse_url($normalizedUrl, PHP_URL_PATH) ?: '/', ['', '/'], true);
        $isRecurring = $isHomepage || $request->boolean('is_recurring');
        $interval = $request->integer('recurring_interval_minutes', 30);

        $existingTarget = ScrapeTarget::where('url_hash', $urlHash)->first();
        if ($existingTarget && $isHomepage) {
            $existingTarget->update([
                'type' => 'listing',
                'status' => 'pending',
                'is_recurring' => true,
                'recurring_interval_minutes' => $interval,
                'attempts' => 0,
                'next_attempt_at' => null,
                'error_message' => null,
            ]);

            return redirect()->route('targets.index')
                ->with('success', 'Homepage diaktifkan kembali sebagai listing berkala.');
        }

        if ($existingTarget) {
            return back()->withInput()->with('error', 'URL ini sudah pernah ditambahkan sebelumnya.');
        }

        ScrapeTarget::create([
            'url' => $normalizedUrl,
            'url_hash' => $urlHash,
            'source' => $source,
            'type' => $type,
            'status' => 'pending',
            'is_recurring' => $isRecurring,
            'recurring_interval_minutes' => $interval,
            'created_by' => auth()->id(),
        ]);

        $message = $isHomepage
            ? 'Homepage berhasil ditambahkan sebagai listing berkala.'
            : "Target URL ({$type}) berhasil ditambahkan ke antrean.";

        return redirect()->route('targets.index')->with('success', $message);
    }

    public function retry(ScrapeTarget $target): RedirectResponse
    {
        $target->update([
            'status' => 'pending',
            'attempts' => 0,
            'next_attempt_at' => null,
            'error_message' => null,
        ]);

        return back()->with('success', 'Target URL berhasil direset ke status pending.');
    }

    public function destroy(ScrapeTarget $target): RedirectResponse
    {
        $target->delete();
        return back()->with('success', 'Target URL berhasil dihapus.');
    }
}
