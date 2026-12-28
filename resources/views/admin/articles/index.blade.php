<x-admin.layout title="Articles">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl font-bold">Articles</h1>
        <x-admin.button href="{{ route('admin.articles.create') }}">+ Nouvel article</x-admin.button>
    </div>

    @if (session('success'))
        <div class="bg-cidst-success-soft text-cidst-success-content p-3 rounded mb-4">
            {{ session('success') }}
        </div>
    @endif

    {{-- Les cases du tableau sont rattachees a ce formulaire par leur attribut form (le formulaire ne peut pas englober le tableau). --}}
    <div class="mb-3">
        <x-delete-form :action="route('admin.articles.bulk-destroy')" id="bulk-delete-form" data-bulk-form
                       message="Supprimer cet article ?" data-message-one="Supprimer cet article ?" data-message-many="Supprimer ces :count articles ?">
            <button type="submit" data-bulk-submit disabled class="text-cidst-danger disabled:opacity-40 disabled:cursor-not-allowed">Supprimer la sélection</button>
        </x-delete-form>
    </div>

    <table class="w-full bg-cidst-surface shadow rounded">
        <thead>
            <tr class="text-left border-b">
                <th class="p-3 w-10"><input type="checkbox" data-bulk-all aria-label="Tout cocher sur cette page"></th>
                <th class="p-3">Titre</th>
                <th class="p-3">Auteur</th>
                <th class="p-3">Vues</th>
                <th class="p-3">Statut <x-admin.help term="statut" text="Brouillon : invisible au public. Programmée : visible à la date choisie. Publiée : visible par tous." /></th>
                <th class="p-3">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($articles as $article)
                <tr class="border-b">
                    <td class="p-3"><input type="checkbox" name="ids[]" value="{{ $article->id }}" form="bulk-delete-form" data-bulk-item aria-label="Sélectionner {{ $article->title }}"></td>
                    <td class="p-3">{{ $article->title }}</td>
                    <td class="p-3">{{ $article->user->name }}</td>
                    <td class="p-3">{{ $article->page_views_count }}</td>
                    <td class="p-3">
                        {{ $article->is_published ? 'Publié' : 'Brouillon' }}
                    </td>
                    <td class="p-3 flex gap-2">
                        <a href="{{ route('admin.articles.edit', $article) }}" class="text-blue-600">Modifier</a>
                        <x-delete-form :action="route('admin.articles.destroy', $article)" message="Supprimer cet article ?">
                            <button type="submit" class="text-cidst-danger">Supprimer</button>
                        </x-delete-form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="mt-4">
        {{ $articles->links() }}
    </div>
</x-admin.layout>