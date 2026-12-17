<?php

use App\Models\SiteSetting;
use App\Services\Backup\FileMirror;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/**
 * Lot B6c : copie miroir sans code, restauration des fichiers avec code a chaque fois.
 * Fonctions globales : prefixe cm.
 */
function cmRequest(): ?string
{
    return app(FileMirror::class)->state()['request'];
}

/** Formulaire "Restaurer" de la section miroir, tel que rendu sur la page Sauvegardes. */
function cmRestoreForm(string $html): string
{
    $action = preg_quote(route('admin.backups.mirror.restore'), '~');
    preg_match('~<form[^>]*action="'.$action.'".*?</form>~s', $html, $form);

    return $form[0] ?? '';
}

beforeEach(function () {
    $this->cmRoot = sys_get_temp_dir().'/cm-'.uniqid();
    config(['backup.path' => $this->cmRoot.'/out', 'backup.mirror.path' => $this->cmRoot.'/miroir']);
    setDeleteCode('4242');
    $this->admin = adminUser();
});

afterEach(fn () => File::deleteDirectory($this->cmRoot));

it('separe la copie (libre) et la restauration (code a chaque fois)', function () {
    expect(Route::getRoutes()->getByName('admin.backups.mirror'))->toBeNull()
        ->and(config('protection.libres'))->toHaveKey('admin.backups.mirror.copy')
        ->and(config('protection.libres'))->not->toHaveKey('admin.backups.mirror')
        ->and(config('protection.routes')['admin.backups.mirror.restore'] ?? null)->toBe('toujours')
        ->and(Route::getRoutes()->getByName('admin.backups.mirror.restore')->gatherMiddleware())->toContain('confirm.delete');
});

it('refuse la restauration sans code ou avec un code faux', function (array $data) {
    $this->actingAs($this->admin)->post(route('admin.backups.mirror.restore'), $data)
        ->assertRedirect()
        ->assertSessionHasErrors('delete_code');

    expect(cmRequest())->toBeNull();
})->with([
    'sans code' => [[]],
    'code faux' => [['delete_code' => '0000']],
]);

it('accepte la restauration avec le bon code', function () {
    $this->actingAs($this->admin)->post(route('admin.backups.mirror.restore'), ['delete_code' => '4242'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    expect(cmRequest())->toBe(FileMirror::RESTORE);
});

it('redemande le code a chaque restauration', function () {
    $this->actingAs($this->admin)->post(route('admin.backups.mirror.restore'), ['delete_code' => '4242']);
    File::deleteDirectory($this->cmRoot.'/miroir');

    $this->actingAs($this->admin)->post(route('admin.backups.mirror.restore'))
        ->assertSessionHasErrors('delete_code');

    expect(cmRequest())->toBeNull();
});

it('copie sans code', function () {
    $this->actingAs($this->admin)->post(route('admin.backups.mirror.copy'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    expect(cmRequest())->toBe(FileMirror::SYNC);
});

it('ne permet pas de demander une restauration par la route de copie', function () {
    $this->actingAs($this->admin)->post(route('admin.backups.mirror.copy'), ['action' => 'restore']);

    expect(cmRequest())->toBe(FileMirror::SYNC);
});

it('ouvre la fenetre avec le champ de code sur le bouton Restaurer', function () {
    $html = $this->actingAs($this->admin)->get(route('admin.backups.index'))->assertOk()->getContent();

    expect(cmRestoreForm($html))
        ->toContain('name="delete_code"')
        ->toContain('data-title="Confirmer la restauration des fichiers"')
        ->not->toContain('confirm(');
});

it('garde une fenetre de confirmation, sans champ de code, tant qu aucun code n est defini', function () {
    SiteSetting::current()->forceFill(['delete_code_hash' => null])->save();

    $html = $this->actingAs($this->admin)->get(route('admin.backups.index'))->assertOk()->getContent();

    expect(cmRestoreForm($html))
        ->toContain('data-code-guard')
        ->toContain('data-title="Confirmer la restauration des fichiers"')
        ->not->toContain('name="delete_code"');
});
