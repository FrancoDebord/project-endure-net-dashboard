<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * Rapproche les fiches Form 7 d'un ménage des moustiquaires qui lui ont été distribuées
 * (Section 5, baseline) : une moustiquaire distribuée est comptée au plus une fois.
 */
class Form7NetReconciler
{
    public const OK             = 'evaluee';
    public const EMPTY_FORM     = 'vide';
    public const DUPLICATE      = 'doublon';
    public const NOT_LISTED     = 'non_distribuee';
    public const HH_NOT_DONE    = 'menage_non_realise';
    public const HH_IN_PROGRESS = 'menage_en_cours';

    public const LABELS = [
        self::OK             => 'Moustiquaire évaluée',
        self::HH_NOT_DONE    => 'Ménage dont le suivi n\'a pas été réalisé',
        self::HH_IN_PROGRESS => 'Ménage en cours de saisie (Avant Suivi non clôturé)',
        self::EMPTY_FORM     => 'Fiche vide (Q5 non renseignée)',
        self::DUPLICATE      => 'Moustiquaire saisie deux fois',
        self::NOT_LISTED     => 'Moustiquaire absente de la liste distribuée au ménage',
    ];

    /**
     * @param Collection $forms    fiches Form 7 du ménage
     * @param array      $netCodes moustiquaires distribuées : [n° d'instance => code]
     * @param string     $status   statut du suivi du ménage
     * @return array<int|string,string> clé de la fiche dans $forms => motif (constantes ci-dessus)
     */
    public static function classify(Collection $forms, array $netCodes, string $status): array
    {
        $norm   = fn($c) => preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $c));
        $byCode = [];
        foreach ($netCodes as $num => $code) {
            if ($norm($code) !== '') $byCode[$norm($code)] = (string) $num;
        }

        $out = $candidates = $unmatched = [];
        foreach ($forms as $k => $r) {
            if (($r['net_present'] ?? '') === '') { $out[$k] = self::EMPTY_FORM; continue; }
            $num = $byCode[$norm($r['fu_itn_id_saisie'] ?? '')] ?? null;
            if ($num !== null) $candidates[$num][] = $k; else $unmatched[] = $k;
        }
        // Code mal saisi : rattachement par le numéro (Q3), si cette moustiquaire n'a pas déjà sa fiche
        foreach ($unmatched as $k) {
            $num = trim((string) ($forms[$k]['fu_num_hh_itn'] ?? ''));
            if ($num !== '' && isset($netCodes[$num]) && !isset($candidates[$num])) $candidates[$num][] = $k;
            else $out[$k] = self::NOT_LISTED;
        }

        $kept = match ($status) {
            'realise'     => self::OK,
            'non_realise' => self::HH_NOT_DONE,
            default       => self::HH_IN_PROGRESS,
        };
        foreach ($candidates as $keys) {
            // Doublon : garder la fiche la plus complète, à égalité la plus récente
            usort($keys, fn($a, $b) => [self::filledCount($forms[$b]), (int) ($forms[$b]['redcap_repeat_instance'] ?? 0)]
                <=> [self::filledCount($forms[$a]), (int) ($forms[$a]['redcap_repeat_instance'] ?? 0)]);
            foreach ($keys as $i => $k) $out[$k] = $i === 0 ? $kept : self::DUPLICATE;
        }
        return $out;
    }

    private static function filledCount(array $r): int
    {
        return count(array_filter($r, fn($v) => $v !== '' && $v !== null));
    }
}
