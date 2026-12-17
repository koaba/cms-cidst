<dialog id="delete-dialog" class="modal modal-bottom sm:modal-middle" aria-labelledby="delete-dialog-title" aria-describedby="delete-dialog-message">
    <form class="modal-box bg-base-100 text-base-content">
        <h2 id="delete-dialog-title" class="text-lg font-bold">Confirmer la suppression</h2>
        <p id="delete-dialog-message" data-delete-message class="py-3"></p>

        <div data-delete-row>
            <label for="delete-dialog-code" class="mb-1 block font-medium">Code de suppression</label>
            <input id="delete-dialog-code" data-delete-code type="password" autocomplete="off" maxlength="50" class="input input-bordered w-full">
        </div>

        <div class="modal-action">
            <x-admin.button type="button" variant="ghost" data-delete-cancel>Annuler</x-admin.button>
            <x-admin.button variant="danger" data-delete-confirm>Supprimer</x-admin.button>
        </div>
    </form>
</dialog>
