<?php

namespace Tests;

use App\Services\Festival\FestivalCalendar;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\JourDeFeteCalendar;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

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
