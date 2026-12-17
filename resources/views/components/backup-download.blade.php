@props(['backup', 'file', 'label'])
{{-- POST : le code ne passe jamais par l'adresse ni par les journaux du serveur. --}}
<form method="POST" action="{{ route('admin.backups.download', [$backup, $file]) }}">
    @csrf
    <x-code-guard route="admin.backups.download" download title="Confirmer le téléchargement" label="Télécharger"
                  message="Télécharger cette sauvegarde ? Elle contient les données du site : gardez-la en lieu sûr." />
    <button type="submit" class="btn btn-sm btn-outline">{{ $label }}</button>
</form>
