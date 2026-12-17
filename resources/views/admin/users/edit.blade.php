<x-admin.layout title="Modifier l'utilisateur">
    <h1 class="text-xl font-bold mb-6">Modifier {{ $user->name }}</h1>

    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="bg-cidst-surface p-6 rounded shadow max-w-md">
        @csrf
        @method('PUT')
        <x-code-guard route="admin.users.update" title="Confirmer la modification" message="Enregistrer les changements de cet utilisateur ?" label="Enregistrer" />

        <div class="mb-4">
            <label class="block mb-1">Nom</label>
            <input type="text" name="name" value="{{ old('name', $user->name) }}" class="input input-bordered w-full">
            @error('name') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
        </div>

        <div class="mb-4">
            <label class="block mb-1">E-mail</label>
            <input type="email" name="email" value="{{ old('email', $user->email) }}" class="input input-bordered w-full">
            @error('email') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
        </div>

        <div class="mb-6">
            <label class="block mb-1">Rôle</label>
            <select name="role" class="select select-bordered w-full">
                @foreach ($roles as $role)
                    <option value="{{ $role }}" {{ old('role', $user->getRoleNames()->first()) === $role ? 'selected' : '' }}>{{ $role }}</option>
                @endforeach
            </select>
            @error('role') <p class="text-cidst-danger text-sm">{{ $message }}</p> @enderror
        </div>

        <div class="flex gap-2">
            <button type="submit" class="btn btn-primary text-white">Enregistrer</button>
            <a href="{{ route('admin.users.index') }}" class="btn btn-ghost">Annuler</a>
        </div>
    </form>
</x-admin.layout>