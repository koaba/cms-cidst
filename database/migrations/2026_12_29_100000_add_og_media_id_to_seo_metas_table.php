<?php

use App\Services\MediaDimensionsReader;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * L'image de partage devient un media (og_media_id). L'ancienne colonne
 * og_image est conservee : elle sera supprimee apres verification des donnees.
 */
return new class extends Migration
{
    public function up(): void
    {
        $disk = Storage::disk('public');
        $metas = DB::table('seo_metas')->whereNotNull('og_image')->where('og_image', '!=', '')->get(['id', 'og_image']);

        // Tout est verifie avant la premiere ecriture.
        $missing = $metas->reject(fn ($meta) => $disk->exists($meta->og_image)
            || DB::table('media')->where('path', $meta->og_image)->exists());

        if ($missing->isNotEmpty()) {
            throw new RuntimeException('Migration interrompue, fichiers introuvables : '
                .$missing->map(fn ($meta) => "seo_metas #{$meta->id} ({$meta->og_image})")->implode(', '));
        }

        Schema::table('seo_metas', function (Blueprint $table) {
            $table->foreignId('og_media_id')->nullable()->constrained('media')->nullOnDelete();
        });

        DB::transaction(function () use ($metas, $disk) {
            foreach ($metas as $meta) {
                $mediaId = DB::table('media')->where('path', $meta->og_image)->value('id')
                    ?? DB::table('media')->insertGetId([
                        'type' => 'image',
                        'path' => $meta->og_image,
                        'original_name' => basename($meta->og_image),
                        'mime_type' => $disk->mimeType($meta->og_image) ?: 'application/octet-stream',
                        'size' => $disk->size($meta->og_image),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ] + MediaDimensionsReader::read($meta->og_image));

                DB::table('seo_metas')->where('id', $meta->id)->update(['og_media_id' => $mediaId]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('seo_metas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('og_media_id');
        });
    }
};
