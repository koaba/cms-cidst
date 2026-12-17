@props(['action', 'message' => 'Supprimer ?'])
@php($needsCode = app(\App\Services\DeleteCodeVerifier::class)->isRequiredFor(auth()->user()))
{{-- onsubmit bloque l'envoi direct : sans le JavaScript (build absent ou ancien), rien n'est supprime. --}}
<form method="POST" action="{{ $action }}" {{ $attributes->merge(['class' => 'inline']) }}
      data-delete-form data-message="{{ $message }}" onsubmit="return false">
    @csrf
    @method('DELETE')
    @if ($needsCode)<input type="hidden" name="delete_code">@endif
    {{ $slot }}
</form>
