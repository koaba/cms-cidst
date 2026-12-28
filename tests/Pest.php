<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

use App\Enums\UserRole;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * Authentifie un admin habilité (rôle "Super Admin") pour les tests Feature.
 *
 * RefreshDatabase vide la base entre chaque test, y compris la table des
 * rôles Spatie — le rôle "Super Admin" n'existe donc pas tant qu'on ne le
 * crée pas explicitement ici (firstOrCreate évite de le recréer en double
 * si plusieurs tests l'appellent dans le même run).
 */
function adminUser(): User
{
    Role::firstOrCreate(['name' => UserRole::SuperAdmin->value, 'guard_name' => 'web']);

    $user = User::factory()->create();
    $user->assignRole(UserRole::SuperAdmin);

    return $user;
}

/**
 * Authentifie un utilisateur au role "Publication" (acces restreint) pour les tests Feature.
 */
function publicationUser(): User
{
    Role::firstOrCreate(['name' => UserRole::Publication->value, 'guard_name' => 'web']);

    $user = User::factory()->create();
    $user->assignRole(UserRole::Publication);

    return $user;
}

/**
 * Definit le code de suppression (hache) dans les reglages du site.
 */
function setDeleteCode(string $code): void
{
    SiteSetting::current()->forceFill(['delete_code_hash' => Hash::make($code)])->save();
}

/**
 * Expression cron de la commande Artisan planifiee (null si elle n'est pas planifiee).
 * La console est chargee d'abord : routes/console.php n'est lu qu'a ce moment-la.
 */
function scheduledCron(string $command): ?string
{
    test()->artisan('schedule:list')->assertSuccessful();

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, $command));

    return $event?->expression;
}

/**
 * Trie les cles des tableaux associatifs (les listes gardent leur ordre) :
 * MySQL ne conserve pas l'ordre des cles d'une colonne JSON.
 */
function triParCles(array $data): array
{
    if (! array_is_list($data)) {
        ksort($data);
    }

    return array_map(fn ($value) => is_array($value) ? triParCles($value) : $value, $data);
}
