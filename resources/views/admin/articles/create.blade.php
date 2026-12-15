<x-admin.layout title="Nouvel article">
    <h1 class="text-2xl font-bold mb-6">Nouvel article</h1>

    @include('admin.articles._form', ['article' => null])
</x-admin.layout>
