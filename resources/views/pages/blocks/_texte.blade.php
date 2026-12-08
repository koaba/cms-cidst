<x-block-design class="prose" :design="$data['design'] ?? []">
    @if(!empty($data['title']))
        <h2 class="text-xl font-semibold mb-2">{{ $data['title'] }}</h2>
    @endif
    {!! nl2br(e($data['content'])) !!}
</x-block-design>
