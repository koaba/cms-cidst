<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Un article sans date n'est plus public : on date les anciens articles
     * publies avec leur date de creation pour ne perdre aucune adresse.
     */
    public function up(): void
    {
        DB::table('articles')
            ->where('is_published', true)
            ->whereNull('published_at')
            ->update(['published_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        // Irreversible : les dates ajoutees ne se distinguent pas des dates saisies.
    }
};
