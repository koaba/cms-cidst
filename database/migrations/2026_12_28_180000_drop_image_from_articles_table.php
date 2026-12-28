<?php

use App\Services\MediaDimensionsReader;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * La couverture d'un article vit dans cover_media_id. Les anciennes images sont
 * d'abord rattachees a la mediatheque ; la colonne n'est supprimee qu'ensuite.
 */
return new class extends Migration
{
    public function up(): void
    {
        $disk = Storage::disk('public');
        $articles = DB::table('articles')
            ->whereNull('cover_media_id')->whereNotNull('image')->where('image', '!=', '')
            ->get(['id', 'image']);

        // Tout est verifie avant la premiere ecriture.
        $missing = $articles->reject(fn ($article) => $disk->exists($article->image)
            || DB::table('media')->where('path', $article->image)->exists());

        if ($missing->isNotEmpty()) {
            throw new RuntimeException('Migration interrompue, fichiers introuvables : '
                .$missing->map(fn ($article) => "article #{$article->id} ({$article->image})")->implode(', '));
        }

        DB::transaction(function () use ($articles, $disk) {
            foreach ($articles as $article) {
                $mediaId = DB::table('media')->where('path', $article->image)->value('id')
                    ?? DB::table('media')->insertGetId([
                        'type' => 'image',
                        'path' => $article->image,
                        'original_name' => basename($article->image),
                        'mime_type' => $disk->mimeType($article->image) ?: 'application/octet-stream',
                        'size' => $disk->size($article->image),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ] + MediaDimensionsReader::read($article->image));

                DB::table('articles')->where('id', $article->id)->update(['cover_media_id' => $mediaId]);
            }
        });

        Schema::table('articles', fn (Blueprint $table) => $table->dropColumn('image'));
    }

    public function down(): void
    {
        Schema::table('articles', fn (Blueprint $table) => $table->string('image')->nullable());

        foreach (DB::table('articles')->whereNotNull('cover_media_id')->get(['id', 'cover_media_id']) as $article) {
            DB::table('articles')->where('id', $article->id)->update([
                'image' => DB::table('media')->where('id', $article->cover_media_id)->value('path'),
            ]);
        }
    }
};
