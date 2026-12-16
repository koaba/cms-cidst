<?php

namespace Tests\Support;

use App\Services\Festival\FestivalCalendar;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Calendrier des fetes pour le rejeu de la suite (scripts/rejouer-fetes.ps1) : le jour courant est lu comme
 * $jour. Une autre date, ou une horloge fixee par le test, passe sans changement.
 */
class JourDeFeteCalendar extends FestivalCalendar
{
    /** @param  array<string, array<string, mixed>>  $festivals */
    public function __construct(array $festivals, private readonly DateTimeImmutable $jour)
    {
        parent::__construct($festivals);
    }

    public function activeOn(DateTimeInterface $date): ?string
    {
        $aujourdhui = ! Carbon::hasTestNow() && $date->format('Y-m-d') === Carbon::now()->format('Y-m-d');

        return parent::activeOn($aujourdhui ? $this->jour : $date);
    }
}
