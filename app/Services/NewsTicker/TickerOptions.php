<?php

namespace App\Services\NewsTicker;

use App\Models\SiteSetting;
use App\Services\ImageOptimizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Habillage du bandeau d'actualites (colonne site_settings.news_ticker_options) :
 * valeurs par defaut, choix autorises et enregistrement. Les defauts donnent
 * l'apparence d'origine : aucun libelle, aucune image, aucun bouton, couleurs du theme.
 */
final class TickerOptions
{
    public const SIZES = ['compact' => 'Compact', 'normal' => 'Normal', 'large' => 'Grand'];

    public const FONTS = ['sans' => 'Texte (Inter)', 'display' => 'Titres (Space Grotesk)', 'mono' => 'Chasse fixe (JetBrains Mono)'];

    public const BUTTON_STYLES = ['solid' => 'Plein', 'outline' => 'Contour'];

    public const COLOR_MODES = ['theme' => 'Couleurs du thème', 'custom' => 'Couleurs personnalisées'];

    private const FLAGS = ['label_show', 'image_show', 'button_show'];

    private const DEFAULTS = [
        'label_show' => false,
        'label_text' => 'À la une',
        'image_show' => false,
        'image_path' => null,
        'button_show' => false,
        'button_text' => null,
        'button_url' => null,
        'button_style' => 'solid',
        'colors' => 'theme',
        'background' => '#17181A',
        'text' => '#FFFFFF',
        'size' => 'normal',
        'font' => 'sans',
    ];

    public function __construct(private ImageOptimizer $optimizer) {}

    /** @return array<string, mixed> */
    public static function resolve(SiteSetting $settings): array
    {
        // ?? : un modele en cache anterieur a la migration n'a pas encore la colonne.
        $stored = $settings->news_ticker_options ?? [];

        return [...self::DEFAULTS, ...array_filter($stored, fn (mixed $value): bool => $value !== null)];
    }

    /**
     * Options a enregistrer a partir du formulaire valide.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function fromForm(SiteSetting $settings, array $input, ?UploadedFile $image): array
    {
        $options = [...self::resolve($settings), ...array_intersect_key($input, self::DEFAULTS)];
        $options['image_path'] = self::resolve($settings)['image_path'];

        foreach (self::FLAGS as $flag) {
            $options[$flag] = filter_var($input[$flag] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        foreach (['background', 'text'] as $color) {
            $options[$color] = strtoupper($options[$color] ?? self::DEFAULTS[$color]);
        }

        if ($image !== null) {
            if ($options['image_path'] !== null) {
                Storage::disk('public')->delete($options['image_path']);
            }

            $options['image_path'] = $this->optimizer->optimize($image->store('news-ticker', 'public'));
        }

        return $options;
    }
}
