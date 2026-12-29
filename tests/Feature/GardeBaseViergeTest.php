<?php

use App\Models\SiteSetting;
use Tests\Support\GardeBaseVierge;

it('laisse passer une base vierge', function () {
    (new GardeBaseVierge)->verifier('premier');
})->throwsNoExceptions();

it('nomme le test precedent quand une ligne existe deja', function () {
    $garde = new GardeBaseVierge;
    $garde->verifier('premier');
    SiteSetting::create([]);

    expect(fn () => $garde->verifier('second'))
        ->toThrow(RuntimeException::class, 'Test precedent : premier.');
});

it('ne signale la fuite qu une fois', function () {
    $garde = new GardeBaseVierge;
    SiteSetting::create([]);

    expect(fn () => $garde->verifier('premier'))->toThrow(RuntimeException::class);

    $garde->verifier('second');
});
