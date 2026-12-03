<?php

namespace Tests\Unit;

use App\Services\AccumulationThemes;
use Tests\TestCase;

/** Analyse thématique des questions ouvertes (Accumulation des MII) */
class AccumulationThemesTest extends TestCase
{
    public function test_empty_answers_are_not_informative(): void
    {
        foreach (['RAS', 'R.A.S', 'rien', 'NON', "NON\nJE N'AI RIEN A DIRE", 'Néant', 'rien à signaler'] as $t) {
            $this->assertFalse(AccumulationThemes::informative($t), $t);
        }
        $this->assertTrue(AccumulationThemes::informative('GARDER POUR LE FUTUR'));
    }

    public function test_answers_are_coded_with_themes(): void
    {
        $this->assertContains('confort', AccumulationThemes::themesOf('A6', 'NOUS CHOISISSONS LA PLUS CONFORTABLE'));
        $this->assertContains('campagne', AccumulationThemes::themesOf('B6', 'INCERTITUDE SUR LA PROCHAINE CAMPAGNE'));
        $this->assertContains('in_rongeurs', AccumulationThemes::themesOf('B7', 'LES RATS PEUVENT MANGER LES MOUSTIQUAIRES'));
        $this->assertSame([], AccumulationThemes::themesOf('E5', 'RAS'));
    }

    public function test_every_codebook_pattern_is_a_valid_regex(): void
    {
        foreach (AccumulationThemes::CODEBOOK as $q => $themes) {
            foreach ($themes as $key => [$label, $regex]) {
                $this->assertNotFalse(@preg_match($regex, ''), "$q.$key : motif invalide");
            }
        }
    }
}
