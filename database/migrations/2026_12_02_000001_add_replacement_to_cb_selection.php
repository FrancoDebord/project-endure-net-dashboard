<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remplacement d'un ménage Cohorte B indisponible par un autre ménage du même village, de la même grappe
 * (et si possible avec le même nombre de moustiquaires). Colonnes uniquement ajoutées : les sélections
 * existantes ne sont pas modifiées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cb_selected_households', function (Blueprint $table) {
            // id de la ligne (ménage libéré) que ce ménage remplace
            $table->unsignedBigInteger('replaces_id')->nullable()->after('batch')->index();
        });
        Schema::table('cb_selection_draws', function (Blueprint $table) {
            // tirage de remplacement : ménage remplacé (batch = 0 pour ne pas décaler la numérotation des compléments)
            $table->string('replaces_household', 40)->nullable()->after('batch');
        });
    }

    public function down(): void
    {
        Schema::table('cb_selected_households', function (Blueprint $table) {
            $table->dropIndex(['replaces_id']);
            $table->dropColumn('replaces_id');
        });
        Schema::table('cb_selection_draws', function (Blueprint $table) {
            $table->dropColumn('replaces_household');
        });
    }
};
