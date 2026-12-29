<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** L'image de partage vit dans og_media_id : l'ancien chemin est supprime. */
return new class extends Migration
{
    public function up(): void
    {
        $orphans = DB::table('seo_metas')
            ->whereNull('og_media_id')->whereNotNull('og_image')->where('og_image', '!=', '')
            ->get(['id', 'og_image']);

        if ($orphans->isNotEmpty()) {
            throw new RuntimeException('Migration interrompue, images non rattachees : '
                .$orphans->map(fn ($meta) => "seo_metas #{$meta->id} ({$meta->og_image})")->implode(', '));
        }

        Schema::table('seo_metas', fn (Blueprint $table) => $table->dropColumn('og_image'));
    }

    public function down(): void
    {
        Schema::table('seo_metas', fn (Blueprint $table) => $table->string('og_image')->nullable());

        foreach (DB::table('seo_metas')->whereNotNull('og_media_id')->get(['id', 'og_media_id']) as $meta) {
            DB::table('seo_metas')->where('id', $meta->id)->update([
                'og_image' => DB::table('media')->where('id', $meta->og_media_id)->value('path'),
            ]);
        }
    }
};
