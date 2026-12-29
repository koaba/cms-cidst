<?php

namespace App\Rules;

use App\Models\Media;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** La valeur est l'identifiant d'une image de la mediatheque. */
class ImageMedia implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! Media::query()->whereKey($value)->where('mime_type', 'like', 'image/%')->exists()) {
            $fail('Choisissez une image de la médiathèque.');
        }
    }
}
