<x-admin.layout title="Modifier l'article">
    <h1 class="text-2xl font-bold mb-6">Modifier l'article</h1>

    @include('admin.articles._form', ['article' => $article])
</x-admin.layout>
