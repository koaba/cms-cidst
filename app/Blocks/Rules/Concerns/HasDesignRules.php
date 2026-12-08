<?php

namespace App\Blocks\Rules\Concerns;

use App\Blocks\Design\DesignOptions;

trait HasDesignRules
{
    /**
     * Options d'apparence dans data.design (data.style est deja pris par bouton et separateur).
     * Les valeurs permises viennent de DesignOptions : un bloc ne declare que les cles qu'il accepte.
     *
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    protected function designRules(array $keys): array
    {
        $rules = ['design' => 'nullable|array'];

        foreach ($keys as $key) {
            $rules['design.'.$key] = DesignOptions::rule($key);
        }

        return $rules;
    }
}
