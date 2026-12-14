<?php

namespace App\Services\PageBuilder;

use App\Blocks\Design\DesignOptions;
use InvalidArgumentException;

/**
 * Métadonnées de formulaire des types de blocs editables dans le Page Builder.
 *
 * La validation reste dans les classes App\Blocks\Rules\* : ce catalogue ne
 * decrit que l'affichage. Un test de coherence impose que les cles des champs
 * soient celles des regles (hors champs media), pour eviter toute derive.
 * Les cles sont celles deja stockees dans page_blocks.data.
 *
 * Cle `media` : un seul media (image, video). Cle `mediaMultiple` : une liste
 * ordonnee d'images, avec alt et legende par image (galerie). Cle `showWhen`
 * d'un champ : il n'est affiche que si les autres champs ont ces valeurs.
 *
 * Les options d'apparence vivent dans la section facultative `design`, decrite
 * a part de `fields` et `defaults` : elles sont stockees dans data.design
 * (jamais dans data.style) et absentes tant que l'utilisateur n'en choisit pas.
 */
final class BlockFieldCatalog
{
    /** Options d'apparence (cles de DesignOptions) proposees par type de bloc ; doit suivre les regles du bloc. */
    private const DESIGN = [
        'texte' => ['align', 'width', 'padding', 'background'],
        'pdf' => ['align', 'width', 'padding', 'background'],
        'sliders' => ['width', 'padding', 'background'],
    ];

