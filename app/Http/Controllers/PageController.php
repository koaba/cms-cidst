<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Support\HomePage;
use App\Support\PublicPageCache;
use App\Support\PublicSliders;

class PageController extends Controller
{
    public function index()
    {
        $pages = Page::publiclyVisible()->latest()->paginate(9);

        return view('public.pages.index', compact('pages'));
    }

    public function show(Page $page)
    {
        if (! $page->isPubliclyVisible()) {
            abort(404);
        }

        if (HomePage::is($page)) {
            return redirect()->route('home', status: 301);
        }

        $pdfDocuments = PublicPageCache::hydrate($page);
        $sliders = PublicSliders::forPage($page);

        return view('public.pages.show', compact('page', 'pdfDocuments', 'sliders'));
    }
}
