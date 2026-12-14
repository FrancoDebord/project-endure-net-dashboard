<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rattachement Cohorte B : un ménage visité (Form 10 avec retrait) sans avoir été sélectionné peut être
 * rattaché à la sélection, hors tirage, avec un motif. Colonne uniquement ajoutée (NULL pour toutes les
 * lignes existantes) : les sélections existantes ne changent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cb_selected_households', function (Blueprint $table) {
            // motif du rattachement hors tirage ; NULL = ménage tiré au sort
            $table->string('attach_reason', 120)->nullable()->after('replaces_id');
        });
    }

    public function down(): void
    {
        Schema::table('cb_selected_households', function (Blueprint $table) {
            $table->dropColumn('attach_reason');
        });
    }
};
