{{--
    Formulaire d'article partage par la creation ($article = null) et l'edition ($article = Article).
    Variables : $article (?Article), $categories.
--}}
@php
    $editing = $article !== null;

    // media() melange images et PDF joints : on les separe pour l'affichage.
    $galleryImages = $editing ? $article->media->filter(fn ($m) => str_starts_with($m->mime_type, 'image/')) : collect();
    $attachedPdfs = $editing ? $article->media->filter(fn ($m) => $m->mime_type === 'application/pdf') : collect();
    $diaporamas = $editing ? $article->diaporamas : collect();
    $videos = $editing ? $article->videoMedia : collect();
    $selectedCategories = $editing ? $article->categories->pluck('id')->all() : [];
    $siteSettings = \App\Models\SiteSetting::current();
    $displayMode = old('gallery_display', $article?->gallery_display ?? 'grid');
    $coverLabel = $editing
        ? "Appliquer le filigrane de protection sur la nouvelle image à la une"
        : "Appliquer le filigrane de protection sur l'image à la une";
@endphp

@if ($errors->any())
    <div class="bg-cidst-danger-soft text-cidst-danger-content p-3 rounded mb-4">
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $editing ? route('admin.articles.update', $article) : route('admin.articles.store') }}" enctype="multipart/form-data" class="bg-cidst-surface shadow rounded p-6 max-w-3xl">
    @csrf
    @if ($editing)
        @method('PUT')
    @endif

    <div class="mb-4">
        <label class="block font-medium mb-1">Titre</label>
        <input type="text" name="title" value="{{ old('title', $article?->title) }}" class="w-full border rounded p-2">
    </div>

    <div class="mb-4">
        <label class="block font-medium mb-1">Contenu</label>
        <textarea name="content" rows="8" class="w-full border rounded p-2">{{ old('content', $article?->content) }}</textarea>
    </div>

    <div class="mb-4">
        <label class="flex items-center gap-2">
            <input type="hidden" name="is_published" value="0">
            <input type="checkbox" name="is_published" value="1" {{ old('is_published', $article?->is_published) ? 'checked' : '' }}>
            Publier immédiatement
        </label>
    </div>

    <div class="mb-4">
        <label class="block font-medium mb-1">Date de publication</label>
        <input type="datetime-local" name="published_at" value="{{ old('published_at', $editing ? $article->published_at?->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i')) }}" class="w-full border rounded p-2">
        <p class="text-xs text-base-content/60 mt-1">
            @if ($editing)
                Modifie cette date pour antidater ou programmer la publication.
            @else
                Laisse la date actuelle, ou choisis une date passée/future. Un article programmé dans le futur restera invisible au public jusqu'à cette date.
            @endif
        </p>
    </div>

    <div class="mb-4">
        <label class="block font-medium mb-1">Affichage de la galerie</label>
        <select name="gallery_display" class="w-full border rounded p-2">
            <option value="grid" {{ $displayMode === 'grid' ? 'selected' : '' }}>Grille</option>
            <option value="slideshow" {{ $displayMode === 'slideshow' ? 'selected' : '' }}>Diaporama</option>
        </select>
    </div>

    <div class="mb-4">
        <label class="block font-medium mb-1">Image à la une</label>
        <input type="file" name="image" accept="image/*" class="w-full border rounded p-2">
        @if ($editing && $article->image)
            <img src="{{ Storage::url($article->image) }}" class="w-32 h-32 object-cover rounded border mt-2">
        @endif
        <x-admin.watermark-checkbox
            name="apply_watermark_cover_image"
            id="watermark-cover-image"
            :checked="old('apply_watermark_cover_image', $siteSettings->image_watermark_default_enabled)"
            :label="$coverLabel"
        />
    </div>

    {{-- ===================== GALERIE SIMPLE ===================== --}}
    <div class="mb-6 border-t pt-4" data-dropzone>
        <h2 class="font-semibold mb-2">Galerie d'images <span class="text-xs text-base-content/60 font-normal">(20 max)</span></h2>

        @if ($editing)
            <x-admin.media-reorder-list
                :items="$galleryImages"
                variant="image"
                model-type="article"
                :model-id="$article->id"
                delete-field="delete_images[]"
                width-class="w-24"
                height-class="h-24"
            />
        @endif

        <x-admin.media-add-controls
            preview-container-id="gallery-selected"
            upload-field-name="images[]"
            pick-field-name="existing_media[]"
            accept="image/*"
            label="Uploader des images"
        />

        <x-admin.watermark-checkbox
            name="apply_watermark_images"
            id="watermark-gallery-images"
            :checked="old('apply_watermark_images', $siteSettings->image_watermark_default_enabled)"
            label="Appliquer le filigrane de protection sur les nouvelles images"
        />
    </div>

    {{-- ===================== DOCUMENTS PDF ===================== --}}
    <div class="mb-6 border-t pt-4" data-dropzone>
        <h2 class="font-semibold mb-2">Documents PDF <span class="text-xs text-base-content/60 font-normal">(10 max, visibles publiquement sur la page article)</span></h2>

        @if ($editing)
            <x-admin.media-reorder-list
                :items="$attachedPdfs"
                variant="pdf"
                model-type="article"
                :model-id="$article->id"
                delete-field="delete_pdfs[]"
            />
        @endif

        <label class="text-sm border rounded px-3 py-2 cursor-pointer bg-base-200 hover:bg-base-300 inline-block mb-2">
            + Ajouter des PDF
            <input
                type="file"
                name="pdfs[]"
                class="hidden js-pdf-thumbnail-input"
                accept="application/pdf"
                multiple
                data-preview="pdf-thumbnails-preview"
                data-data-input="pdf-thumbnails-data"
                data-max-size-kb="{{ config('media.max_pdf_upload_kb') }}"
                data-errors="pdfs-errors"
                data-max="10"
            >
        </label>
        <ul id="pdfs-errors" role="alert" class="text-sm text-cidst-danger space-y-1 mb-2"></ul>
        <div id="pdf-thumbnails-preview" class="flex flex-wrap gap-2 mb-2"></div>
        <input type="hidden" name="pdf_thumbnails" id="pdf-thumbnails-data">

        <x-admin.watermark-checkbox
            name="apply_watermark_pdfs"
            id="watermark-pdfs"
            :checked="old('apply_watermark_pdfs', $siteSettings->pdf_watermark_default_enabled)"
            label="Appliquer le filigrane de protection sur ces documents"
            class=""
        />
    </div>

    {{-- ===================== DIAPORAMAS ===================== --}}
    <div class="mb-6 border-t pt-4">
        <h2 class="font-semibold mb-2">Diaporamas <span class="text-xs text-base-content/60 font-normal">(4 max, 10 images max chacun)</span></h2>

        <div id="diaporamas-container" class="space-y-4" data-initial-count="{{ $diaporamas->count() }}" data-max-diaporamas="{{ config('media.max_diaporamas') }}" data-max-images-per-diaporama="{{ config('media.max_images_per_diaporama') }}">
            @foreach ($diaporamas as $i => $diaporama)
                <div class="border rounded p-3" id="diaporama-{{ $i }}" data-dropzone>
                    <input type="hidden" name="diaporamas[{{ $i }}][id]" value="{{ $diaporama->id }}">
                    <div class="flex flex-wrap justify-between items-center gap-2 mb-2">
                        <input type="text" name="diaporamas[{{ $i }}][title]" value="{{ $diaporama->title }}" placeholder="Titre du diaporama (optionnel)" class="border rounded p-2 text-sm flex-1 mr-2">
                        <label class="flex items-center gap-1 text-xs text-cidst-danger">
                            <input type="checkbox" name="delete_diaporamas[]" value="{{ $diaporama->id }}">
                            Supprimer tout le diaporama
                        </label>
                    </div>
                    <x-admin.media-reorder-list
                        :items="$diaporama->media"
                        variant="image"
                        model-type="diaporama"
                        :model-id="$diaporama->id"
                        delete-field="diaporamas[{{ $i }}][delete_images][]"
                        width-class="w-20"
                        height-class="h-20"
                    />

                    <x-admin.media-add-controls
                        preview-container-id="diaporama-{{ $i }}-selected"
                        upload-field-name="diaporamas[{{ $i }}][images][]"
                        pick-field-name="diaporamas[{{ $i }}][existing_media][]"
                        accept="image/*"
                        label="Uploader"
                    />
                </div>
            @endforeach
        </div>

        <button type="button" id="add-diaporama-btn" class="text-sm border rounded px-3 py-2 bg-base-200 hover:bg-base-300 mt-2" onclick="ArticleForm.addDiaporama()">
            + Ajouter un diaporama
        </button>
        <x-admin.watermark-checkbox
            name="apply_watermark_diaporamas"
            id="watermark-diaporamas"
            :checked="old('apply_watermark_diaporamas', $siteSettings->diaporama_watermark_default_enabled)"
            label="Appliquer le filigrane de protection sur les images des diaporamas"
        />
    </div>

    {{-- ===================== VIDÉOS ===================== --}}
    <div class="mb-6 border-t pt-4">
        <h2 class="font-semibold mb-2">Vidéos <span class="text-xs text-base-content/60 font-normal">(5 max, upload MP4/WebM 15 Mo max, ou lien externe)</span></h2>

        <div id="videos-container" class="space-y-2" data-initial-count="{{ $videos->count() }}" data-new-container="videos-new-container" data-watermark-default="{{ $siteSettings->video_watermark_default_enabled ? '1' : '0' }}" data-max-videos="{{ config('media.max_videos') }}" data-max-video-kb="{{ config('media.max_video_upload_kb') }}">
            @foreach ($videos as $video)
                <div class="border rounded p-3" data-dropzone>
                    <input type="hidden" name="videos[{{ $loop->index }}][id]" value="{{ $video->id }}">
                    <input type="hidden" name="videos[{{ $loop->index }}][source_type]" value="{{ $video->source_type }}">

                    <div class="flex flex-wrap justify-between items-center gap-2 mb-2">
                        <input type="text" name="videos[{{ $loop->index }}][title]" value="{{ $video->title }}" placeholder="Titre (optionnel)" class="border rounded p-2 text-sm flex-1 mr-2">
                        <label class="flex items-center gap-1 text-xs text-cidst-danger">
                            <input type="checkbox" name="delete_videos[]" value="{{ $video->id }}">
                            Supprimer
                        </label>
                    </div>

                    <label class="flex items-center gap-1 text-xs text-base-content/70 mb-2">
                        <input type="checkbox" name="videos[{{ $loop->index }}][apply_watermark]" value="1" @checked($video->apply_watermark)>
                        Appliquer le filigrane
                    </label>

                    @if ($video->source_type === 'upload')
                        <p class="text-xs text-base-content/60 mb-1">Fichier actuel : {{ basename($video->path) }}</p>
                        <input type="file" name="videos[{{ $loop->index }}][file]" accept="video/mp4,video/webm" class="w-full border rounded p-2 text-sm">
                        <p class="text-xs text-base-content/60 mt-1">Laisse vide pour garder le fichier actuel, ou choisis-en un nouveau pour le remplacer (MP4/WebM, 15 Mo max).</p>
                    @else
                        <input type="url" name="videos[{{ $loop->index }}][url]" value="{{ $video->url }}" placeholder="https://youtube.com/..." class="w-full border rounded p-2 text-sm">
                    @endif
                </div>
            @endforeach
        </div>

        <div id="videos-new-container" class="space-y-4 mt-2"></div>

        <button type="button" id="add-video-btn" class="text-sm border rounded px-3 py-2 bg-base-200 hover:bg-base-300 mt-2" onclick="ArticleForm.addVideo()">
            + Ajouter une vidéo
        </button>
    </div>

    <div class="mb-4 border-t pt-4">
        <label class="flex items-center gap-2">
            <input type="checkbox" id="toggle-categories"
                {{ $selectedCategories !== [] ? 'checked' : '' }}
                onchange="document.getElementById('categories-field').classList.toggle('hidden', !this.checked)">
            Ajouter des catégories
        </label>
        <div id="categories-field" class="{{ $selectedCategories !== [] ? '' : 'hidden' }} mt-2 flex flex-wrap gap-3">
            @foreach ($categories as $category)
                <label class="flex items-center gap-1">
                    <input type="checkbox" name="categories[]" value="{{ $category->id }}"
                        {{ in_array($category->id, $selectedCategories) ? 'checked' : '' }}>
                    {{ $category->name }}
                </label>
            @endforeach
        </div>
    </div>

    @include('admin.partials.seo-fields', ['model' => $article])

    <div class="flex items-center gap-3 border-t pt-4">
        <x-admin.button type="submit">{{ $editing ? 'Mettre à jour' : 'Créer' }}</x-admin.button>
        <a href="{{ route('admin.articles.index') }}" class="btn btn-ghost">Annuler</a>
    </div>
</form>

<x-admin.media-picker />

@push('scripts')
    @vite(['resources/js/admin/article-form.js', 'resources/js/admin/pdf-thumbnail.js', 'resources/js/admin/media-reorder.js', 'resources/js/admin/file-dropzone.js'])
@endpush
