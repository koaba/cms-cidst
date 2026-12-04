<?php

use App\Models\Article;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

function pdfLimiteAdmin(): User
{
    Role::findOrCreate('Super Admin');
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');

    return $admin;
}

function pdfLimiteEnvoi(int $kilooctets)
{
    $article = Article::factory()->create();

    return test()->actingAs(pdfLimiteAdmin())->put(route('admin.articles.update', $article), [
        'title' => $article->title,
        'content' => $article->content,
        'pdfs' => [UploadedFile::fake()->create('gros.pdf', $kilooctets, 'application/pdf')],
    ]);
}

beforeEach(fn () => Storage::fake('public'));

it('fixe la limite d\'envoi des PDF a 40 Mo par defaut', function () {
    expect(config('media.max_pdf_upload_kb'))->toBe(40960);
});

it('accepte un PDF de 15 Mo', function () {
    pdfLimiteEnvoi(15360)->assertSessionHasNoErrors();
});

it('accepte un PDF exactement a la limite', function () {
    pdfLimiteEnvoi(40960)->assertSessionHasNoErrors();
});

it('refuse un PDF d\'un Ko au-dela de la limite', function () {
    pdfLimiteEnvoi(40961)->assertSessionHasErrors('pdfs.0');
});

it('lit la limite dans la configuration', function () {
    config(['media.max_pdf_upload_kb' => 5000]);

    pdfLimiteEnvoi(5001)->assertSessionHasErrors('pdfs.0');
});

it('affiche la limite configuree sur le formulaire de document PDF', function () {
    $html = test()->actingAs(pdfLimiteAdmin())->get(route('admin.pdf-documents.create'))->getContent();

    expect($html)->toContain('40 Mo max chacun');
});

it('transmet la limite de poids et la zone d\'erreurs rouges au formulaire de document PDF', function () {
    $html = test()->actingAs(pdfLimiteAdmin())->get(route('admin.pdf-documents.create'))->getContent();

    expect($html)
        ->toContain('data-max-size-kb="40960"')
        ->toContain('id="pdfs-errors" role="alert"');
});
