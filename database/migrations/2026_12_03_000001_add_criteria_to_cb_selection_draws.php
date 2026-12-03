<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tirage ciblé Cohorte B : tirage au sort d'un ménage d'une grappe précise ayant un nombre précis de
 * moustiquaires disponibles. Les critères sont enregistrés avec le tirage (journal).
 * Colonne uniquement ajoutée (NULL pour tous les tirages existants) : les tirages existants ne changent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cb_selection_draws', function (Blueprint $table) {
            // {"village": …, "cluster": …, "nets": 3, "count": 1} — tirage ciblé ; NULL sinon
            $table->json('criteria')->nullable()->after('replaces_household');
        });
    }

    public function down(): void
    {
        Schema::table('cb_selection_draws', function (Blueprint $table) {
            $table->dropColumn('criteria');
        });
    }
};
