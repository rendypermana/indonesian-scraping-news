<?php

namespace App\Http\Controllers;

use App\Models\News;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NewsController extends Controller
{
    public function index(Request $request): View
    {
        $query = News::query();

        if ($request->filled('q')) {
            $q = trim($request->input('q'));
            $query->where('title', 'like', "%{$q}%");
        }

        if ($request->filled('source')) {
            $query->where('source', $request->input('source'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('published_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('published_at', '<=', $request->input('date_to'));
        }

        $news = $query->orderByDesc('scraped_at')->paginate(15)->withQueryString();

        $categories = News::select('category')
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category');

        return view('news.index', compact('news', 'categories'));
    }

    public function show(News $news): View
    {
        return view('news.show', compact('news'));
    }

    public function destroy(News $news): RedirectResponse
    {
        $news->delete();

        return back()->with('success', 'Data berita berhasil dihapus.');
    }
}
