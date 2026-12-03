<?php

namespace Tests\Unit;

use App\Services\CohortBFollowUpService;
use App\Services\CohortBNetSelectionService as Sel;
use PHPUnit\Framework\TestCase;

/** Tirage Cohorte B : reproductibilité (audit) et règle « moustiquaire réellement retirée » */
class CohortBSelectionTest extends TestCase
{
    private function pool(): array
    {
        $pool = [];
        foreach (range(1, 40) as $i) {
            $pool[] = ['id' => sprintf('GB-03-PD-05-%03d', $i), 'cluster' => 'Grappe ' . ($i % 3 + 1), 'nets' => $i % 3 + 1];
        }
        return $pool;
    }

    public function test_draw_is_reproducible_from_seed(): void
    {
        $a = Sel::pick($this->pool(), 123456, true, 30, 2);
        $b = Sel::pick(array_reverse($this->pool()), 123456, true, 30, 2);   // l'ordre d'entrée ne compte pas
        $this->assertSame(array_column($a, 'id'), array_column($b, 'id'));
        $this->assertNotSame(array_column($a, 'id'), array_column(Sel::pick($this->pool(), 654321, true, 30, 2), 'id'));
    }

    public function test_draw_covers_target_then_adds_reserve(): void
    {
        $picked = Sel::pick($this->pool(), 42, false, 30, 2);
        $beforeReserve = array_slice($picked, 0, -2);
        $this->assertGreaterThanOrEqual(30, array_sum(array_column($picked, 'nets')));
        $this->assertLessThan(30, array_sum(array_column(array_slice($beforeReserve, 0, -1), 'nets')), 'pas de ménage superflu avant la réserve');
    }

    public function test_sort_key_is_sha256_of_seed_and_id(): void
    {
        $this->assertSame(hash('sha256', '7:HH-1'), Sel::sortKey(7, 'HH-1'));
    }

    public function test_net_not_seen_is_never_withdrawn(): void
    {
        // Moustiquaire non vue avec un code de remplacement résiduel (cas réel GB-03-PD-06-104)
        $this->assertFalse(CohortBFollowUpService::isWithdrawn([
            'fub_bednet_seen' => '0', 'fub_bednet_withdrawn' => '', 'fb_code_bednet_replaced' => 'GB-03-PD-06-104-N01 R',
        ]));
        $this->assertTrue(CohortBFollowUpService::isWithdrawn(['fub_bednet_seen' => '1', 'fub_bednet_withdrawn' => '1']));
        $this->assertFalse(CohortBFollowUpService::isWithdrawn(['fub_bednet_seen' => '1', 'fub_bednet_withdrawn' => '0']));
    }
}
