@props(['title', 'message', 'label', 'route', 'when' => null, 'watch' => null, 'initial' => null, 'download' => false, 'confirm' => false])
@php
    $codes = app(\App\Services\DeleteCodeVerifier::class);
    $required = $codes->isRequiredFor(auth()->user(), always: $codes->levelFor($route) === 'toujours');
    // Deja confirme dans la session : la fenetre ne sert plus que si le champ "when" est rempli.
    $conditional = ! $required && $when && $codes->isRequiredFor(auth()->user(), always: true);
@endphp
@if ($required || $conditional)
    <input type="hidden" name="delete_code" data-code-guard data-title="{{ $title }}" data-message="{{ $message }}"
           data-action-label="{{ $label }}" @if ($download) data-download="1" @endif @if ($conditional) data-when="{{ $when }}" @endif
           @if ($watch) data-watch="{{ $watch }}" data-initial="{{ $initial }}" @endif>
@elseif ($confirm)
    {{-- Aucun code a saisir : meme fenetre, en simple confirmation (pas de champ delete_code). --}}
    <input type="hidden" data-code-guard data-title="{{ $title }}" data-message="{{ $message }}" data-action-label="{{ $label }}">
@endif
