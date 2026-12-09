<?php

$phpstanNeon = fn (): string => (string) file_get_contents(dirname(__DIR__, 2).'/phpstan.neon');

it('laisse a phpstan un delai large par processus pour un poste lent', function () use ($phpstanNeon) {
    expect($phpstanNeon())->toMatch('/processTimeout:\s*\d{4,}/');
});

it('limite phpstan a deux processus pour un poste de 2 coeurs et 4 Go', function () use ($phpstanNeon) {
    expect($phpstanNeon())->toMatch('/maximumNumberOfProcesses:\s*2\b/');
});
