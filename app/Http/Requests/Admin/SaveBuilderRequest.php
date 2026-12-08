<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valide l'enveloppe envoyee par le Page Builder : la liste des blocs racine
 * et la version de reference. Un conteneur porte `children` : des blocs (colonnes) ou des
 * items, eux-memes porteurs de `children` (accordeon). Le contenu de chaque bloc est valide
 * plus loin, par les regles de son type (BlockSyncService).
 */
class SaveBuilderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le filtrage par role est deja assure par le middleware de route.
        return true;
    }

    public function rules(): array
    {
        return [
            'blocks' => ['present', 'array', 'max:200'],
            'blocks.*' => ['array'],
            'blocks.*.id' => ['nullable', 'integer'],
            'blocks.*.type' => ['required', 'string'],
            'blocks.*.data' => ['nullable', 'array'],
            'blocks.*.media_id' => ['nullable', 'integer'],
            'blocks.*.media_items' => ['nullable', 'array', 'max:20'],
            'blocks.*.media_items.*.id' => ['required', 'integer'],
            'blocks.*.media_items.*.alt' => ['nullable', 'string', 'max:255'],
            'blocks.*.media_items.*.caption' => ['nullable', 'string', 'max:255'],
            'blocks.*.children' => ['nullable', 'array', 'max:60'],
            'blocks.*.children.*' => ['array'],
            'blocks.*.children.*.id' => ['nullable', 'integer'],
            'blocks.*.children.*.type' => ['required', 'string'],
            'blocks.*.children.*.slot_index' => ['required', 'integer', 'min:0', 'max:59'],
            'blocks.*.children.*.data' => ['nullable', 'array'],
            'blocks.*.children.*.media_id' => ['nullable', 'integer'],
            'blocks.*.children.*.media_items' => ['nullable', 'array', 'max:20'],
            'blocks.*.children.*.media_items.*.id' => ['required', 'integer'],
            'blocks.*.children.*.media_items.*.alt' => ['nullable', 'string', 'max:255'],
            'blocks.*.children.*.media_items.*.caption' => ['nullable', 'string', 'max:255'],
            'blocks.*.children.*.children' => ['nullable', 'array', 'max:60'],
            'blocks.*.children.*.children.*' => ['array'],
            'blocks.*.children.*.children.*.id' => ['nullable', 'integer'],
            'blocks.*.children.*.children.*.type' => ['required', 'string'],
            'blocks.*.children.*.children.*.data' => ['nullable', 'array'],
            'blocks.*.children.*.children.*.media_id' => ['nullable', 'integer'],
            'blocks.*.children.*.children.*.media_items' => ['nullable', 'array', 'max:20'],
            'blocks.*.children.*.children.*.media_items.*.id' => ['required', 'integer'],
            'blocks.*.children.*.children.*.media_items.*.alt' => ['nullable', 'string', 'max:255'],
            'blocks.*.children.*.children.*.media_items.*.caption' => ['nullable', 'string', 'max:255'],
            'version' => ['nullable', 'string'],
        ];
    }
}
