<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Au debut d'un test, la transaction de RefreshDatabase vient de s'ouvrir : une ligne
 * de site_settings deja presente a ete validee avant lui. La garde nomme alors le test
 * precedent, au lieu de laisser echouer plus loin un test sans rapport. Elle ne supprime
 * rien et ne signale qu'une fois.
 */
final class GardeBaseVierge
{
    private string $precedent = 'aucun (migrations)';

    private bool $signale = false;

    public function verifier(string $test): void
    {
        $precedent = $this->precedent;
        $this->precedent = $test;

        if ($this->signale || DB::table('site_settings')->doesntExist()) {
            return;
        }

        $this->signale = true;

        throw new RuntimeException("Fuite dans site_settings avant {$test}. Test precedent : {$precedent}.");
    }
}
