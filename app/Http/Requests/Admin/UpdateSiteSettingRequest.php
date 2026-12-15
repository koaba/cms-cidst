<?php

namespace App\Http\Requests\Admin;

use App\Rules\SafeLinkUrl;
use App\Services\Festival\FestivalTheme;
use App\Services\NewsTicker\TickerOptions;
use App\Services\Theme\ContrastChecker;
use App\Services\Theme\ContrastGuard;
use App\Services\Theme\ThemePalette;
use App\Services\Theme\ThemeRoles;
use App\View\Components\NewsTicker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Valide le formulaire des reglages du site (admin/settings).
 */
class UpdateSiteSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le filtrage par role est deja assure par le middleware de route.
        return true;
    }

    /** Saisie francaise : « -18,9137 » est accepte et devient « -18.9137 » avant la validation. */
    protected function prepareForValidation(): void
    {
        $decimals = [];

        foreach (['map_latitude', 'map_longitude'] as $field) {
            if (is_string($this->input($field))) {
                $decimals[$field] = str_replace(',', '.', trim($this->input($field)));
            }
        }

        if ($decimals !== []) {
            $this->merge($decimals);
        }
    }

    public function rules(): array
    {
        // Un champ par role ; un role inconnu (ou le texte sur primaire, jamais saisi) est refuse.
        $colorRules = ['theme_colors' => ['nullable', 'array:'.implode(',', ThemeRoles::keys())]];

        foreach (ThemeRoles::keys() as $role) {
            $colorRules['theme_colors.'.$role] = ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        }

        return [
            ...$colorRules,
            'hero_eyebrow' => 'nullable|string|max:255',
            'hero_eyebrow_size' => 'nullable|in:xs,sm,base,lg,xl',
            'hero_title' => 'required|string|max:255',
            'hero_subtitle' => 'nullable|string|max:500',
            'logo' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            // Le menu public fait 80 px de haut : 72 px au plus pour garder une marge.
            'logo_height' => 'nullable|integer|min:24|max:72',
            'cta_primary_label' => 'nullable|string|max:100',
            'cta_primary_target' => 'nullable|string|max:255',
            'cta_secondary_label' => 'nullable|string|max:100',
            'cta_secondary_target' => 'nullable|string|max:255',
            'primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme' => ['nullable', Rule::in(array_keys(FestivalTheme::selectable()))],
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
            'pages_grid_columns' => 'nullable|in:2,3,4',
            'pages_image_size' => 'nullable|in:small,medium,large',
            'facebook_url' => 'nullable|url:http,https|max:255',
            'youtube_url' => 'nullable|url:http,https|max:255',
            'linkedin_url' => 'nullable|url:http,https|max:255',
            'pdf_documents_title' => 'nullable|string|max:255',
            'pdf_documents_content' => 'nullable|string|max:2000',
            'video_watermark_default_enabled' => 'nullable|boolean',
            'image_watermark_default_enabled' => 'nullable|boolean',
            'pdf_watermark_default_enabled' => 'nullable|boolean',
            'diaporama_watermark_default_enabled' => 'nullable|boolean',
            'contact_images_enabled' => 'nullable|boolean',
            'contact_images_max_mb' => 'nullable|integer|min:1|max:10',
            'contact_public_email' => 'nullable|email|max:255',
            'show_footer' => 'nullable|boolean',
            'show_search' => 'nullable|boolean',
            'footer_description' => 'nullable|string|max:255',
            'footer_show_contacts' => 'nullable|boolean',
            'footer_copyright' => 'nullable|string|max:255',
            'contact_address' => 'nullable|string|max:255',
            'contact_hours' => 'nullable|string|max:255',
            // Telephone : chiffres, espaces, points, tirets et parentheses ; WhatsApp : format international (+).
            'contact_phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?\(?[0-9][0-9 .\-()]{4,28}$/'],
            'contact_phone_2' => ['nullable', 'string', 'max:30', 'regex:/^\+?\(?[0-9][0-9 .\-()]{4,28}$/'],
            'contact_whatsapp' => ['nullable', 'string', 'max:30', 'regex:/^\+\(?[0-9][0-9 .\-()]{6,28}$/'],
            // Point GPS : les deux ou aucun, dans les bornes, 7 decimales au plus (colonne decimal(10,7)).
            'map_latitude' => ['nullable', 'numeric', 'between:-90,90', 'decimal:0,7', 'required_with:map_longitude'],
            'map_longitude' => ['nullable', 'numeric', 'between:-180,180', 'decimal:0,7', 'required_with:map_latitude'],
            'delete_code' => 'nullable|string|min:8|max:50',
        ];
    }

    /**
     * Garde-fou de contraste (politique A) : le texte principal sous 4,5 sur le fond ou sur la
     * surface bloque l'enregistrement. Les autres écarts sont signalés après l'enregistrement.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkTickerContrast($validator), function (Validator $validator): void {
            $colors = $this->input('theme_colors');

            if (! is_array($colors) || collect($validator->errors()->keys())->contains(fn (string $key): bool => str_starts_with($key, 'theme_colors'))) {
                return;
            }

            foreach ((new ContrastGuard)->blockers(ThemePalette::resolve($colors)) as $message) {
                $validator->errors()->add('theme_colors.text', $message);
            }
        }];
    }

    /** Couleurs libres du bandeau : refusees si le texte serait illisible sur le fond. */
    private function checkTickerContrast(Validator $validator): void
    {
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
    }
}
