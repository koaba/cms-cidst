<?php

use App\Blocks\Design\DesignOptions;

it('decrit les quatre options d apparence dans un ordre stable', function () {
    expect(DesignOptions::keys())->toBe(['align', 'width', 'padding', 'background']);
});

it('liste les valeurs permises de chaque option', function () {
    expect(DesignOptions::values('align'))->toBe(['left', 'center', 'right'])
        ->and(DesignOptions::values('width'))->toBe(['narrow', 'medium'])
        ->and(DesignOptions::values('padding'))->toBe(['sm', 'md', 'lg'])
        ->and(DesignOptions::values('background'))->toBe(['surface', 'soft', 'primary']);
});

it('construit la description du champ pour le builder avec un choix par defaut vide', function () {
    $field = DesignOptions::field('width');

    expect($field['key'])->toBe('width')
        ->and($field['type'])->toBe('select')
        ->and($field['label'])->toBe('Largeur du contenu')
        ->and(array_column($field['options'], 'value'))->toBe(['', 'narrow', 'medium'])
        ->and($field['options'][0]['label'])->not->toBe('');
});

it('construit la regle de validation depuis les valeurs permises', function () {
    expect(DesignOptions::rule('padding'))->toBe('nullable|in:sm,md,lg');
});

it('construit plusieurs champs dans l ordre demande', function () {
    expect(array_column(DesignOptions::fields(['background', 'align']), 'key'))->toBe(['background', 'align']);
});

it('refuse une option inconnue', function () {
    DesignOptions::field('inconnue');
})->throws(InvalidArgumentException::class);
