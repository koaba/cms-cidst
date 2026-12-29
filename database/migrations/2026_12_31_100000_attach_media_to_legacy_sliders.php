<?php

use App\Models\Slider;
use App\Services\MediaDimensionsReader;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Les sliders sont lus par la mediatheque : ceux qui n'ont qu'un chemin dans
 * la colonne image recoivent leur Media. La colonne reste en place.
 */
return new class extends Migration
{
    public function up(): void
    {
        $disk = Storage::disk('public');
        $sliders = DB::table('sliders')
            ->where('image', '!=', '')
            ->whereNotIn('id', DB::table('mediables')->where('mediable_type', Slider::class)->select('mediable_id'))
            ->get(['id', 'image']);

        // Tout est verifie avant la premiere ecriture.
        $missing = $sliders->reject(fn ($slider) => $disk->exists($slider->image)
            || DB::table('media')->where('path', $slider->image)->exists());

        if ($missing->isNotEmpty()) {
            throw new RuntimeException('Migration interrompue, fichiers introuvables : '
                .$missing->map(fn ($slider) => "slider #{$slider->id} ({$slider->image})")->implode(', '));
        }

        DB::transaction(function () use ($sliders, $disk) {
            foreach ($sliders as $slider) {
                $mediaId = DB::table('media')->where('path', $slider->image)->value('id')
                    ?? DB::table('media')->insertGetId([
                        'type' => 'image',
                        'path' => $slider->image,
                        'original_name' => basename($slider->image),
                        'mime_type' => $disk->mimeType($slider->image) ?: 'application/octet-stream',
                        'size' => $disk->size($slider->image),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ] + MediaDimensionsReader::read($slider->image));

                DB::table('mediables')->insert([
                    'media_id' => $mediaId,
                    'mediable_id' => $slider->id,
                    'mediable_type' => Slider::class,
                    'order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    /** Les rattachements restent : la colonne image n'a pas ete modifiee. */
    public function down(): void {}
};
