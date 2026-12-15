<x-admin.layout title="Bandeau d'actualités">
    <h1 class="text-2xl font-bold mb-6">Bandeau d'actualités</h1>

    @if(session('success'))
        <div class="alert alert-success mb-4">{{ session('success') }}</div>
    @endif
    @error('delete_code')<div class="alert alert-error mb-4">{{ $message }}</div>@enderror

    @if(auth()->user()->hasRole(\App\Enums\UserRole::SuperAdmin))
        <section aria-labelledby="ticker-apparence" class="mb-10">
            <h2 id="ticker-apparence" class="text-xl font-semibold mb-3">Apparence</h2>
            <form action="{{ route('admin.news-tickers.settings') }}" method="POST" enctype="multipart/form-data" class="max-w-2xl space-y-4 border rounded p-4">
                @csrf
                @method('PUT')
                <label class="flex items-center gap-2 font-medium">
                    <input type="checkbox" name="news_ticker_enabled" value="1" class="h-4 w-4" @checked(session()->hasOldInput() ? old('news_ticker_enabled') : ($settings->news_ticker_enabled ?? true))>
                    Afficher le bandeau d'actualités
                </label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="news_ticker_direction" class="block font-medium mb-1">Direction</label>
                        <select id="news_ticker_direction" name="news_ticker_direction" class="w-full border rounded p-2">
                            <option value="horizontal" @selected(old('news_ticker_direction', $settings->news_ticker_direction) === 'horizontal')>Horizontal (défilement latéral)</option>
                            <option value="vertical" @selected(old('news_ticker_direction', $settings->news_ticker_direction) === 'vertical')>Vertical (défilement du bas vers le haut)</option>
                        </select>
                        @error('news_ticker_direction') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="news_ticker_speed" class="block font-medium mb-1">Vitesse</label>
                        <select id="news_ticker_speed" name="news_ticker_speed" class="w-full border rounded p-2">
                            @foreach (\App\View\Components\NewsTicker::SPEEDS as $key => $speed)
                                <option value="{{ $key }}" @selected(old('news_ticker_speed', $settings->news_ticker_speed ?? 'normal') === $key)>{{ $speed['label'] }}</option>
                            @endforeach
                        </select>
                        @error('news_ticker_speed') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
                    </div>
                </div>
                <p class="text-sm opacity-70">Le visiteur peut mettre le défilement en pause (survol ou bouton). Les messages se gèrent plus bas, sur cette même page.</p>
                @include('admin.news-tickers.partials.appearance', ['ticker' => \App\Services\NewsTicker\TickerOptions::resolve($settings)])
                <x-admin.button type="submit">Enregistrer l'apparence</x-admin.button>
            </form>
        </section>
    @endif

    <section aria-labelledby="ticker-messages">
        <div class="flex justify-between items-center mb-4">
            <h2 id="ticker-messages" class="text-xl font-semibold">Messages</h2>
            <x-admin.button href="{{ route('admin.news-tickers.create') }}">+ Nouvelle actualité</x-admin.button>
        </div>

        <table class="w-full border-collapse">
            <thead>
                <tr class="text-left border-b">
                    <th class="p-2">Contenu</th>
                    <th class="p-2">Lien</th>
                    <th class="p-2">Ordre</th>
                    <th class="p-2">Actif</th>
                    <th class="p-2">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($newsTickers as $item)
                <tr class="border-b">
                    <td class="p-2">{{ Str::limit($item->content, 60) }}</td>
                    <td class="p-2">{{ $item->link_url ?? '—' }}</td>
                    <td class="p-2">{{ $item->order }}</td>
                    <td class="p-2">
                        <span class="{{ $item->is_active ? 'text-cidst-success' : 'text-base-content/50' }}">
                            {{ $item->is_active ? 'Oui' : 'Non' }}
                        </span>
                    </td>
                    <td class="p-2 flex gap-2">
                        <a href="{{ route('admin.news-tickers.edit', $item) }}" class="text-blue-600">Modifier</a>
                        <x-delete-form :action="route('admin.news-tickers.destroy', $item)" message="Supprimer cette actualité ?">
                            <button type="submit" class="text-cidst-danger">Supprimer</button>
                        </x-delete-form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="p-4 text-center text-base-content/60">Aucune actualité</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-admin.layout>
