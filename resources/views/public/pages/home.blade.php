{{-- Accueil servi par une page a blocs (site_settings.home_page_id), voir App\Support\HomePage. --}}
<x-layout :seo="$page">
    @unless($page->blocks->contains('type', 'banniere_hero'))
        <h1 class="sr-only">{{ $page->title }}</h1>
    @endunless

    <div class="page-blocks space-y-6">
        @foreach($page->blocks->whereNull('parent_id') as $block)
            @include('pages.blocks._' . $block->type, ['data' => $block->data, 'media' => $block->media, 'block' => $block])
        @endforeach
    </div>
</x-layout>
