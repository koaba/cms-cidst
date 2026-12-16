<?php

namespace App\Concerns;

trait SavesSeoMeta
{
    protected function saveSeo(object $model, array $validated): void
    {
        if (empty($validated['seo'])) {
            return;
        }

        $seo = $validated['seo'];

        // La colonne no_index n'accepte pas null : une case envoyee vide vaut "non cochee".
        if (array_key_exists('no_index', $seo)) {
            $seo['no_index'] = (bool) $seo['no_index'];
        }

        $model->seo()->updateOrCreate([], $seo);
    }
}
