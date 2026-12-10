<?php

namespace App\Support;

use App\Models\Page;
use App\Models\Slider;
use Illuminate\Database\Eloquent\Collection;

/**
 * Sliders actifs servis par les blocs « sliders » du Page Builder.
 * Une seule requete par page, quel que soit le nombre de blocs : on charge le plus grand maximum demande,
 * chaque bloc en prend ensuite le nombre qu'il veut (voir la vue pages.blocks._sliders).
 */
final class PublicSliders
{
    public const LIMIT = 10;

    /** Sliders actifs, tries, medias charges ; null si la page n'a aucun bloc sliders (aucune requete). */
    public static function forPage(Page $page): ?Collection
    {
        $blocks = $page->getRelation('blocks')->where('type', 'sliders');

        if ($blocks->isEmpty()) {
            return null;
        }

        $max = $blocks->map(fn ($block) => (int) ($block->data['max_slides'] ?? 5))->max();

        return self::active(min(self::LIMIT, max(1, $max)));
    }

    public static function active(int $limit = self::LIMIT): Collection
    {
        return Slider::with('media')->where('is_active', true)->orderBy('order')->take($limit)->get();
    }
}
