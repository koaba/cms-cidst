@props(['tab', 'active'])
<div role="tabpanel" id="panel-{{ $tab }}" aria-labelledby="tab-{{ $tab }}" tabindex="0" x-show="tab === '{{ $tab }}'" @if ($active !== $tab) style="display: none;" @endif class="space-y-6">
    {{ $slot }}
</div>
