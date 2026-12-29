<?php

namespace App\Http\Requests\Admin;

use App\Rules\ImageMedia;
use App\Rules\SafeLinkUrl;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valide la creation et la modification d'un slider. Une image est exigee
 * a la creation seulement (upload direct ou choix dans la mediatheque).
 */
class SliderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le filtrage par role est deja assure par le middleware de route.
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:255',
            'image' => 'nullable|image|max:2048',
            'existing_media_id' => ['nullable', 'integer', new ImageMedia],
            'link_url' => ['nullable', 'string', 'max:255', new SafeLinkUrl],
            'order' => 'nullable|integer',
            'is_active' => 'boolean',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $isCreate = $this->route('slider') === null;

            if ($isCreate && ! $this->hasFile('image') && ! $this->filled('existing_media_id')) {
                $validator->errors()->add('image', 'Une image est requise : uploadez un fichier ou choisissez-en une depuis la médiathèque.');
            }
        });
    }
}
