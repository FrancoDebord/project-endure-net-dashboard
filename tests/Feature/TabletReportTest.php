<?php

namespace Tests\Feature;

use App\Services\AccumulationMiiService;
use App\Services\CohortAFollowUpService;
use App\Services\CohortBFollowUpService;
use App\Services\TabletActivityReport;
use Tests\TestCase;

/** Rapport d'activité journalier par tablette (Cohortes A et B, Accumulation MII) — données REDCap et Kobo simulées */
class TabletReportTest extends TestCase
{
    private function report(): TabletActivityReport
    {
        $a = fn($id, $tab, $date, $status, $f7) => ['id' => $id, 'tablet' => $tab, 'date' => $date, 'status' => $status, 'f7Count' => $f7,
            'village' => 'V', 'agent' => 'AB'];
        $b = fn($id, $tab, $date, $status, $w) => ['id' => $id, 'tablet' => $tab, 'visitDate' => $date, 'date' => '', 'status' => $status,
            'netsWithdrawn' => $w, 'village' => 'V', 'agent' => 'CD'];
        $this->mock(CohortAFollowUpService::class, fn($m) => $m->shouldReceive('loadAll')->andReturn(['timepoints' => ['suivi6' => ['households' => [
            $a('A1', 'TS-23-06', '2026-12-14', 'realise', 3), $a('A2', 'ts-23-06', '2026-12-14', 'non_realise', 0),
            $a('A3', 'ts-23-06', '2026-12-15', 'realise', 2), $a('A4', '', '2026-12-14', 'en_cours', 1),
            $a('A5', 'ts-23-06', '2026-12-10', 'realise', 3),
        ]]]]));
        $this->mock(CohortBFollowUpService::class, fn($m) => $m->shouldReceive('loadAll')->andReturn(['timepoints' => ['suivi6' => ['households' => [
            $b('B1', 'ts-23-06', '2026-12-14', 'realise', 2), $b('B2', 'ts-23-06', '2026-12-14', 'non_realise', 0),
        ]]]]));
        // Accumulation MII : « Bernard AHO » → initiales A-B = agent « AB » de la Cohorte A (tablette ts-23-06 le 14/12)
        $this->mock(AccumulationMiiService::class, fn($m) => $m->shouldReceive('loadAll')->andReturn(['activity' => [
            ['date' => '2026-12-14', 'binome' => 'Bernard AHO et Jean DOSSOU', 'status' => 'realise', 'hh' => 'K1', 'village' => 'V', 'bras' => 'PD'],
            ['date' => '2026-12-14', 'binome' => 'Bernard AHO et Jean DOSSOU', 'status' => 'absent', 'hh' => 'K2', 'village' => 'V', 'bras' => 'PD'],
            ['date' => '2026-12-14', 'binome' => 'Bernard AHO et Jean DOSSOU', 'status' => 'realise', 'hh' => 'K2', 'village' => 'V', 'bras' => 'PD'],
            ['date' => '2026-12-15', 'binome' => 'Paul ZINSOU et Luc KOKO', 'status' => 'refus', 'hh' => 'K3', 'village' => 'V', 'bras' => 'PD'],
        ]]));
        return app(TabletActivityReport::class);
    }

    public function test_daily_report_by_tablet(): void
    {
        $r = $this->report()->build('suivi6', '2026-12-14', '2026-12-15');

        $this->assertCount(3, $r['tablets'], 'tablettes normalisées (casse) + binôme Kobo non identifié');
        $this->assertArrayHasKey('ts-23-06', $r['tablets']);
        $this->assertArrayHasKey(TabletActivityReport::NO_TABLET, $r['tablets']);
        $t = $r['tablets']['ts-23-06'];
        $this->assertSame(['aVisited' => 2, 'aFollowed' => 1, 'aNets' => 3, 'bVisited' => 2, 'bFollowed' => 1, 'bWithdrawn' => 2,
            'kVisited' => 2, 'kDone' => 2], $t['calendar']['2026-12-14'], 'K2 : absent puis réalisé le même jour = 1 ménage');
        $this->assertSame(['aVisited' => 1, 'aFollowed' => 1, 'aNets' => 2, 'bVisited' => 0, 'bFollowed' => 0, 'bWithdrawn' => 0,
            'kVisited' => 0, 'kDone' => 0], $t['calendar']['2026-12-15']);
        $this->assertSame('Bernard AHO et Jean DOSSOU', $t['binomes']);
        $this->assertSame('AB, CD', $t['agents'], 'initiales Kobo exclues de la liste des agents REDCap');
        $unknown = collect(array_keys($r['tablets']))->first(fn($k) => str_contains($k, 'non identifiée'));
        $this->assertNotNull($unknown, 'binôme sans tablette REDCap correspondante');
        $this->assertSame(1, $r['tablets'][$unknown]['total']['kVisited']);
        $this->assertSame(4, $r['totals']['aVisited']);
        $this->assertTrue($r['hasKobo']);
        $this->assertFalse($this->report()->build('suivi12', null, null)['hasKobo'], 'Accumulation MII rattachée au suivi 6 mois uniquement');
    }

    public function test_without_dates_and_tablet_filter(): void
    {
        // Sans date : toutes les données du suivi (A5 du 10/12 incluse) ; une seule borne
        $this->assertSame(5, $this->report()->build('suivi6', null, null)['totals']['aVisited']);
        $this->assertSame(1, $this->report()->build('suivi6', '2026-12-15', null)['totals']['aVisited']);
        $this->assertSame(4, $this->report()->build('suivi6', null, '2026-12-14')['totals']['aVisited']);

        // Une tablette : filtre + chaque jour de la période des données du suivi (10 → 15/12), jours sans activité compris
        $one = $this->report()->build('suivi6', null, null, 'ts-23-06');
        $this->assertSame(['ts-23-06'], array_keys($one['tablets']));
        $this->assertCount(3, $one['tabletOptions'], 'filtre : toutes les tablettes du suivi');
        $cal = $one['tablets']['ts-23-06']['calendar'];
        $this->assertSame(['2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13', '2026-12-14', '2026-12-15'], array_keys($cal));
        $this->assertSame(0, array_sum($cal['2026-12-12']), 'jour sans activité présent');
        $this->assertSame(3, $one['tablets']['ts-23-06']['activeDays']);
    }

    public function test_accumulation_tablet_resolver(): void
    {
        // Utilisé pour la colonne « Tablette » des queries Accumulation MII (ex. saisie tardive)
        $tabletOf = $this->report()->accumulationTabletResolver();
        $this->assertSame('ts-23-06', $tabletOf('Bernard AHO et Jean DOSSOU', '2026-12-14'));
        $this->assertSame('ts-23-06', $tabletOf('Bernard AHO et Jean DOSSOU', '2026-12-20'), 'jour sans saisie REDCap : tablette la plus utilisée');
        $this->assertNull($tabletOf('Paul ZINSOU et Luc KOKO', '2026-12-15'));
    }
}
