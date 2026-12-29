<?php

use App\Models\Slider;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** L'image d'un slider vit dans la mediatheque : l'ancien chemin est supprime. */
return new class extends Migration
{
    public function up(): void
    {
        $orphans = DB::table('sliders')
            ->where('image', '!=', '')
            ->whereNotIn('id', DB::table('mediables')->where('mediable_type', Slider::class)->select('mediable_id'))
            ->get(['id', 'image']);

        if ($orphans->isNotEmpty()) {
            throw new RuntimeException('Migration interrompue, images non rattachees : '
                .$orphans->map(fn ($slider) => "slider #{$slider->id} ({$slider->image})")->implode(', '));
        }

        Schema::table('sliders', fn (Blueprint $table) => $table->dropColumn('image'));
    }

    public function down(): void
    {
        Schema::table('sliders', fn (Blueprint $table) => $table->string('image')->nullable());

        $paths = DB::table('mediables')
            ->join('media', 'media.id', '=', 'mediables.media_id')
            ->where('mediables.mediable_type', Slider::class)
            ->orderByDesc('mediables.order')
            ->get(['mediables.mediable_id', 'media.path']);

        // Ordre decroissant : la premiere image du slider est ecrite en dernier.
        foreach ($paths as $row) {
            DB::table('sliders')->where('id', $row->mediable_id)->update(['image' => $row->path]);
        }
    }
};
