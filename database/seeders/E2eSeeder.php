<?php

namespace Database\Seeders;

use App\Models\SiteSetting;
use App\Services\SuperAdminCreator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Donnees des tests navigateur (Playwright, GitHub Actions). Les valeurs sont reprises dans tests/e2e/support.js.
 */
class E2eSeeder extends Seeder
{
    public function run(SuperAdminCreator $creator): void
    {
        // Mot de passe et code connus : jamais sur la base du poste ni en production.
        if (! app()->environment('e2e')) {
            throw new RuntimeException('E2eSeeder est reserve a APP_ENV=e2e.');
        }

        $creator->create('Admin E2E', 'e2e@example.test', 'mot-de-passe-e2e')
            ->update(['must_change_password' => false]);

        SiteSetting::current()->forceFill(['delete_code_hash' => Hash::make('4242')])->save();
    }
}
