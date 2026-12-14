@props(['text' => ''])

@if(filled($text))
    <p {{ $attributes->class(['font-mono text-xs text-cidst-muted mb-4']) }}>// {{ $text }}</p>
@endif
