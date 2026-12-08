@props(['design' => [], 'class' => ''])

@php
    // Classes ecrites en toutes lettres : le build Tailwind public ne scanne que les vues
    // (components/*.blade.php en fait partie), jamais app/. Chaque valeur de
    // App\Blocks\Design\DesignOptions doit avoir sa classe ici (BlockDesignOptionsTest).
    $design = is_array($design) ? $design : [];

    $pick = fn (array $map, string $key, string $default = '') => is_string($design[$key] ?? null)
        ? ($map[$design[$key]] ?? $default)
        : $default;

    $background = $pick([
        'surface' => 'bg-cidst-surface rounded-lg px-6',
        'soft' => 'bg-cidst-primary/10 rounded-lg px-6',
        'primary' => 'bg-cidst-primary text-cidst-primary-content rounded-lg px-6',
    ], 'background');

    $classes = array_filter([
        $class,
        $pick(['narrow' => 'max-w-2xl mx-auto', 'medium' => 'max-w-4xl mx-auto'], 'width', 'max-w-none'),
        $pick(['left' => 'text-left', 'center' => 'text-center', 'right' => 'text-right'], 'align'),
        $pick(['sm' => 'py-2', 'md' => 'py-6', 'lg' => 'py-12'], 'padding', $background !== '' ? 'py-4' : ''),
        $background,
    ]);
@endphp
<div class="{{ implode(' ', $classes) }}">
    {{ $slot }}
</div>
