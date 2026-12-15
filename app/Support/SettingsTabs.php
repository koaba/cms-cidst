<?php

namespace App\Support;

/**
 * Onglets de /admin/settings : un onglet par zone du site, tous dans le MEME formulaire.
 * Sert a ouvrir l'onglet qui contient une erreur de validation.
 */
final class SettingsTabs
{
    public const DEFAULT = 'identite';

    private const TABS = [
        'identite' => [
            'label' => 'Identité et en-tête',
            'fields' => ['logo', 'logo_height', 'show_search'],
        ],
        'theme' => [
            'label' => 'Thème et couleurs',
            'fields' => ['theme', 'theme_colors'],
        ],
        'pied' => [
            'label' => 'Pied de page',
            'fields' => [
                'show_footer', 'footer_show_contacts', 'footer_description', 'footer_copyright',
                'map_latitude', 'map_longitude', 'contact_address', 'contact_phone', 'contact_phone_2',
                'contact_whatsapp', 'contact_hours', 'facebook_url', 'youtube_url', 'linkedin_url',
            ],
        ],
        'contact' => [
            'label' => 'Formulaire de contact',
            'fields' => ['contact_images_enabled', 'contact_images_max_mb', 'contact_public_email'],
        ],
        'filigranes' => [
            'label' => 'Filigranes',
            'fields' => [
                'video_watermark_default_enabled', 'image_watermark_default_enabled',
                'pdf_watermark_default_enabled', 'diaporama_watermark_default_enabled',
            ],
        ],
        'pages' => [
            'label' => 'Pages et documents',
            'fields' => ['pages_grid_columns', 'pages_image_size', 'pdf_documents_title', 'pdf_documents_content'],
        ],
        'securite' => [
            'label' => 'Sécurité',
            'fields' => ['delete_code'],
        ],
        'ancien' => [
            'label' => 'Ancien accueil',
            'fields' => [
                'hero_eyebrow', 'hero_eyebrow_size', 'hero_title', 'hero_subtitle',
                'cta_primary_label', 'cta_primary_target', 'cta_secondary_label', 'cta_secondary_target',
            ],
        ],
    ];

    /** @return array<string, string> cle de l'onglet => libelle */
    public static function labels(): array
    {
        return array_map(fn (array $tab): string => $tab['label'], self::TABS);
    }

    /** @return array<string, list<string>> cle de l'onglet => champs du formulaire */
    public static function fields(): array
    {
        return array_map(fn (array $tab): array => $tab['fields'], self::TABS);
    }

    /** Onglet d'un champ ("theme_colors.primary" appartient a "theme_colors"). */
    public static function tabFor(string $key): ?string
    {
        $field = explode('.', $key)[0];

        foreach (self::TABS as $tab => $definition) {
            if (in_array($field, $definition['fields'], true)) {
                return $tab;
            }
        }

        return null;
    }

    /**
     * Onglet a ouvrir : celui de la premiere erreur, sinon « Thème et couleurs » quand l'enregistrement
     * vient de signaler des couleurs a surveiller, sinon le premier.
     *
     * @param  list<string>  $errorKeys
     */
    public static function initial(array $errorKeys, bool $hasWarnings = false): string
    {
        foreach ($errorKeys as $key) {
            $tab = self::tabFor($key);

            if ($tab !== null) {
                return $tab;
            }
        }

        return $hasWarnings ? 'theme' : self::DEFAULT;
    }
}
