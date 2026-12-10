<?php

namespace App\Http\Controllers;

use App\Models\Slider;
use App\Support\HomePage;
use App\Support\PublicPageCache;
use App\Support\PublicSliders;

class HomeController extends Controller
{
    public function __invoke()
    {
        $page = HomePage::page();

        if ($page !== null) {
            $pdfDocuments = PublicPageCache::hydrate($page);

            $sliders = PublicSliders::forPage($page);

            return view('public.pages.home', compact('page', 'pdfDocuments', 'sliders'));
        }

        $homeSliders = Slider::with('media')->where('is_active', true)->orderBy('order')->take(5)->get();

        return view('welcome', compact('homeSliders'));
    }
}