    private const DEFINITIONS = [
        'texte' => [
            'creatable' => true,
            'defaults' => ['title' => '', 'content' => ''],
            'fields' => [
                ['key' => 'title', 'type' => 'text', 'label' => 'Titre', 'max' => 255],
                ['key' => 'content', 'type' => 'textarea', 'label' => 'Contenu', 'required' => true],
            ],
        ],
        'banniere_hero' => [
            'creatable' => true,
            'media' => true,
            'mediaOptionalWhen' => ['fond' => 'uni'],
            'defaults' => [
                'titre' => '', 'sous_titre' => '', 'bouton_texte' => '', 'bouton_url' => '',
                'overlay_opacity' => 40, 'alt' => '', 'fond' => 'image', 'surtitre' => '',
            ],
            'fields' => [
                ['key' => 'fond', 'type' => 'select', 'label' => 'Fond de la bannière', 'options' => [
                    ['value' => 'image', 'label' => 'Image de fond'],
                    ['value' => 'uni', 'label' => 'Fond uni (sans image)'],
                ]],
                ['key' => 'surtitre', 'type' => 'text', 'label' => 'Surtitre', 'max' => 100, 'help' => 'Petit texte en capitales au-dessus du titre, par exemple « Bienvenue ». Facultatif.'],
                ['key' => 'titre', 'type' => 'text', 'label' => 'Titre', 'required' => true, 'max' => 255],
                ['key' => 'sous_titre', 'type' => 'text', 'label' => 'Sous-titre', 'max' => 500],
                ['key' => 'bouton_texte', 'type' => 'text', 'label' => 'Texte du bouton', 'max' => 100],
                ['key' => 'bouton_url', 'type' => 'text', 'label' => 'Lien du bouton', 'help' => 'URL complète, par exemple https://exemple.org/contact'],
                ['key' => 'overlay_opacity', 'type' => 'number', 'label' => 'Opacité du voile (%)', 'min' => 0, 'max' => 100],
                ['key' => 'alt', 'type' => 'text', 'label' => 'Texte alternatif de l\'image', 'max' => 255, 'help' => 'Décrit l\'image pour les lecteurs d\'écran et le référencement.'],
            ],
        ],
        'image' => [
            'creatable' => true,
            'media' => true,
            'defaults' => ['alt' => '', 'caption' => ''],
            'fields' => [
                ['key' => 'alt', 'type' => 'text', 'label' => 'Texte alternatif', 'max' => 255, 'help' => "D\u{00E9}crit l'image pour les lecteurs d'\u{00E9}cran et le r\u{00E9}f\u{00E9}rencement."],
                ['key' => 'caption', 'type' => 'text', 'label' => "L\u{00E9}gende", 'max' => 255],
            ],
        ],
        'bouton' => [
            'creatable' => true,
            'defaults' => ['label' => '', 'url' => '', 'style' => 'primaire', 'new_tab' => false],
            'fields' => [
                ['key' => 'label', 'type' => 'text', 'label' => 'Texte du bouton', 'required' => true, 'max' => 100],
                ['key' => 'url', 'type' => 'text', 'label' => 'Lien', 'required' => true, 'max' => 255, 'help' => 'Lien interne (/contact) ou externe (https://...).'],
                ['key' => 'style', 'type' => 'select', 'label' => 'Style', 'options' => [
                    ['value' => 'primaire', 'label' => 'Primaire'],
                    ['value' => 'secondaire', 'label' => 'Secondaire'],
                    ['value' => 'outline', 'label' => 'Contour'],
                ]],
                ['key' => 'new_tab', 'type' => 'checkbox', 'label' => 'Ouvrir dans un nouvel onglet'],
            ],
        ],
        'citation' => [
            'creatable' => true,
            'defaults' => ['content' => '', 'author' => ''],
            'fields' => [
                ['key' => 'content', 'type' => 'textarea', 'label' => 'Citation', 'required' => true],
                ['key' => 'author', 'type' => 'text', 'label' => 'Auteur', 'max' => 255],
            ],
        ],
        'separateur' => [
            'creatable' => true,
            'defaults' => ['style' => 'fin'],
            'fields' => [
                ['key' => 'style', 'type' => 'select', 'label' => 'Épaisseur', 'options' => [
                    ['value' => 'fin', 'label' => 'Fin'],
                    ['value' => 'epais', 'label' => 'Épais'],
                ]],
            ],
        ],
        'section_fond' => [
            'creatable' => true,
            'defaults' => [
                'title' => '', 'text' => '', 'bg_color' => 'gray',
                'button_label' => '', 'button_url' => '', 'button_new_tab' => false,
            ],
            'fields' => [
                ['key' => 'title', 'type' => 'text', 'label' => 'Titre', 'max' => 255],
                ['key' => 'text', 'type' => 'textarea', 'label' => 'Texte', 'required' => true],
                ['key' => 'bg_color', 'type' => 'select', 'label' => 'Couleur de fond', 'options' => [
                    ['value' => 'gray', 'label' => 'Gris clair'],
                    ['value' => 'blue', 'label' => 'Bleu'],
                    ['value' => 'dark', 'label' => 'Sombre'],
                ]],
                ['key' => 'button_label', 'type' => 'text', 'label' => 'Texte du bouton', 'max' => 100],
                ['key' => 'button_url', 'type' => 'text', 'label' => 'Lien du bouton', 'max' => 255, 'help' => 'Lien interne (/contact) ou externe (https://...).'],
                ['key' => 'button_new_tab', 'type' => 'checkbox', 'label' => 'Ouvrir le bouton dans un nouvel onglet'],
            ],
        ],
        'video' => [
            'creatable' => true,
            'media' => true,
            'mediaKind' => 'video',
            'mediaWhen' => ['source_type' => 'upload'],
            'defaults' => ['title' => '', 'source_type' => 'upload', 'url' => ''],
            'fields' => [
                ['key' => 'title', 'type' => 'text', 'label' => 'Titre', 'max' => 255],
                ['key' => 'source_type', 'type' => 'select', 'label' => 'Source de la vidéo', 'options' => [
                    ['value' => 'upload', 'label' => 'Vidéo de la médiathèque (MP4, WebM)'],
                    ['value' => 'url', 'label' => 'Lien YouTube ou Vimeo'],
                ]],
                ['key' => 'url', 'type' => 'text', 'label' => 'Lien de la vidéo', 'max' => 255, 'help' => 'Utilisé seulement avec la source « Lien YouTube ou Vimeo ».'],
            ],
        ],
        'galerie' => [
            'creatable' => true,
            'mediaMultiple' => true,
            'defaults' => ['layout' => 'grid', 'autoplay' => false, 'autoplay_interval' => 4],
            'fields' => [
                ['key' => 'layout', 'type' => 'select', 'label' => 'Présentation', 'options' => [
                    ['value' => 'grid', 'label' => 'Grille'],
                    ['value' => 'carousel', 'label' => 'Carrousel'],
                ]],
                ['key' => 'autoplay', 'type' => 'checkbox', 'label' => 'Défilement automatique', 'showWhen' => ['layout' => 'carousel']],
                ['key' => 'autoplay_interval', 'type' => 'number', 'label' => 'Durée d\'affichage (secondes)', 'min' => 2, 'max' => 30, 'showWhen' => ['layout' => 'carousel']],
            ],
        ],
        'pdf' => [
            'creatable' => true,
            'defaults' => ['title' => '', 'pdf_document_id' => ''],
            'fields' => [
                ['key' => 'title', 'type' => 'text', 'label' => 'Titre', 'max' => 255],
                ['key' => 'pdf_document_id', 'type' => 'select', 'label' => 'Document PDF', 'required' => true, 'optionsFrom' => 'pdf_documents', 'help' => 'Choisissez un document existant ou envoyez-en un nouveau avec le formulaire ci-dessous.'],
            ],
        ],
        'colonnes' => [
            'creatable' => true,
            'container' => 'columns',
            'defaults' => ['title' => '', 'column_count' => 2, 'etiquette' => ''],
            'fields' => [
                ['key' => 'etiquette', 'type' => 'text', 'label' => 'Petit titre', 'max' => 100, 'help' => 'Court libellé au-dessus du titre, par exemple « Notre mission ». Le préfixe « // » est ajouté automatiquement. Facultatif.'],
                ['key' => 'title', 'type' => 'text', 'label' => 'Titre', 'max' => 255],
                ['key' => 'column_count', 'type' => 'number', 'label' => 'Nombre de colonnes', 'required' => true, 'min' => 2, 'max' => 6, 'help' => 'Réduire le nombre de colonnes exige de vider d\'abord les colonnes retirées.'],
            ],
        ],
        'accordeon' => [
            'creatable' => true,
            'container' => 'accordion',
            'defaults' => ['title' => ''],
            'fields' => [
                ['key' => 'title', 'type' => 'text', 'label' => 'Titre', 'max' => 255],
            ],
            'itemFields' => [
                ['key' => 'title', 'type' => 'text', 'label' => 'Titre de l\'item', 'required' => true, 'max' => 255],
            ],
            'note' => 'Les items (titre + contenu) se gèrent dans le bloc.',
        ],
        'sliders' => [
            'creatable' => true,
            'defaults' => ['etiquette' => '', 'max_slides' => 5, 'autoplay' => true, 'autoplay_interval' => 5],
            'fields' => [
                ['key' => 'etiquette', 'type' => 'text', 'label' => 'Petit titre', 'max' => 100, 'help' => 'Court libellé au-dessus du titre, par exemple « Notre mission ». Le préfixe « // » est ajouté automatiquement. Facultatif.'],
                ['key' => 'max_slides', 'type' => 'number', 'label' => 'Nombre maximum de diapositives', 'min' => 1, 'max' => 10, 'help' => 'Les sliders actifs sont repris dans l\'ordre défini dans Administration > Sliders.'],
                ['key' => 'autoplay', 'type' => 'checkbox', 'label' => 'Défilement automatique'],
                ['key' => 'autoplay_interval', 'type' => 'number', 'label' => 'Durée d\'affichage (secondes)', 'min' => 2, 'max' => 30, 'showWhen' => ['autoplay' => true]],
            ],
            'note' => 'Aucun contenu à saisir ici : le bloc affiche les sliders actifs du site.',
        ],
    ];

    /**
     * Forme d'une definition : creatable, container, media, mediaMultiple, mediaKind, mediaWhen, mediaOptionalWhen (media facultatif a la creation quand ces champs ont ces valeurs), defaults, fields, itemFields (items d'un accordeon), design, note.
     * Le type n'est pas detaille : au-dela d'une dizaine de definitions, PHPStan generalise la constante DEFINITIONS
     * et refuse la forme exacte (return.type).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $all = [];

        foreach (array_keys(self::DEFINITIONS) as $type) {
            $all[$type] = self::for($type);
        }

        return $all;
    }

    /** @return array<string, mixed> */
    public static function for(string $type): array
    {
        $definition = self::DEFINITIONS[$type]
            ?? throw new InvalidArgumentException("Type « {$type} » absent du catalogue du Page Builder.");

        if (isset(self::DESIGN[$type])) {
            $definition['design'] = ['fields' => DesignOptions::fields(self::DESIGN[$type])];
        }

        return $definition;
    }
}
