{{-- Habillage du bandeau. Ne pas ajouter de <fieldset> : ce partiel est inclus dans celui du bandeau. --}}
@php
    $value = fn (string $key) => old('news_ticker.'.$key, $ticker[$key]);
    $checked = fn (string $key): bool => (bool) (session()->hasOldInput() ? old('news_ticker.'.$key) : $ticker[$key]);
@endphp

<div class="space-y-2 border-t pt-3" x-data="{ on: @js($checked('label_show')) }">
    <label class="flex items-center gap-2 font-medium">
        <input type="checkbox" name="news_ticker[label_show]" value="1" class="h-4 w-4" x-model="on" @checked($checked('label_show'))>
        Afficher un libellé
    </label>
    <div x-show="on">
        <label for="ticker_label_text" class="block text-sm mb-1">Texte du libellé (30 caractères)</label>
        <input id="ticker_label_text" type="text" maxlength="30" name="news_ticker[label_text]" value="{{ $value('label_text') }}" class="w-full border rounded p-2">
    </div>
    @error('news_ticker.label_text') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
</div>

<div class="space-y-2 border-t pt-3" x-data="{ on: @js($checked('image_show')) }">
    <label class="flex items-center gap-2 font-medium">
        <input type="checkbox" name="news_ticker[image_show]" value="1" class="h-4 w-4" x-model="on" @checked($checked('image_show'))>
        Afficher une petite image
    </label>
    <div x-show="on">
        @if ($ticker['image_path'])
            <img src="{{ asset('storage/'.$ticker['image_path']) }}" alt="Image actuelle du bandeau" class="h-10 mb-2">
        @endif
        <label for="ticker_image" class="block text-sm mb-1">Image JPEG, PNG ou WebP, 1 Mo au plus (recadrée automatiquement)</label>
        <input id="ticker_image" type="file" name="news_ticker_image" accept="image/jpeg,image/png,image/webp" class="w-full border rounded p-2">
    </div>
    @error('news_ticker_image') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
</div>

<div class="space-y-2 border-t pt-3" x-data="{ on: @js($checked('button_show')) }">
    <label class="flex items-center gap-2 font-medium">
        <input type="checkbox" name="news_ticker[button_show]" value="1" class="h-4 w-4" x-model="on" @checked($checked('button_show'))>
        Afficher un bouton d'action
    </label>
    <div x-show="on" class="grid gap-4 sm:grid-cols-3">
        <div>
            <label for="ticker_button_text" class="block text-sm mb-1">Texte du bouton</label>
            <input id="ticker_button_text" type="text" maxlength="30" name="news_ticker[button_text]" value="{{ $value('button_text') }}" placeholder="S'inscrire" class="w-full border rounded p-2">
        </div>
        <div>
            <label for="ticker_button_url" class="block text-sm mb-1">Lien</label>
            <input id="ticker_button_url" type="text" maxlength="255" name="news_ticker[button_url]" value="{{ $value('button_url') }}" placeholder="/contact ou https://..." class="w-full border rounded p-2">
        </div>
        <div>
            <label for="ticker_button_style" class="block text-sm mb-1">Style</label>
            <select id="ticker_button_style" name="news_ticker[button_style]" class="w-full border rounded p-2">
                @foreach (\App\Services\NewsTicker\TickerOptions::BUTTON_STYLES as $key => $name)
                    <option value="{{ $key }}" @selected($value('button_style') === $key)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
    </div>
    @error('news_ticker.button_text') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
    @error('news_ticker.button_url') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
</div>

<div class="space-y-2 border-t pt-3" x-data="{ mode: @js($value('colors')) }">
    <label for="ticker_colors" class="block font-medium">Couleurs du bandeau</label>
    <select id="ticker_colors" name="news_ticker[colors]" x-model="mode" class="w-full border rounded p-2">
        @foreach (\App\Services\NewsTicker\TickerOptions::COLOR_MODES as $key => $name)
            <option value="{{ $key }}" @selected($value('colors') === $key)>{{ $name }}</option>
        @endforeach
    </select>
    <div x-show="mode === 'custom'" class="flex flex-wrap gap-4">
        <label class="flex items-center gap-2 text-sm">Fond
            <input type="color" name="news_ticker[background]" value="{{ $value('background') }}" class="h-11 w-14 border rounded p-1">
        </label>
        <label class="flex items-center gap-2 text-sm">Texte
            <input type="color" name="news_ticker[text]" value="{{ $value('text') }}" class="h-11 w-14 border rounded p-1">
        </label>
        <p class="w-full text-sm opacity-70">Refusées si le texte est illisible sur le fond (contraste sous 4,5:1). Elles restent aussi pendant les fêtes.</p>
    </div>
    @error('news_ticker.background') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
    @error('news_ticker.text') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
</div>

<div class="grid gap-4 border-t pt-3 sm:grid-cols-2">
    @foreach (['size' => ['Taille', \App\Services\NewsTicker\TickerOptions::SIZES], 'font' => ['Police', \App\Services\NewsTicker\TickerOptions::FONTS]] as $key => [$title, $choices])
        <div>
            <label for="ticker_{{ $key }}" class="block font-medium mb-1">{{ $title }}</label>
            <select id="ticker_{{ $key }}" name="news_ticker[{{ $key }}]" class="w-full border rounded p-2">
                @foreach ($choices as $choice => $name)
                    <option value="{{ $choice }}" @selected($value($key) === $choice)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
    @endforeach
</div>
<p class="text-sm opacity-70">Sur mobile, le texte et l'image se réduisent et le bouton passe sous les actualités.</p>
