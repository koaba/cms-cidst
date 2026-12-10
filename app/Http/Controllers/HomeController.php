<?php

namespace App\Http\Controllers;

use App\Models\Slider;
use App\Support\HomePage;
use App\Support\PublicPageCache;

class HomeController extends Controller
{
    public function __invoke()
    {
        $page = HomePage::page();

        if ($page !== null) {
            $pdfDocuments = PublicPageCache::hydrate($page);

            return view('public.pages.home', compact('page', 'pdfDocuments'));
        }

        $homeSliders = Slider::with('media')->where('is_active', true)->orderBy('order')->take(5)->get();

        return view('welcome', compact('homeSliders'));
    }
}
