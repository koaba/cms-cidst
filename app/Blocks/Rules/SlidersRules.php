<?php

namespace App\Blocks\Rules;

use App\Blocks\Rules\Concerns\HasDesignRules;
use App\Contracts\BlockRules;
use App\Models\PageBlock;
use Illuminate\Http\Request;

/** Bloc « sliders » : affiche les sliders actifs du site (administration > Sliders), sans contenu propre. */
class SlidersRules implements BlockRules
{
    use HasDesignRules;

    public const DEFAULT_MAX = 5;

    public const DEFAULT_INTERVAL = 5;

    public function rules(bool $isCreate, ?PageBlock $block = null): array
    {
        return [
            'etiquette' => 'nullable|string|max:100',
            'max_slides' => 'nullable|integer|min:1|max:10',
            'autoplay' => 'nullable|boolean',
            'autoplay_interval' => 'nullable|integer|min:2|max:30',
        ] + $this->designRules(['width', 'padding', 'background']);
    }

    public function messages(): array
    {
        return [];
    }

    public function casts(Request $request): array
    {
        // `integer` et `boolean` valident mais ne castent pas : casts explicites.
        return [
            'max_slides' => (int) $request->input('max_slides', self::DEFAULT_MAX),
            'autoplay' => $request->boolean('autoplay'),
            'autoplay_interval' => (int) $request->input('autoplay_interval', self::DEFAULT_INTERVAL),
        ];
    }
}
