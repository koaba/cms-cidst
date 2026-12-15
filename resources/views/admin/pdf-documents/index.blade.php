<x-admin.layout title="Documents PDF">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl font-bold">Documents PDF</h1>
        <x-admin.button href="{{ route('admin.pdf-documents.create') }}">+ Nouveau document</x-admin.button>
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
    <form method="POST" action="{{ route('admin.pdf-documents.settings') }}" class="bg-cidst-surface shadow rounded p-4 mb-6 max-w-2xl space-y-3">
        @csrf
        @method('PUT')
        <h2 class="font-semibold">Page publique des documents</h2>
        <div>
            <label for="pdf_documents_title" class="block font-medium mb-1">Titre de la page Documents PDF</label>
            <input type="text" id="pdf_documents_title" name="pdf_documents_title" maxlength="255" value="{{ old('pdf_documents_title', $settings->pdf_documents_title) }}"
                   placeholder="Documents et ressources" class="w-full border rounded p-2">
            @error('pdf_documents_title') <p class="text-cidst-danger text-sm" role="alert">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="pdf_documents_content" class="block font-medium mb-1">Contenu introductif de la page Documents PDF</label>
            <textarea id="pdf_documents_content" name="pdf_documents_content" rows="4" maxlength="2000"
                      placeholder="Texte affiché en haut de la page listant les documents..." class="w-full border rounded p-2">{{ old('pdf_documents_content', $settings->pdf_documents_content) }}</textarea>
            @error('pdf_documents_content') <p class="text-cidst-danger text-sm" role="alert">{{ $message }}</p> @enderror
        </div>
        <x-admin.button type="submit">Enregistrer la page</x-admin.button>
    </form>
    <table class="w-full bg-cidst-surface shadow rounded">
        <thead>
            <tr class="text-left border-b">
                <th class="p-3">Titre</th>
                <th class="p-3">Catégorie</th>
                <th class="p-3">PDF</th>
                <th class="p-3">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($documents as $document)
                <tr class="border-b">
                    <td class="p-3">{{ $document->title }}</td>
                    <td class="p-3">{{ $document->category->name }}</td>
                    <td class="p-3">{{ $document->pdfs->count() }}</td>
                    <td class="p-3 flex gap-2">
                        <a href="{{ route('admin.pdf-documents.edit', $document) }}" class="text-blue-600">Modifier</a>
                        <form method="POST" action="{{ route('admin.pdf-documents.destroy', $document) }}" onsubmit="return confirm('Supprimer ce document ?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-cidst-danger">Supprimer</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="mt-4">
        {{ $documents->links() }}
    </div>
</x-admin.layout>