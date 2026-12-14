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

        $page = $id === null ? null : Page::find($id);

        return view('admin.home.show', [
            'page' => $page,
            'reusable' => $page === null && $this->existingHomePage() !== null,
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

        $existing = $this->existingHomePage();
        $page = $existing ?? $builder->build(SiteSetting::current(), $author);
        HomePage::choose($page->id);

        return redirect()
            ->route('admin.home.show')
            ->with('success', $existing
                ? 'La page Accueil existante est de nouveau la page d\'accueil.'
                : "Accueil créé en brouillon : ajoutez l'image de la bannière, puis publiez-le.");
    }

    /** Page « Accueil » deja creee mais non choisie : on la reprend au lieu d'en creer une seconde. */
    private function existingHomePage(): ?Page
    {
        return Page::where('slug', 'accueil')->first();
    }
}
