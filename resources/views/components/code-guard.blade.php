@props(['title', 'message', 'label', 'watch' => null, 'initial' => null])
@if (app(\App\Services\DeleteCodeVerifier::class)->isRequiredFor(auth()->user(), always: true))
    <input type="hidden" name="delete_code" data-code-guard data-title="{{ $title }}" data-message="{{ $message }}"
           data-action-label="{{ $label }}" @if ($watch) data-watch="{{ $watch }}" data-initial="{{ $initial }}" @endif>
@endif
