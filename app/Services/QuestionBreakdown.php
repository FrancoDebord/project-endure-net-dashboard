<?php

namespace App\Services;

use Illuminate\Support\Collection;

/** Répartition des réponses d'un formulaire de suivi, question par question et par bras (graphiques). */
class QuestionBreakdown
{
    /**
     * @param string   $type    radio | checkbox (champ___code) | num (tranches [min, max|null, libellé]) | calc
     * @param string   $base    population concernée (affichée)
     * @param \Closure $if      fiche concernée par la question (branchement REDCap)
     * @param bool     $ordered garder l'ordre du questionnaire (sinon : par fréquence)
     * @param string[] $last    codes « autre / ne sait pas », affichés en dernier
     * @param string   $dk      code « ne sait pas » d'une question numérique
     */
    public static function define(string $q, string $title, string $type, array $options, string $base, \Closure $if,
        bool $ordered = false, array $last = ['96', '99', '98'], string $dk = '98'): array
    {
        return compact('q', 'title', 'type', 'options', 'base', 'if', 'ordered', 'last', 'dk');
    }

    /**
     * Répartition de chaque question, par bras et tous bras confondus.
     * @param array<string,array>   $definitions champ => define(…)
     * @param Collection            $forms fiches retenues
     * @param array<string,string>  $armOf household_id => clé de bras
     * @param string[]              $arms  clés de bras
     * @param array<string,callable> $calc champ de type « calc » => (fiche => code ou null)
     */
    public static function build(array $definitions, Collection $forms, array $armOf, array $arms, array $calc = []): array
    {
        $out = [];
        foreach ($definitions as $field => $def) {
            $empty  = array_fill_keys($arms, 0);
            $counts = $labels = [];
            $n = $base = $empty;
            foreach ($forms as $r) {
                $arm = (string) ($armOf[$r['household_id']] ?? '');
                if (!isset($empty[$arm]) || !($def['if'])($r)) continue;
                $base[$arm]++;
                $codes = self::answers($field, $def, $r, $calc[$field] ?? null);
                if (!$codes) continue;
                $n[$arm]++;
                foreach ($codes as $code => $label) {
                    $labels[$code] = $label;
                    $counts[$code] ??= $empty;
                    $counts[$code][$arm]++;
                }
            }

            // Ordre du questionnaire si la question est ordinale ; sinon fréquence, « autre / NSP » en dernier
            $rank = array_flip(array_map('strval', $def['type'] === 'num' ? array_merge(array_keys($def['options']), [$def['dk']]) : array_keys($def['options'])));
            $last = array_flip($def['last']);
            $keys = array_map('strval', array_keys($counts));
            $isLast = fn($c) => isset($last[$c]) ? 1 : 0;
            usort($keys, fn($a, $b) => $def['ordered']
                ? ($rank[$a] ?? 999) <=> ($rank[$b] ?? 999)
                : [$isLast($a), $isLast($a) ? ($rank[$a] ?? 999) : -array_sum($counts[$a])] <=> [$isLast($b), $isLast($b) ? ($rank[$b] ?? 999) : -array_sum($counts[$b])]);

            $out[] = [
                'key'    => $field,
                'q'      => $def['q'],
                'title'  => $def['title'],
                'base'   => $def['base'],
                'multi'  => $def['type'] === 'checkbox',
                'labels' => array_map(fn($k) => $labels[$k], $keys),
                'counts' => array_map(fn($arm) => array_map(fn($k) => $counts[$k][$arm], $keys), array_combine($arms, $arms)),
                'n'      => $n,
                'missing'=> array_map(fn($arm) => $base[$arm] - $n[$arm], array_combine($arms, $arms)),
            ];
        }
        return $out;
    }

    /** @return array<string,string> code => libellé des modalités cochées (vide = sans réponse) */
    private static function answers(string $field, array $def, array $r, ?callable $calc): array
    {
        if ($def['type'] === 'checkbox') {
            return array_filter($def['options'], fn($c) => ($r["{$field}___{$c}"] ?? '') === '1', ARRAY_FILTER_USE_KEY);
        }
        $v = trim((string) ($def['type'] === 'calc' ? ($calc ? $calc($r) ?? '' : '') : ($r[$field] ?? '')));
        if ($v === '') return [];
        if ($def['type'] === 'num') {
            if ($v === $def['dk']) return [$v => 'Ne sait pas'];
            if (!is_numeric($v)) return [];
            foreach ($def['options'] as $i => [$min, $max, $label]) {
                if ((int) $v >= $min && ($max === null || (int) $v <= $max)) return [(string) $i => $label];
            }
            return [];
        }
        return [$v => $def['options'][$v] ?? "Code {$v} (inconnu)"];
    }
}
