<x-admin.layout title="Accueil">
    <h1 class="text-2xl font-bold mb-2">Accueil</h1>
    <p class="text-sm text-base-content/70 mb-6 max-w-2xl">
        Voici la page d'accueil du site, zone par zone. Chaque zone mène à l'endroit où elle se modifie.
    </p>

    @if(session('success'))
        <div class="alert alert-success mb-4">{{ session('success') }}</div>
    @endif
    @error('page_id')<div class="alert alert-error mb-4">{{ $message }}</div>@enderror

    @if($page === null)
        <div class="rounded-xl border border-cidst-border bg-cidst-surface p-6 max-w-2xl" role="status">
            <p class="text-cidst-text">Aucune page d'accueil n'est choisie : le site affiche l'ancien accueil.</p>
            @role(\App\Enums\UserRole::SuperAdmin)
                <form method="POST" action="{{ route('admin.home.store') }}" class="mt-4">
                    @csrf
                    <x-admin.button type="submit">Créer l'accueil</x-admin.button>
                </form>
                <p class="mt-3 text-sm text-cidst-muted">Si une page Accueil existe déjà, choisissez-la plus bas dans « Changer de page d'accueil ».</p>
            @else
                <p class="mt-3 text-sm text-cidst-muted">Demandez au Super Admin de créer l'accueil.</p>
            @endrole
        </div>
    @else
        @php
            [$badgeClass, $badgeLabel] = match ($page->status) {
                'published' => ['badge-success', 'Publiée'],
                'scheduled' => ['badge-warning', 'Programmée'],
                default => ['badge-ghost', 'Brouillon'],
            };
        @endphp

        <p class="mb-4">État de l'accueil : <span class="badge {{ $badgeClass }}">{{ $badgeLabel }}</span>
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="ml-3 text-sm text-cidst-primary hover:underline">Voir le site<span class="sr-only"> (nouvel onglet)</span></a>
        </p>
        @if($page->status !== 'published')
            <div class="alert alert-warning mb-4 max-w-3xl" role="status">Les visiteurs voient encore l'ancien accueil tant que cette page n'est pas publiée.</div>
        @endif

        <div class="max-w-4xl space-y-3">
            <section aria-labelledby="zone-entete" class="rounded-xl border border-cidst-border bg-cidst-surface p-4">
                <h2 id="zone-entete" class="font-display text-lg font-semibold text-cidst-text">En-tête</h2>
                <p class="text-sm text-cidst-muted">Logo, navigation et bandeau d'actualités, communs à toutes les pages.</p>
                <ul class="mt-2 space-y-1 text-sm">
                    @role(\App\Enums\UserRole::SuperAdmin)
                        <li><a href="{{ route('admin.settings.edit') }}" class="text-cidst-primary hover:underline">Logo, couleurs et thème</a></li>
                        <li><a href="{{ route('admin.menus.index') }}" class="text-cidst-primary hover:underline">Navigation (menus)</a></li>
                    @else
                        <li class="text-cidst-muted">Logo et navigation : réservés au Super Admin.</li>
                    @endrole
                    <li><a href="{{ route('admin.news-tickers.index') }}" class="text-cidst-primary hover:underline">Bandeau d'actualités</a></li>
                </ul>
            </section>

            <div class="grid gap-3 lg:grid-cols-3">
                <section aria-labelledby="zone-corps" class="rounded-xl border border-cidst-border bg-cidst-surface p-4 lg:col-span-2">
                    <h2 id="zone-corps" class="font-display text-lg font-semibold text-cidst-text">Corps de la page</h2>
                    <p class="text-sm text-cidst-muted">Bannière, textes, colonnes, sliders : les blocs de la page d'accueil.</p>
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <x-admin.button href="{{ route('admin.pages.builder.show', $page) }}">Modifier les blocs</x-admin.button>
                        @role(\App\Enums\UserRole::SuperAdmin)
                            <a href="{{ route('admin.pages.edit', $page) }}" class="text-sm text-cidst-primary hover:underline">Titre, référencement et publication</a>
                        @endrole
                    </div>
                </section>

                <section aria-labelledby="zone-lateral" class="rounded-xl border border-cidst-border bg-cidst-surface p-4">
                    <h2 id="zone-lateral" class="font-display text-lg font-semibold text-cidst-text">Barre latérale</h2>
                    <ul class="mt-2 space-y-1 text-sm text-cidst-muted">
                        <li><span class="font-medium text-cidst-text">Actualités récentes</span> : automatique, les derniers articles publiés.</li>
                        <li>
                            <span class="font-medium text-cidst-text">{{ $facebookSet ? 'Facebook : carte affichée' : 'Facebook : lien non renseigné' }}</span>
                            @role(\App\Enums\UserRole::SuperAdmin)
                                <a href="{{ route('admin.settings.edit') }}" class="ml-1 text-cidst-primary hover:underline">Modifier le lien</a>
                            @endrole
                        </li>
                        <li>YouTube et LinkedIn : dans le pied de page.</li>
                    </ul>
                </section>
            </div>

            <section aria-labelledby="zone-pied" class="rounded-xl border border-cidst-border bg-cidst-surface p-4">
                <h2 id="zone-pied" class="font-display text-lg font-semibold text-cidst-text">Pied de page</h2>
                <p class="text-sm text-cidst-muted">Coordonnées, texte de présentation et copyright, communs à toutes les pages.</p>
                @role(\App\Enums\UserRole::SuperAdmin)
                    <p class="mt-2 text-sm"><a href="{{ route('admin.settings.edit') }}" class="text-cidst-primary hover:underline">Modifier le pied de page</a></p>
                @else
                    <p class="mt-2 text-sm text-cidst-muted">Réservé au Super Admin.</p>
                @endrole
            </section>
        </div>
    @endif

    @role(\App\Enums\UserRole::SuperAdmin)
        <section aria-labelledby="zone-choix" class="mt-6 max-w-4xl rounded-xl border border-cidst-border bg-cidst-surface p-4">
            <h2 id="zone-choix" class="font-display text-lg font-semibold text-cidst-text">Changer de page d'accueil</h2>
            <p class="text-sm text-cidst-muted">Choisissez une autre page existante. L'accueil actuel redevient une page ordinaire dans Pages.</p>
            @if($candidates->isNotEmpty())
                <form method="POST" action="{{ route('admin.home-page.update') }}" class="mt-3 flex flex-wrap items-end gap-3">
                    @csrf
                    @method('PUT')
                    <label class="form-control">
                        <span class="label-text text-sm">Page</span>
                        <select name="page_id" class="select select-bordered select-sm">
                            @foreach($candidates as $candidate)
                                <option value="{{ $candidate->id }}">{{ $candidate->title }}</option>
                            @endforeach
                        </select>
                    </label>
                    <x-admin.button type="submit">Choisir cette page</x-admin.button>
                </form>
            @else
                <p class="mt-3 text-sm text-cidst-muted">Aucune autre page n'existe pour le moment.</p>
            @endif
            @if($page)
                <form method="POST" action="{{ route('admin.home-page.update') }}" class="mt-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="page_id" value="">
                    <button type="submit" class="text-sm text-cidst-muted hover:underline">Revenir à l'ancien accueil</button>
                </form>
            @endif
        </section>
    @endrole
</x-admin.layout>
