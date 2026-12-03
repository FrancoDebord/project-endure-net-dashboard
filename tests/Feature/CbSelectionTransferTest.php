<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Transfert ponctuel des tirages Cohorte B : export local → import en ligne (base SQLite en mémoire) */
class CbSelectionTransferTest extends TestCase
{
    use RefreshDatabase;

    private function seedSelection(int $userId): void
    {
        DB::table('cb_selection_plans')->insert(['id' => 17, 'timepoint' => 'suivi6', 'arm' => '1', 'target_nets' => 30, 'spread_clusters' => 1, 'created_by' => $userId]);
        DB::table('cb_selection_draws')->insert(['id' => 9, 'plan_id' => 17, 'timepoint' => 'suivi6', 'arm' => '1', 'batch' => 1, 'seed' => 864833825,
            'need_nets' => 30, 'reserve' => 0, 'spread_clusters' => 1, 'pool' => '[{"id":"A","cluster":"G1","nets":2}]', 'picked' => '["A"]', 'created_by' => $userId]);
        DB::table('cb_selected_households')->insert([
            ['id' => 1, 'plan_id' => 17, 'timepoint' => 'suivi6', 'arm' => '1', 'household_id' => 'A', 'rank' => 1, 'batch' => 1, 'replaces_id' => null, 'nets_planned' => 2,
             'released_at' => '2026-12-02 10:00:00', 'release_reason' => 'Remplacé — Ménage indisponible', 'released_by' => $userId, 'created_by' => $userId],
            ['id' => 2, 'plan_id' => 17, 'timepoint' => 'suivi6', 'arm' => '1', 'household_id' => 'B', 'rank' => 1, 'batch' => 0, 'replaces_id' => 1, 'nets_planned' => 2,
             'released_at' => null, 'release_reason' => null, 'released_by' => null, 'created_by' => $userId],
        ]);
    }

    public function test_export_then_import_keeps_ids_and_remaps_users_by_email(): void
    {
        $file = storage_path('framework/testing/cb-export-test.json');
        @mkdir(dirname($file), 0775, true);

        // « Local » : auteur #5
        DB::table('users')->insert(['id' => 5, 'name' => 'Local', 'email' => 'agent@example.org', 'password' => 'x']);
        $this->seedSelection(5);
        $this->artisan('cb:selection-export', ['file' => 'storage/framework/testing/cb-export-test.json'])->assertSuccessful();

        // « En ligne » : tables vides, même personne avec un autre id (#42)
        foreach (['cb_selected_households', 'cb_selection_draws', 'cb_selection_plans', 'users'] as $t) DB::table($t)->delete();
        DB::table('users')->insert(['id' => 42, 'name' => 'En ligne', 'email' => 'agent@example.org', 'password' => 'x']);

        $this->artisan('cb:selection-import', ['file' => $file, '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, DB::table('cb_selection_plans')->count(), '--dry-run ne doit rien écrire');

        $this->artisan('cb:selection-import', ['file' => $file])->assertSuccessful();
        $this->assertSame(1, DB::table('cb_selection_plans')->count());
        $this->assertSame(2, DB::table('cb_selected_households')->count());
        $this->assertSame(42, (int) DB::table('cb_selection_plans')->value('created_by'));
        $this->assertSame(1, (int) DB::table('cb_selected_households')->where('household_id', 'B')->value('replaces_id'));
        $this->assertSame(864833825, (int) DB::table('cb_selection_draws')->where('id', 9)->value('seed'));

        // Deuxième import : refusé, rien n'est écrasé
        $this->artisan('cb:selection-import', ['file' => $file])->assertFailed();
        $this->assertSame(2, DB::table('cb_selected_households')->count());

        @unlink($file);
    }
}
