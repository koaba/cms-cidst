<x-admin.layout title="Catégories de documents PDF">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl font-bold">Catégories de documents PDF</h1>
        <x-admin.button href="{{ route('admin.pdf-categories.create') }}">+ Nouvelle catégorie</x-admin.button>
    </div>
    @if (session('success'))
        <div class="bg-cidst-success-soft text-cidst-success-content p-3 rounded mb-4">
            {{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div class="bg-cidst-danger-soft text-cidst-danger-content p-3 rounded mb-4">
            {{ session('error') }}
        </div>
    @endif
    <table class="w-full bg-cidst-surface shadow rounded">
        <thead>
            <tr class="text-left border-b">
                <th class="p-3">Nom</th>
                <th class="p-3">Documents</th>
                <th class="p-3">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($categories as $category)
                <tr class="border-b">
                    <td class="p-3">{{ $category->name }}</td>
                    <td class="p-3">{{ $category->documents_count }}</td>
                    <td class="p-3 flex gap-2">
                        <a href="{{ route('admin.pdf-categories.edit', $category) }}" class="text-blue-600">Modifier</a>
                        <x-delete-form :action="route('admin.pdf-categories.destroy', $category)" message="Supprimer cette catégorie ?">
                            <button type="submit" class="text-cidst-danger">Supprimer</button>
                        </x-delete-form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="mt-4">
        {{ $categories->links() }}
    </div>
</x-admin.layout>