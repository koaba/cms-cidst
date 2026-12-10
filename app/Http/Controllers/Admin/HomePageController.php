<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SitemapController;
use App\Http\Requests\Admin\UpdateHomePageRequest;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;

class HomePageController extends Controller
{
    public function __invoke(UpdateHomePageRequest $request)
    {
        $pageId = $request->validated('page_id');

        SiteSetting::current()->update(['home_page_id' => $pageId]);
        Cache::forget(SitemapController::CACHE_KEY);

        return redirect()
            ->route('admin.pages.index')
            ->with('success', $pageId ? "Page d'accueil enregistr\u{e9}e." : "Accueil par d\u{e9}faut r\u{e9}tabli.");
    }
}
