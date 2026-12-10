<p class="text-sm text-base-content/70 mb-4">Ce bloc affiche les sliders actifs du site (Administration &gt; Sliders), dans leur ordre.</p>

<div class="mb-4">
    <label class="block text-sm font-medium mb-1">Nombre maximum de diapositives</label>
    <input type="number" name="max_slides" min="1" max="10" value="{{ $data['max_slides'] ?? old('max_slides', 5) }}" class="w-32 border rounded p-2 text-sm">
    @error('max_slides')
        <p class="text-cidst-danger text-sm mt-1">{{ $message }}</p>
    @enderror
</div>

<div class="mb-4">
    <label class="flex items-center gap-2 text-sm mb-2">
        <input type="checkbox" name="autoplay" value="1" @checked($data['autoplay'] ?? true)>
        Défilement automatique
    </label>
    <label class="block text-sm font-medium mb-1">Durée d'affichage (secondes)</label>
    <input type="number" name="autoplay_interval" min="2" max="30" value="{{ $data['autoplay_interval'] ?? old('autoplay_interval', 5) }}" class="w-32 border rounded p-2 text-sm">
    @error('autoplay_interval')
        <p class="text-cidst-danger text-sm mt-1">{{ $message }}</p>
    @enderror
</div>
