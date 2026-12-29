<?php

namespace App\Concerns;

use App\Models\SeoMeta;

trait HasSeo
{
    /** La ligne SEO disparait avec son contenu : son image redevient libre. */
    public static function bootHasSeo(): void
    {
        static::deleted(fn ($model) => $model->seo()->delete());
    }

    public function seo()
    {
        return $this->morphOne(SeoMeta::class, 'seoable');
    }
}
