<?php

namespace Tests\Feature;

use App\Models\CbSelectedHousehold;
use App\Models\CbSelectionDraw;
use App\Models\CbSelectionPlan;
use App\Services\CohortBFollowUpService;
use App\Services\CohortBNetSelectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Rattachement hors tirage d'un ménage Cohorte B visité sans être sélectionné — base SQLite en mémoire, REDCap simulé */
class CbAttachHouseholdTest extends TestCase
{
    use RefreshDatabase;

    private function hh(string $id, string $arm, int $nets): array
    {
        return ['id' => $id, 'brasKey' => $arm, 'village' => 'V1', 'cluster' => 'G1',
                'netCodes' => array_map(fn($i) => "$id-N$i", range(1, $nets))];
    }

    private function service(): CohortBNetSelectionService
    {
        $households = collect([
            $this->hh('A', '1', 2), $this->hh('B', '1', 2), $this->hh('X', '1', 2),
            $this->hh('Z', '1', 2), $this->hh('N', '1', 2), $this->hh('F', '2', 2),
        ])->keyBy('id');
        $done = fn(int $withdrawn) => ['status' => 'realise', 'netsWithdrawn' => $withdrawn, 'netsAssessed' => 2];
        $this->mock(CohortBFollowUpService::class, fn($m) => $m->shouldReceive('loadAll')->andReturn([
            'households' => $households,
            // A : sélectionné et visité ; X, F : visités hors sélection avec retrait ; Z : visité sans retrait
            'timepoints' => ['suivi6' => ['netRows' => [], 'statusById' => [
                'A' => $done(2), 'X' => $done(2), 'Z' => $done(0), 'F' => $done(1),
            ]]],
        ]));
        return app(CohortBNetSelectionService::class);
    }

    public function test_visited_household_is_attached_and_counted_in_the_target(): void
    {
        $svc  = $this->service();
        $plan = CbSelectionPlan::create(['timepoint' => 'suivi6', 'arm' => '1', 'target_nets' => 4, 'spread_clusters' => true]);
        foreach (['A', 'B'] as $i => $id) {
            CbSelectedHousehold::create(['plan_id' => $plan->id, 'timepoint' => 'suivi6', 'arm' => '1', 'household_id' => $id,
                                         'rank' => $i + 1, 'batch' => 1, 'nets_planned' => 2]);
        }
        $plan->update(['locked_at' => now()]);   // autorisé même verrouillé

        $before = $svc->armState($plan->fresh());
        $this->assertSame(['X', 'Z'], array_column($before['offSelection'], 'id'));
        $this->assertSame(2, $before['withdrawn']);
        $this->assertFalse(collect($before['rows'])->firstWhere('id', 'B')['reserve']);

        $draws = CbSelectionDraw::count();
        $this->assertSame(['withdrawn' => 2], $svc->attach('suivi6', '1', 'X', 'Rattaché — visité par erreur'));
        $this->assertSame($draws, CbSelectionDraw::count(), 'pas une entrée du journal des tirages');

        $state = $svc->armState($plan->fresh());
        $x = collect($state['rows'])->firstWhere('id', 'X');
        $this->assertSame('Rattaché — visité par erreur', $x['attached']);
        $this->assertFalse($x['targeted']);
        $this->assertSame('visited', $x['state']);
        $this->assertSame(0, $x['shortfall'], 'rien à remplacer');
        $this->assertSame(3, $x['rank']);
        $this->assertSame(4, $state['withdrawn']);
        $this->assertTrue($state['reached']);
        $this->assertTrue(collect($state['rows'])->firstWhere('id', 'B')['reserve'], 'cible atteinte : B passe en réserve');
        $this->assertSame(['Z'], array_column($state['offSelection'], 'id'));

        // Refus sans rien écrire : déjà sélectionné, sans retrait, sans Form 10, autre bras
        foreach ([['1', 'X'], ['1', 'Z'], ['1', 'N'], ['1', 'F']] as [$arm, $id]) {
            try {
                $svc->attach('suivi6', $arm, $id, 'test');
                $this->fail("rattachement de $id aurait dû être refusé");
            } catch (\RuntimeException) {
            }
        }
        $this->assertSame(3, CbSelectedHousehold::count());
    }

    public function test_attach_requires_an_existing_plan(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->service()->attach('suivi6', '2', 'F', 'test');
    }
}
