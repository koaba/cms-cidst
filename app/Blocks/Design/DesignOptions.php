<?php

namespace App\Blocks\Design;

use InvalidArgumentException;

/**
 * Source UNIQUE des options d'apparence des blocs (stockees dans data.design).
 *
 * Les valeurs permises ne sont ecrites qu'ici : les regles de validation
 * (HasDesignRules) et la description envoyee au builder (BlockFieldCatalog)
 * en derivent. Les classes CSS correspondantes vivent dans la vue
 * components/block-design.blade.php, car le build Tailwind public ne scanne
 * pas app/ ; BlockDesignOptionsTest verifie que chaque valeur a sa classe.
 *
 * Ajouter une option : l'ajouter ici, ajouter ses classes dans la vue du
 * composant, puis la declarer pour chaque bloc concerne (regles + catalogue).
 */
final class DesignOptions
{
    private const OPTIONS = [
        'align' => [
            'label' => 'Alignement du texte',
            'values' => ['left' => 'Gauche', 'center' => 'Centré', 'right' => 'Droite'],
        ],
        'width' => [
            'label' => 'Largeur du contenu',
            'values' => ['narrow' => 'Étroite', 'medium' => 'Moyenne'],
        ],
        'padding' => [
            'label' => 'Espacement vertical',
            'values' => ['sm' => 'Réduit', 'md' => 'Moyen', 'lg' => 'Large'],
        ],
        'background' => [
            'label' => 'Fond',
            'values' => ['surface' => 'Surface du thème', 'soft' => 'Teinte douce', 'primary' => 'Couleur principale'],
        ],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::OPTIONS);
    }

    /** @return list<string> */
    public static function values(string $key): array
    {
        return array_keys(self::definition($key)['values']);
    }

    public static function rule(string $key): string
    {
        return 'nullable|in:'.implode(',', self::values($key));
    }

    /** @return array{key: string, type: string, label: string, options: list<array{value: string, label: string}>} */
    public static function field(string $key): array
    {
        $definition = self::definition($key);
        $options = [['value' => '', 'label' => 'Par défaut']];

        foreach ($definition['values'] as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        return ['key' => $key, 'type' => 'select', 'label' => $definition['label'], 'options' => $options];
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{key: string, type: string, label: string, options: list<array{value: string, label: string}>}>
     */
    public static function fields(array $keys): array
    {
        return array_map(fn (string $key) => self::field($key), $keys);
    }

    /** @return array{label: string, values: array<string, string>} */
    private static function definition(string $key): array
    {
        return self::OPTIONS[$key]
            ?? throw new InvalidArgumentException("Option d'apparence inconnue : {$key}.");
    }
}
