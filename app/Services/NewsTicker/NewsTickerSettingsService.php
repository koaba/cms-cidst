<?php

namespace App\Services\NewsTicker;

use App\Models\SiteSetting;

/**
 * Enregistre l'apparence du bandeau : affichage, direction, vitesse et habillage.
 */
class NewsTickerSettingsService
{
    /** Colonnes NOT NULL : un champ envoye vide garde la valeur enregistree. */
    private const KEEP_WHEN_BLANK = ['news_ticker_direction', 'news_ticker_speed'];

    public function __construct(private TickerOptions $options) {}

    /**
     * @param  array<string, mixed>  $data  Donnees validees par UpdateNewsTickerSettingsRequest.
     */
    public function update(SiteSetting $settings, array $data): SiteSetting
    {
        // Une case decochee n'est pas envoyee : absente = masque.
        $attributes = ['news_ticker_enabled' => filter_var($data['news_ticker_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)];

        foreach (self::KEEP_WHEN_BLANK as $field) {
            if (filled($data[$field] ?? null)) {
                $attributes[$field] = $data[$field];
            }
        }

        // Bloc d'habillage absent de la requete : ses options ne changent pas.
        if (is_array($data['news_ticker'] ?? null)) {
            $attributes['news_ticker_options'] = $this->options->fromForm($settings, $data['news_ticker'], $data['news_ticker_image'] ?? null);
        }

        $settings->update($attributes);

        return $settings;
    }
}
