<x-admin.layout title="Sliders">
    <h1 class="text-2xl font-bold mb-4">Sliders</h1>

    @if($sliders->count() >= config('display.max_sliders'))
        <p class="text-sm text-cidst-warning mt-2">Limite de {{ config('display.max_sliders') }} sliders atteinte — supprimez-en un pour en ajouter un nouveau.</p>
    @else
        <x-admin.button href="{{ route('admin.sliders.create') }}">+ Nouveau slider</x-admin.button>
    @endif

    @if(session('success'))
        <p class="text-cidst-success mt-2">{{ session('success') }}</p>
    @endif
    <table class="w-full mt-4 border-collapse">
        <thead>
            <tr class="border-b">
                <th class="text-left p-2">Image</th>
                <th class="text-left p-2">Titre</th>
                <th class="text-left p-2">Ordre</th>
                <th class="text-left p-2">Statut</th>
                <th class="text-left p-2">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sliders as $slider)
                <tr class="border-b">
                    <td class="p-2">
                        @if($cover = $slider->cover())
                            <x-media-img :media="$cover" :alt="$slider->title" sizes="5rem" class="w-20 h-12 object-cover" />
                        @else
                            <span class="text-sm text-base-content/60">Aucune image</span>
                        @endif
                    </td>
                    <td class="p-2">{{ $slider->title }}</td>
                    <td class="p-2">{{ $slider->order }}</td>
                    <td class="p-2">{{ $slider->is_active ? 'Actif' : 'Inactif' }}</td>
                    <td class="p-2 space-x-2">
                        <a href="{{ route('admin.sliders.edit', $slider) }}" class="text-blue-600">Modifier</a>
                        <x-delete-form :action="route('admin.sliders.destroy', $slider)" message="Supprimer ce slider ?">
                            <button type="submit" class="text-cidst-danger">Supprimer</button>
                        </x-delete-form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-admin.layout>