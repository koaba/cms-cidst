<x-admin.layout title="Nouveau document PDF">
    <h1 class="text-2xl font-bold mb-6">Nouveau document PDF</h1>
    <form action="{{ route('admin.pdf-documents.store') }}" method="POST" enctype="multipart/form-data" class="max-w-lg space-y-4">
        @csrf
        <div>
            <label class="block font-medium mb-1">Titre *</label>
            <input type="text" name="title" value="{{ old('title') }}" required
                   class="w-full border rounded p-2">
            @error('title') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="block font-medium mb-1">Description</label>
            <textarea name="description" rows="4" class="w-full border rounded p-2">{{ old('description') }}</textarea>
            @error('description') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="block font-medium mb-1">Catégorie *</label>
            <select name="pdf_category_id" required class="w-full border rounded p-2">
                <option value="">— Choisir —</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" {{ old('pdf_category_id') == $cat->id ? 'selected' : '' }}>
                        {{ $cat->name }}
                    </option>
                @endforeach
            </select>
            @error('pdf_category_id') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="block font-medium mb-1">Documents PDF *</label>
            <input
                type="file"
                name="pdfs[]"
                id="pdfs"
                class="w-full border rounded p-2 js-pdf-thumbnail-input"
                accept="application/pdf"
                multiple
                data-preview="pdf-thumbnails-preview"
                data-data-input="pdf-thumbnails-data" data-max-size-kb="{{ config('media.max_pdf_upload_kb') }}" data-errors="pdfs-errors"
                data-file-list="pdfs-preview"
            >
            <ul id="pdfs-errors" role="alert" class="text-sm text-cidst-danger space-y-1 mb-2"></ul>
            <div id="pdf-thumbnails-preview" class="flex flex-wrap gap-2 mb-2"></div>
            <input type="hidden" name="pdf_thumbnails" id="pdf-thumbnails-data">
            <p class="text-xs text-base-content/60 mt-1">Au moins 1 fichier requis, 10 max, {{ round(config('media.max_pdf_upload_kb') / 1024, 1) }} Mo max chacun.</p>
            @error('pdfs') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
            <ul id="pdfs-preview" class="text-sm mt-2 space-y-1"></ul>
            <label class="flex items-center gap-2 text-sm text-base-content/80 mt-2">
                <input type="checkbox" name="apply_watermark" value="1"
                       {{ old('apply_watermark', \App\Models\SiteSetting::current()->pdf_watermark_default_enabled) ? 'checked' : '' }}>
                Appliquer le filigrane de protection sur ces documents
            </label>
        </div>
        <div class="flex items-center gap-3">
            <x-admin.button type="submit">Créer</x-admin.button>
            <a href="{{ route('admin.pdf-documents.index') }}" class="btn btn-ghost">Annuler</a>
        </div>
    </form>

    @push('scripts')
        @vite(['resources/js/admin/pdf-thumbnail.js'])
    @endpush
</x-admin.layout>