<x-admin.layout title="Nouvelle catégorie">
    <h1 class="text-2xl font-bold mb-6">Nouvelle catégorie</h1>

    @if ($errors->any())
        <div class="bg-cidst-danger-soft text-cidst-danger-content p-3 rounded mb-4">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.categories.store') }}" enctype="multipart/form-data" class="bg-cidst-surface shadow rounded p-6 max-w-lg">
        @csrf

        <div class="mb-4">
            <label class="block font-medium mb-1">Nom</label>
            <input type="text" name="name" value="{{ old('name') }}" class="w-full border rounded p-2">
        </div>

        <div class="mb-6 border-t pt-4">
            <h2 class="font-semibold mb-2">Documents PDF <span class="text-xs text-base-content/60 font-normal">(10 max)</span></h2>

            <div id="pdfs-selected" class="flex flex-col gap-1 mb-2"></div>

            <label class="text-sm border rounded px-3 py-2 cursor-pointer bg-base-200 hover:bg-base-300 inline-block">
                + Uploader des PDF
                <input type="file" name="pdfs[]" accept="application/pdf" multiple class="hidden" onchange="previewPdfs(this, 'pdfs-selected')">
            </label>

            <x-admin.watermark-checkbox
                name="apply_watermark_pdfs"
                id="watermark-pdfs"
                :checked="old('apply_watermark_pdfs', \App\Models\SiteSetting::current()->pdf_watermark_default_enabled)"
                label="Appliquer le filigrane de protection sur ces documents"
            />
        </div>

        <div class="flex items-center gap-3">
            <x-admin.button type="submit">Créer</x-admin.button>
            <a href="{{ route('admin.categories.index') }}" class="btn btn-ghost">Annuler</a>
        </div>

    </form>

    <script>
        function previewPdfs(input, containerId) {
            const container = document.getElementById(containerId);
            [...input.files].forEach(file => {
                const chip = document.createElement('div');
                chip.className = 'text-xs bg-base-200 border rounded px-2 py-1 inline-flex items-center gap-1 w-fit';
                chip.textContent = '📄 ' + file.name;
                container.appendChild(chip);
            });
        }
    </script>
</x-admin.layout>