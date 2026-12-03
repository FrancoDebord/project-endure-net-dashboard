<?php

namespace Tests\Feature;

use App\Models\CbSelectedHousehold;
use App\Models\CbSelectionDraw;
use App\Models\CbSelectionPlan;
use App\Services\CohortBFollowUpService;
use App\Services\CohortBNetSelectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tirage ciblé Cohorte B (grappe + nombre de moustiquaires) — base SQLite en mémoire, données REDCap simulées */
class CbTargetedDrawTest extends TestCase
{
    use RefreshDatabase;

    private function hh(string $id, string $arm, string $cluster, int $nets): array
    {
        return ['id' => $id, 'brasKey' => $arm, 'village' => 'V1', 'cluster' => $cluster,
                'netCodes' => array_map(fn($i) => "$id-N$i", range(1, $nets))];
    }

    private function service(): CohortBNetSelectionService
    {
        $households = collect([
            $this->hh('A', '1', 'G1', 2), $this->hh('B', '1', 'G1', 3), $this->hh('C', '1', 'G1', 3),
            $this->hh('D', '1', 'G1', 2), $this->hh('E', '1', 'G2', 3), $this->hh('F', '2', 'G1', 3),
        ])->keyBy('id');
        $this->mock(CohortBFollowUpService::class, fn($m) => $m->shouldReceive('loadAll')->andReturn([
            'households' => $households,
            'timepoints' => ['suivi6' => ['netRows' => [], 'statusById' => []]],
        ]));
        return app(CohortBNetSelectionService::class);
    }

    public function test_targeted_draw_adds_a_household_without_touching_the_existing_selection(): void
    {
        $svc  = $this->service();
        $plan = CbSelectionPlan::create(['timepoint' => 'suivi6', 'arm' => '1', 'target_nets' => 2, 'spread_clusters' => true]);
        $a    = CbSelectedHousehold::create(['plan_id' => $plan->id, 'timepoint' => 'suivi6', 'arm' => '1', 'household_id' => 'A',
                                             'rank' => 1, 'batch' => 1, 'nets_planned' => 2]);
        $before = $a->fresh()->toArray();

        $opts = $svc->targetedOptions('suivi6', '1');
        $this->assertSame([2 => 1, 3 => 2], $opts['V1|G1']['nets'], 'A déjà sélectionné : reste D (2) ; B et C (3)');
        $this->assertSame([3 => 1], $opts['V1|G2']['nets']);

        $r = $svc->drawTargeted('suivi6', '1', 'V1', 'G1', 3, 1, 123);
        $this->assertCount(1, $r['picked']);
        $this->assertContains($r['picked'][0], ['B', 'C']);
        $this->assertSame(2, $r['poolSize']);

        // Sélection existante inchangée
        $this->assertEquals($before, $a->fresh()->toArray());

        // Ménage ajouté en fin de liste, lot 0 sans remplacement = ciblé, toujours à prélever (même cible atteinte)
        $state = $svc->armState($plan->fresh());
        $row   = collect($state['rows'])->firstWhere('id', $r['picked'][0]);
        $this->assertSame(2, $row['rank']);
        $this->assertTrue($row['targeted']);
        $this->assertFalse($row['reserve']);
        $this->assertSame(3, $row['toTake']);
        $this->assertFalse(collect($state['rows'])->firstWhere('id', 'A')['targeted']);

        // Journal : critères enregistrés, rejeu identique
        $draw = collect($state['draws'])->last();
        $this->assertSame('Tirage ciblé', $draw['label']);
        $this->assertSame(['village' => 'V1', 'cluster' => 'G1', 'nets' => 3, 'count' => 1], $draw['criteria']);
        $this->assertTrue($draw['verified']);

        // Le ménage tiré n'est plus candidat ; demandes impossibles refusées sans rien écrire
        $this->assertSame([2 => 1, 3 => 1], $svc->targetedOptions('suivi6', '1')['V1|G1']['nets']);
        $draws = CbSelectionDraw::count();
        foreach ([[3, 2], [5, 1]] as [$nets, $count]) {
            try {
                $svc->drawTargeted('suivi6', '1', 'V1', 'G1', $nets, $count);
                $this->fail("tirage $nets moustiquaires × $count aurait dû être refusé");
            } catch (\RuntimeException) {
            }
        }
        $this->assertSame($draws, CbSelectionDraw::count());
        $this->assertSame(2, CbSelectedHousehold::count());
    }

    public function test_targeted_draw_requires_an_existing_plan(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->service()->drawTargeted('suivi6', '2', 'V1', 'G1', 3);
    }
}
