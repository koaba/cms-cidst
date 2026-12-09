@php($items = $block->children)

{{-- Accordeon natif : details/summary. Clavier (Tab, Entree, Espace) et etat ouvert/ferme geres par le
     navigateur, aucun script, contenu present dans le HTML meme ferme (indexable). --}}
<div>
    @if(!empty($data['title']))
        <h2 class="text-xl font-semibold mb-4">{{ $data['title'] }}</h2>
    @endif

    <div id="accordeon-{{ $block->id }}">
        @foreach($items as $item)
            <details class="group border rounded mb-2">
                <summary class="flex cursor-pointer list-none items-center justify-between p-4 font-semibold [&::-webkit-details-marker]:hidden">
                    <span>{{ $item->data['title'] }}</span>
                    <span class="transition-transform duration-200 group-open:rotate-45 motion-reduce:transition-none" aria-hidden="true">+</span>
                </summary>
                <div class="p-4">
                    @foreach($item->children as $content)
                        @include('pages.blocks._' . $content->type, ['data' => $content->data, 'media' => $content->media, 'block' => $content])
                    @endforeach
                </div>
            </details>
        @endforeach
    </div>
</div>
