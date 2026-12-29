<?php

namespace Tests;

use App\Services\Festival\FestivalCalendar;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\GardeBaseVierge;
use Tests\Support\JourDeFeteCalendar;

abstract class TestCase extends BaseTestCase
{
    private static ?GardeBaseVierge $gardeBase = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            (self::$gardeBase ??= new GardeBaseVierge)->verifier(static::class.' : '.$this->name());
        }

        $jour = (string) getenv('CIDST_JOUR_FETE');

        if ($jour !== '') {
            $this->simulerJourDeFete($jour);
        }
    }

    protected function simulerJourDeFete(string $jour): void
    {
        $this->app->instance(
            FestivalCalendar::class,
            new JourDeFeteCalendar((array) config('festivals.festivals', []), new DateTimeImmutable($jour)),
        );
    }
}
