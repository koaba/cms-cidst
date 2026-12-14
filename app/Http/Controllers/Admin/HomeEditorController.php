<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\HomePageDraftBuilder;
use App\Support\HomePage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Ecran « Accueil » de l'administration : les zones de la page d'accueil et leurs editeurs. */
class HomeEditorController extends Controller
{
    public function show(): View
    {
        $id = HomePage::id();

        return view('admin.home.show', [
            'page' => $id === null ? null : Page::find($id),
            'candidates' => Page::query()
                ->when($id, fn ($query, int $homeId) => $query->whereKeyNot($homeId))
                ->orderBy('title')
                ->get(['id', 'title']),
            'facebookSet' => filled(SiteSetting::current()->facebook_url),
        ]);
    }

    public function store(Request $request, HomePageDraftBuilder $builder): RedirectResponse
    {
        $id = HomePage::id();

        if ($id !== null && Page::whereKey($id)->exists()) {
            return redirect()->route('admin.home.show');
        }

        /** @var User $author */
        $author = $request->user();

        $page = $builder->build(SiteSetting::current(), $author);
        HomePage::choose($page->id);

        return redirect()
            ->route('admin.home.show')
            ->with('success', "Accueil créé en brouillon : ajoutez l'image de la bannière, puis publiez-le.");
    }
}
