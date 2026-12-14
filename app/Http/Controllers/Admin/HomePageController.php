<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateHomePageRequest;
use App\Support\HomePage;

class HomePageController extends Controller
{
    public function __invoke(UpdateHomePageRequest $request)
    {
        $pageId = $request->validated('page_id');
        $pageId = $pageId === null ? null : (int) $pageId;

        HomePage::choose($pageId);

        return redirect()
            ->route('admin.pages.index')
            ->with('success', $pageId ? "Page d'accueil enregistr\u{e9}e." : "Accueil par d\u{e9}faut r\u{e9}tabli.");
    }
}
