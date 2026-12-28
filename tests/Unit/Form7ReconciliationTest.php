<?php

namespace Tests\Unit;

use App\Services\Form7NetReconciler as R;
use App\Services\Form10Questions;
use App\Services\Form7Questions;
use App\Services\QuestionBreakdown;
use PHPUnit\Framework\TestCase;

/** Suivi Cohorte A : une moustiquaire distribuée = au plus une moustiquaire évaluée */
class Form7ReconciliationTest extends TestCase
{
    private const NETS = ['1' => 'DJ-01-PD-01-001-N01', '2' => 'DJ-01-PD-01-001-N02'];

    private function form(string $code, string $num, array $extra = []): array
    {
        return $extra + ['household_id' => 'DJ-01-PD-01-001', 'fu_itn_id_saisie' => $code, 'fu_num_hh_itn' => $num, 'net_present' => '1'];
    }

    public function test_each_distributed_net_is_counted_once(): void
    {
        $forms = collect([
            'a' => $this->form(self::NETS['1'], '1', ['redcap_repeat_instance' => 1]),
            'b' => $this->form('dj 01 pd 01 001 n02', '2', ['redcap_repeat_instance' => 2]),
            'c' => $this->form(self::NETS['2'], '2', ['redcap_repeat_instance' => 3, 'net_location' => '1']),
            'd' => $this->form('DJ-01-PD-01-001-N03', '3'),
            'e' => $this->form('', '', ['net_present' => '']),
        ]);
        $this->assertEquals(
            ['a' => R::OK, 'b' => R::DUPLICATE, 'c' => R::OK, 'd' => R::NOT_LISTED, 'e' => R::EMPTY_FORM],
            R::classify($forms, self::NETS, 'realise')
        );
    }

    public function test_mistyped_code_falls_back_on_net_number(): void
    {
        $forms = collect(['a' => $this->form('DJ-02-PD-01-001-N01', '1')]);
        $this->assertSame(['a' => R::OK], R::classify($forms, self::NETS, 'realise'));
        // … sauf si cette moustiquaire a déjà sa propre fiche
        $forms->put('b', $this->form(self::NETS['1'], '1'));
        $this->assertEquals(['a' => R::NOT_LISTED, 'b' => R::OK], R::classify($forms, self::NETS, 'realise'));
    }

    public function test_households_not_followed_are_excluded(): void
    {
        $forms = collect(['a' => $this->form(self::NETS['1'], '1', ['net_present' => '0'])]);
        $this->assertSame(['a' => R::HH_NOT_DONE], R::classify($forms, self::NETS, 'non_realise'));
        $this->assertSame(['a' => R::HH_IN_PROGRESS], R::classify($forms, self::NETS, 'en_cours'));
    }

    public function test_questions_count_every_modality_by_arm(): void
    {
        $row = fn($hh, $x) => $x + ['household_id' => $hh, 'net_present' => '1'];
        $q = collect(QuestionBreakdown::build(Form7Questions::definitions(), collect([
            $row('A', ['net_location' => '4', 'net_not_hanging_reason' => '8', 'fu_num_pers_net' => '7', 'net_used_last_night' => '1']),
            $row('B', ['net_location' => '3', 'net_not_hanging_reason' => '96']),
            $row('B', ['net_location' => '3', 'net_not_hanging_reason' => '']),
        ]), ['A' => '1', 'B' => '2'], ['1', '2']))->keyBy('key');

        $r = $q['net_not_hanging_reason'];
        $this->assertSame(['Complètement déchirée (inutilisable)', 'Autre'], $r['labels']);
        $this->assertSame(['1' => [1, 0], '2' => [0, 1]], $r['counts']);
        $this->assertSame(['1' => 1, '2' => 1], $r['n']);
        $this->assertSame(['1' => 0, '2' => 1], $r['missing']);
        $this->assertSame(['5 personnes et plus'], $q['fu_num_pers_net']['labels']);
    }

    public function test_cohort_b_questions_follow_form_branching(): void
    {
        $row = fn($hh, $x) => $x + ['household_id' => $hh];
        $q = collect(QuestionBreakdown::build(Form10Questions::nets(), collect([
            $row('A', ['fub_bednet_seen' => '1', 'itn_study_verified' => '1', 'itn_main_user' => '5', 'fwb_itn_ever_washed' => '1', 'fwb_itn_wash_count_6m' => '99']),
            $row('B', ['fub_bednet_seen' => '0', 'fub_bednet_dest' => '11', 'itn_main_user' => '4']), // non vue : Q05 ignorée
        ]), ['A' => '1', 'B' => '2'], ['1', '2']))->keyBy('key');

        $this->assertSame(['1' => [1, 0], '2' => [0, 1]], $q['fub_bednet_seen']['counts']);
        $this->assertSame(['Cachée par le ménage'], $q['fub_bednet_dest']['labels']);
        $this->assertSame(['1' => 1, '2' => 0], $q['itn_main_user']['n']);
        $this->assertSame(['Ne sait pas'], $q['fwb_itn_wash_count_6m']['labels']);
    }
}
