<x-admin.layout title="Utilisateurs">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-xl font-bold">Utilisateurs</h1>
        <a href="{{ route('admin.users.create') }}" class="btn btn-primary text-white">Nouvel utilisateur</a>
    </div>

    @if (session('success'))
        <div class="alert alert-success mb-4">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error mb-4">{{ session('error') }}</div>
    @endif

    <table class="table w-full bg-cidst-surface rounded shadow">
        <thead>
            <tr>
                <th>Nom</th>
                <th>Email</th>
                <th>Rôle</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($users as $user)
                <tr>
                    <td>{{ $user->name }}</td>
                    <td>{{ $user->email }}</td>
                    <td>{{ $user->roles->pluck('name')->join(', ') ?: '—' }}</td>
                    <td class="flex gap-2">
                        <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-ghost btn-sm">Modifier</a>
                        <form method="POST" action="{{ route('admin.users.reset-password', $user) }}" class="flex gap-1 items-center">
                            @csrf
                            @method('PATCH')
                            <x-code-guard route="admin.users.reset-password" title="Confirmer la réinitialisation" :message="'Réinitialiser le mot de passe de '.$user->name.' ?'" label="Réinitialiser" />
                            <input type="password" name="new_password" placeholder="Nouveau mot de passe" class="input input-bordered input-sm w-40" required minlength="8">
                            <button type="submit" class="btn btn-warning btn-sm">Réinitialiser</button>
                        </form>
                        <x-delete-form :action="route('admin.users.destroy', $user)" message="Confirmer la suppression ?">
                            <button type="submit" class="btn btn-error btn-sm text-white">Supprimer</button>
                        </x-delete-form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-admin.layout>