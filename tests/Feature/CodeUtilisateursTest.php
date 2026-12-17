<?php

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

it('protege toutes les ecritures sur les utilisateurs', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(
        fn ($route) => str_starts_with((string) $route->getName(), 'admin.users.') && $route->methods()[0] !== 'GET'
    );

    expect($routes)->toHaveCount(4);

    $routes->each(fn ($route) => expect(implode(' ', $route->gatherMiddleware()))->toContain('confirm.delete'));
});

it('demande le code a chaque modification d un utilisateur', function () {
    setDeleteCode('4242');
    $admin = adminUser();
    $user = publicationUser();
    $data = ['name' => 'Un', 'email' => $user->email, 'role' => 'Publication'];

    $this->actingAs($admin)->put(route('admin.users.update', $user), $data + ['delete_code' => '4242'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->put(route('admin.users.update', $user), ['name' => 'Deux'] + $data)->assertSessionHasErrors('delete_code');

    expect($user->fresh()->name)->toBe('Un');
});

it('garde la saisie sans les mots de passe quand le code manque', function () {
    setDeleteCode('4242');
    publicationUser();

    $this->actingAs(adminUser())
        ->post(route('admin.users.store'), ['name' => 'Neuf', 'email' => 'neuf@example.test', 'password' => 'secret-123', 'role' => 'Publication'])
        ->assertSessionHasErrors('delete_code');

    $this->assertDatabaseMissing('users', ['email' => 'neuf@example.test']);
    expect(session()->getOldInput())->toHaveKey('name')->not->toHaveKey('password');
});

it('refuse de reinitialiser un mot de passe sans code', function () {
    setDeleteCode('4242');
    $user = publicationUser();
    $before = $user->password;

    $this->actingAs(adminUser())
        ->patch(route('admin.users.reset-password', $user), ['new_password' => 'secret-123'])
        ->assertSessionHasErrors('delete_code');

    expect($user->fresh()->password)->toBe($before);
});

it('demande le code au Super Admin qui change son e-mail', function () {
    setDeleteCode('4242');
    $admin = adminUser();
    $old = $admin->email;
    $data = ['name' => $admin->name, 'email' => 'autre@example.test'];

    $this->actingAs($admin)->patch(route('profile.update'), $data)->assertSessionHasErrors('delete_code');
    expect($admin->fresh()->email)->toBe($old);

    $this->actingAs($admin)->patch(route('profile.update'), $data + ['delete_code' => '4242'])->assertSessionHasNoErrors();
    expect($admin->fresh()->email)->toBe('autre@example.test');
});

it('ne demande rien pour le nom seul, ni au compte Publication', function () {
    setDeleteCode('4242');
    $admin = adminUser();
    $user = publicationUser();

    $this->actingAs($admin)->patch(route('profile.update'), ['name' => 'Nouveau', 'email' => $admin->email])->assertSessionHasNoErrors();
    $this->actingAs($user)->patch(route('profile.update'), ['name' => $user->name, 'email' => 'pub@example.test'])->assertSessionHasNoErrors();
});

it('ne demande rien tant qu aucun code n est defini', function () {
    $admin = adminUser();

    $this->actingAs($admin)->patch(route('profile.update'), ['name' => $admin->name, 'email' => 'libre@example.test'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->get(route('admin.users.create'))->assertOk()->assertDontSee('data-code-guard', false);
});

it('affiche la demande de code sur les formulaires concernes', function (string $route) {
    setDeleteCode('4242');
    publicationUser();
    $admin = adminUser();

    $this->actingAs($admin)->get(route($route, $route === 'admin.users.edit' ? $admin : []))->assertOk()
        ->assertSee('data-code-guard', false)
        ->assertSee('id="delete-dialog"', false);
})->with(['admin.users.index', 'admin.users.create', 'admin.users.edit', 'profile.edit']);
