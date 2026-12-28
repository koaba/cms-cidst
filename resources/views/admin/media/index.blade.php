<x-admin.layout title="Médiathèque">
    <h1 class="text-2xl font-bold mb-6">Médiathèque</h1>

    @if (session('success'))<div class="alert alert-success mb-4">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-error mb-4">{{ $errors->first() }}</div>@endif
    @if ($canDelete)
        <x-delete-form :action="route('admin.media.prune')" message="Supprimer tous les médias inutilisés depuis plus d'une heure ?" class="mb-4">
            <button type="submit" class="text-cidst-danger">Supprimer les médias inutilisés</button>
        </x-delete-form>
    @endif

    <form action="{{ route('admin.media.index') }}" method="GET" class="mb-6">
        <div class="flex gap-2 max-w-md">
            <input
                type="text"
                name="q"
                value="{{ $search }}"
                placeholder="Rechercher par nom de fichier..."
                class="flex-1 border rounded px-4 py-2"
            >
            <button type="submit" class="bg-neutral text-white px-4 py-2 rounded hover:bg-neutral/80">
                Rechercher
            </button>
        </div>
    </form>

    @if ($media->isEmpty())
        <p class="text-base-content/60">Aucun média trouvé.</p>
    @else
        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4">
            @foreach ($media as $item)
                <div class="border rounded overflow-hidden bg-cidst-surface">
                    @if ($item->preview_url)
                        <img src="{{ $item->preview_url }}" alt="{{ $item->original_name }}" loading="lazy" class="w-full h-32 object-cover">
                    @else
                        <div data-media-placeholder class="w-full h-32 flex items-center justify-center bg-base-200 text-base-content/60 text-sm font-medium">
                            {{ $item->type === 'video' ? 'Vidéo' : ($item->mime_type === 'application/pdf' ? 'PDF' : 'Fichier') }}
                        </div>
                    @endif
                    <div class="p-2">
                        <p class="text-sm font-medium truncate" title="{{ $item->original_name }}">
                            {{ $item->original_name }}
                        </p>
                        <p class="text-xs text-base-content/60">
                            {{ number_format($item->size / 1024, 0) }} Ko
                        </p>
                        @php $usages = $item->usages(); @endphp
                        @if (count($usages) > 0)
                            <p class="text-xs text-base-content/70 mt-1">
                                Utilisé par :
                                @foreach ($usages as $usage)
                                    {{ $usage['type'] }} « {{ $usage['title'] }} »@if (!$loop->last), @endif
                                @endforeach
                            </p>
                        @else
                            <p class="text-xs text-cidst-warning mt-1">Non utilisé</p>
                            @if ($canDelete)
                                <x-delete-form :action="route('admin.media.destroy', $item)" message="Supprimer ce média ?">
                                    <button type="submit" class="text-xs text-cidst-danger">Supprimer</button>
                                </x-delete-form>
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-6">
            {{ $media->links() }}
        </div>
    @endif
</x-admin.layout>