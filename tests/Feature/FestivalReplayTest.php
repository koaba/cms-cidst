<?php

use App\Services\Festival\FestivalCalendar;
use App\Services\Festival\FestivalSettings;
use Illuminate\Support\Carbon;
use Tests\Support\JourDeFeteCalendar;

// Lot A7c : la variable CIDST_JOUR_FETE fait croire au module des fetes qu'on est un autre jour, pour rejouer
// la suite sous chaque theme de fete. Seul "aujourd'hui" est remplace : l'horloge de l'application ne bouge pas.

beforeEach(function () {
    Carbon::setTestNow();
    config(['festivals.enabled' => true]);
});

afterEach(fn () => Carbon::setTestNow());

function frtCle(?DateTimeInterface $date = null): ?string
{
    return app(FestivalSettings::class)->activeKey($date);
}

it('branche le calendrier de rejeu seulement si CIDST_JOUR_FETE est definie', function () {
    $jour = (string) getenv('CIDST_JOUR_FETE');
    $calendrier = app(FestivalCalendar::class);

    expect($calendrier::class)->toBe($jour === '' ? FestivalCalendar::class : JourDeFeteCalendar::class);
});

it('remplace le jour courant par la date demandee', function (string $jour, string $cle) {
    $this->simulerJourDeFete($jour);

    expect(frtCle())->toBe($cle);
})->with([
    'Noel' => ['2026-12-20', 'noel'],
    'Nouvel An' => ['2026-12-31', 'nouvelan'],
    'Paques' => ['2027-03-25', 'paques'],
    'Pentecote' => ['2027-05-14', 'pentecote'],
    'Independance' => ['2027-06-20', 'independance'],
]);

it('laisse intacte une date passee explicitement', function () {
    $this->simulerJourDeFete('2026-12-20');

    expect(frtCle(new DateTimeImmutable('2030-07-15')))->toBeNull()
        ->and(frtCle(new DateTimeImmutable('2030-12-31')))->toBe('nouvelan');
});

it('laisse la priorite a un test qui fixe sa propre date', function () {
    $this->simulerJourDeFete('2026-12-20');
    Carbon::setTestNow('2026-07-15 12:00:00');

    expect(frtCle())->toBeNull();
});

it('ne deplace pas l horloge de l application', function () {
    $this->simulerJourDeFete('2030-07-15');

    expect(Carbon::hasTestNow())->toBeFalse()
        ->and(now()->format('Y-m-d'))->not->toBe('2030-07-15');
});
