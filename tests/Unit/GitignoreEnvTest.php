<?php

// Lot 0009 : un fichier .env.* du poste ne doit jamais pouvoir etre commite (des .env.bak-* l'ont ete le 14/12).
// On interroge git lui-meme (comportement reel), pas le texte du .gitignore.

function cidstGitIgnoreStatus(string $path): ?bool
{
    $racine = dirname(__DIR__, 2);
    $sortie = [];
    $code = 127;

    @exec('git -C '.escapeshellarg($racine).' check-ignore --no-index -q -- '.escapeshellarg($path).' 2>&1', $sortie, $code);

    return match ($code) {
        0 => true,
        1 => false,
        default => null, // git absent, exec desactive ou dossier qui n'est pas un depot
    };
}

it('ignore les fichiers d environnement du poste', function (string $fichier) {
    $statut = cidstGitIgnoreStatus($fichier);

    if ($statut === null) {
        $this->markTestSkipped('git indisponible ou dossier hors depot.');
    }

    expect($statut)->toBeTrue();
})->with(['.env', '.env.local', '.env.production', '.env.backup', '.env.bak-nouveau', '.env.bak-2026-12-16']);

it('laisse les modeles d environnement suivis par git', function (string $fichier) {
    $statut = cidstGitIgnoreStatus($fichier);

    if ($statut === null) {
        $this->markTestSkipped('git indisponible ou dossier hors depot.');
    }

    expect($statut)->toBeFalse();
})->with(['.env.example', '.env.production.example']);
