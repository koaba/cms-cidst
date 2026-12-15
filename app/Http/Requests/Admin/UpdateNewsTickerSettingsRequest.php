<?php

namespace App\Http\Requests\Admin;

use App\Rules\SafeLinkUrl;
use App\Services\NewsTicker\TickerOptions;
use App\Services\Theme\ContrastChecker;
use App\Services\Theme\ContrastGuard;
use App\View\Components\NewsTicker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Valide l'apparence du bandeau d'actualites (ecran « Bandeau d'actualites »).
 */
class UpdateNewsTickerSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le filtrage par role (Super Admin) est assure par le middleware de route.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'news_ticker_direction' => 'nullable|in:horizontal,vertical',
            'news_ticker_enabled' => 'nullable|boolean',
            'news_ticker_speed' => ['nullable', Rule::in(array_keys(NewsTicker::SPEEDS))],
            'news_ticker' => ['nullable', 'array'],
            'news_ticker.label_show' => 'nullable|boolean',
            'news_ticker.label_text' => 'nullable|string|max:30',
            'news_ticker.image_show' => 'nullable|boolean',
            'news_ticker_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:1024',
            'news_ticker.button_show' => 'nullable|boolean',
            'news_ticker.button_text' => ['nullable', 'string', 'max:30', 'required_if_accepted:news_ticker.button_show'],
            'news_ticker.button_url' => ['nullable', 'string', 'max:255', 'required_if_accepted:news_ticker.button_show', new SafeLinkUrl],
            'news_ticker.button_style' => ['nullable', Rule::in(array_keys(TickerOptions::BUTTON_STYLES))],
            'news_ticker.colors' => ['nullable', Rule::in(array_keys(TickerOptions::COLOR_MODES))],
            'news_ticker.background' => ['nullable', 'required_if:news_ticker.colors,custom', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'news_ticker.text' => ['nullable', 'required_if:news_ticker.colors,custom', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'news_ticker.size' => ['nullable', Rule::in(array_keys(TickerOptions::SIZES))],
            'news_ticker.font' => ['nullable', Rule::in(array_keys(TickerOptions::FONTS))],
        ];
    }

    /**
     * Couleurs libres du bandeau : refusees si le texte serait illisible sur le fond.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('news_ticker.colors') !== 'custom' || $validator->errors()->hasAny(['news_ticker.background', 'news_ticker.text'])) {
                return;
            }

            $checker = new ContrastChecker;
            $text = $this->input('news_ticker.text');
            $background = $this->input('news_ticker.background');

            if (! $checker->passes($text, $background, ContrastChecker::MINIMUM)) {
                $validator->errors()->add('news_ticker.text', sprintf(
                    'Texte illisible sur ce fond : contraste %s:1, minimum %s:1.',
                    ContrastGuard::format($checker->ratio($text, $background)),
                    ContrastGuard::format(ContrastChecker::MINIMUM),
                ));
            }
        }];
    }
}
