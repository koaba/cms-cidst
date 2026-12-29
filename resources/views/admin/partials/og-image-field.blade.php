{{-- Image de partage (Open Graph). La fenetre <x-admin.media-picker /> est placee hors du formulaire. --}}
@php
    $ogId = old('seo.og_media_id', $model?->seo?->og_media_id);
    $ogUrl = $ogId ? \App\Models\Media::find($ogId)?->thumbnail_url : null;
@endphp
<fieldset x-data="{
        id: @js($ogId), url: @js($ogUrl), error: '',
        pick() {
            MediaPicker.open({ mode: 'single', onConfirm: ([item]) => {
                if (! item.mime?.startsWith('image/')) { this.error = 'Choisissez une image.'; return; }
                this.id = item.id; this.url = item.url; this.error = '';
            } });
        },
    }" class="flex flex-col gap-2">
    <legend class="font-medium mb-1">Image de partage (réseaux sociaux, messageries)</legend>
    <p class="text-sm text-base-content/70">Sans choix, l’image de couverture ou la première image du contenu est utilisée.</p>
    <input type="hidden" name="seo[og_media_id]" value="{{ $ogId }}" x-bind:value="id ?? ''">
    <template x-if="url">
        <img x-bind:src="url" alt="Image de partage choisie" class="w-48 rounded border">
    </template>
    <div class="flex gap-2">
        <button type="button" class="btn btn-sm btn-outline" x-on:click="pick()">Choisir une image</button>
        <button type="button" class="btn btn-sm btn-ghost" x-show="id" x-cloak
                x-on:click="id = null; url = null; error = ''">Retirer</button>
    </div>
    <p class="text-cidst-danger text-sm" role="alert" x-show="error" x-text="error" x-cloak></p>
    @error('seo.og_media_id') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
</fieldset>
