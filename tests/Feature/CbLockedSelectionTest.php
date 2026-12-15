<?php

namespace Tests\Feature;

use App\Models\CbSelectedHousehold;
use App\Models\CbSelectionDraw;
use App\Models\CbSelectionPlan;
use App\Services\CohortBFollowUpService;
use App\Services\CohortBNetSelectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tirage verrouillé (pas de remplacement) et liste des moustiquaires retirées — base SQLite en mémoire, REDCap simulé */
class CbLockedSelectionTest extends TestCase
{
    use RefreshDatabase;

    private function hh(string $id, string $arm, int $nets): array
    {
        return ['id' => $id, 'brasKey' => $arm, 'village' => 'V1', 'cluster' => 'G1', 'chef' => "Chef $id", 'dagLabel' => 'DAG',
                'netCodes' => array_map(fn($i) => "$id-N$i", range(1, $nets))];
    }

    private function net(string $hh, string $arm, string $code, bool $withdrawn): array
    {
        return ['hh' => $hh, 'bras' => '', 'brasKey' => $arm, 'code' => $code, 'known' => true, 'date' => '2026-12-01', 'agent' => 'AB',
                'verified' => '1', 'location' => '', 'used' => '1', 'use7' => '', 'washed' => '0', 'washCount' => '', 'mainUser' => '',
                'seen' => true, 'withdrawn' => $withdrawn, 'replacement' => $withdrawn ? "$code-R" : ''];
    }

    private function service(): CohortBNetSelectionService
    {
        $households = collect([$this->hh('A', '1', 2), $this->hh('B', '1', 2), $this->hh('C', '1', 2), $this->hh('F', '2', 1)])->keyBy('id');
        $this->mock(CohortBFollowUpService::class, fn($m) => $m->shouldReceive('loadAll')->andReturn([
            'households' => $households,
            'timepoints' => ['suivi6' => [
                'netRows' => [
                    $this->net('A', '1', 'A-N1', true), $this->net('A', '1', 'A-N2', false),
                    $this->net('C', '1', 'C-N1', true), $this->net('F', '2', 'F-N1', true),
                ],
                'statusById' => [
                    'A' => ['status' => 'realise', 'netsWithdrawn' => 1, 'netsAssessed' => 2],
                    'C' => ['status' => 'en_cours', 'netsWithdrawn' => 1, 'netsAssessed' => 1],
                    'F' => ['status' => 'realise', 'netsWithdrawn' => 1, 'netsAssessed' => 1],
                ],
            ]],
        ]));
        return app(CohortBNetSelectionService::class);
    }

    private function plan(): CbSelectionPlan
    {
        $plan = CbSelectionPlan::create(['timepoint' => 'suivi6', 'arm' => '1', 'target_nets' => 4, 'spread_clusters' => true]);
        CbSelectedHousehold::create(['plan_id' => $plan->id, 'timepoint' => 'suivi6', 'arm' => '1', 'household_id' => 'A',
                                     'rank' => 1, 'batch' => 1, 'nets_planned' => 2]);
        return $plan;
    }

    public function test_replacement_is_refused_on_a_locked_selection(): void
    {
        $svc  = $this->service();
        $plan = $this->plan();
        $plan->update(['locked_at' => now()]);
        $row = CbSelectedHousehold::where('household_id', 'A')->first();

        try {
            $svc->replace($row, 'Ménage indisponible');
            $this->fail('remplacement aurait dû être refusé');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('verrouillé', $e->getMessage());
        }
        $this->assertSame(1, CbSelectedHousehold::count());
        $this->assertSame(0, CbSelectionDraw::count());
        $this->assertNull($row->fresh()->released_at);
    }

    public function test_replacement_still_works_before_locking(): void
    {
        $svc = $this->service();
        $this->plan();
        $r = $svc->replace(CbSelectedHousehold::where('household_id', 'A')->first(), 'Retrait partiel');
        $this->assertSame('B', $r['replacement']);
    }

    public function test_withdrawn_nets_are_listed_by_arm(): void
    {
        $this->plan();
        $arms = $this->service()->withdrawnNets('suivi6');

        $this->assertSame(['A-N1', 'C-N1'], array_column($arms['1']['rows'], 'code'), 'moustiquaires non retirées exclues');
        $this->assertSame(['F-N1'], array_column($arms['2']['rows'], 'code'));
        $a = $arms['1']['rows'][0];
        $this->assertSame(['A', 'V1', 'G1', 'Chef A', 'Tirage initial'], [$a['hh'], $a['village'], $a['cluster'], $a['chef'], $a['selection']]);
        $this->assertSame('Hors sélection', $arms['1']['rows'][1]['selection']);
    }
}
