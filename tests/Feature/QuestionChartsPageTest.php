<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CohortAFollowUpService;
use App\Services\CohortBFollowUpService;
use Tests\TestCase;

/** Pages « Graphiques par question » des suivis A et B — données REDCap simulées */
class QuestionChartsPageTest extends TestCase
{
    private function question(string $title, array $n): array
    {
        return ['key' => 'k' . md5($title), 'q' => 'Q1', 'title' => $title, 'base' => 'fiches', 'multi' => false, 'labels' => ['Oui', 'Non'],
            'counts' => ['1' => [$n[0], 0], '2' => [$n[1], 0]], 'n' => ['1' => $n[0], '2' => $n[1]], 'missing' => ['1' => 0, '2' => 0]];
    }

    private function mockService(string $class, array $timepoint): void
    {
        $arms = ['1' => ['label' => 'PERMANET DUAL'], '2' => ['label' => 'INTERCEPTOR G2']];
        $this->mock($class, fn($m) => $m->shouldReceive('loadAll')->andReturn(['timepoints' => ['suivi6' => ['byArm' => $arms] + $timepoint]]));
        $this->actingAs(new User(['name' => 'Test', 'email' => 'test@example.org']));
    }

    public function test_cohort_a_shows_only_answered_questions(): void
    {
        $this->mockService(CohortAFollowUpService::class, ['questions' => [$this->question('Question posee', [3, 2]), $this->question('Question vide', [0, 0])]]);

        $this->get('/suivi-a/graphiques')->assertOk()->assertSee('Question posee')->assertDontSee('Question vide');
        $this->get('/suivi-a/graphiques?suivi=suivi12')->assertOk()->assertSee('Aucune fiche saisie');
    }

    public function test_cohort_b_has_one_section_per_form(): void
    {
        $this->mockService(CohortBFollowUpService::class, ['questions' => [$this->question('Vue', [3, 2])], 'questions10a' => [$this->question('Retrait possible', [1, 1])]]);

        $this->get('/suivi-b/graphiques')->assertOk()->assertSee('id="f10"', false)->assertSee('id="f10a"', false);
    }
}
