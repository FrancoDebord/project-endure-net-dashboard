<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * Rapport d'activité journalier par binôme (= tablette utilisée) pour un suivi, Cohortes A et B.
 *
 *  Cohorte A (tablette : a_tablette_id du formulaire Visite du suivi) :
 *    - ménages visités : ménages ayant au moins un formulaire du suivi ;
 *    - ménages suivis  : suivi réalisé (Avant suivi : fu_done = Oui) ;
 *    - moustiquaires suivies : Form 7 saisis.
 *  Cohorte B (tablette : fub_user du Form 10a) :
 *    - ménages visités : Form 10a ou Form 10 saisi ;
 *    - ménages suivis  : au moins un Form 10 saisi ;
 *    - moustiquaires retirées : Form 10 avec retrait = Oui.
 *  Accumulation MII (Kobo, réalisée pendant le suivi 6 mois) : ménages visités et entretiens réalisés. Le formulaire Kobo
 *    n'a pas de tablette : elle est déduite des initiales des deux agents du binôme (« NOM Prénom » → « N-P »), d'après
 *    la tablette qu'ils ont utilisée dans REDCap le même jour (à défaut, leur tablette la plus fréquente).
 */
class TabletActivityReport
{
    public const NO_TABLET = '(non renseignée)';

    public const METRICS = ['aVisited', 'aFollowed', 'aNets', 'bVisited', 'bFollowed', 'bWithdrawn', 'kVisited', 'kDone'];

    /** Suivi pendant lequel l'Accumulation MII (Kobo) a été réalisée */
    public const ACCUM_TP = 'suivi6';

    /** Message si les données Kobo n'ont pas pu être lues (rapport produit sans l'Accumulation MII) */
    public ?string $koboError = null;

    public function __construct(
        private CohortAFollowUpService $fuA,
        private CohortBFollowUpService $fuB,
        private AccumulationMiiService $accum,
    ) {}

    /** Suivis proposés : union des suivis des deux cohortes */
    public static function timepoints(): array
    {
        $out = [];
        foreach (CohortBFollowUpService::FU_B_LABELS + CohortAFollowUpService::FU_A_LABELS as $k => $l) {
            $cohorts = array_keys(array_filter(['A' => isset(CohortAFollowUpService::FU_A_LABELS[$k]), 'B' => isset(CohortBFollowUpService::FU_B_LABELS[$k])]));
            $out[$k] = $l . (count($cohorts) === 1 ? ' (Cohorte ' . $cohorts[0] . ' uniquement)' : '');
        }
        uksort($out, fn($a, $b) => (int) filter_var($a, FILTER_SANITIZE_NUMBER_INT) <=> (int) filter_var($b, FILTER_SANITIZE_NUMBER_INT));
        return $out;
    }

    public static function tabletKey(?string $t): string
    {
        return strtolower(preg_replace('/\s+/', '', (string) $t)) ?: self::NO_TABLET;
    }

    /** Ménages visités (une ligne par ménage et par cohorte) pendant la période ; $debut / $fin à null : pas de borne (toutes les données du suivi) */
    public function households(string $tp, ?string $debut, ?string $fin): Collection
    {
        $day = fn($d) => substr((string) $d, 0, 10);
        $in  = fn($d) => ($d = $day($d)) !== '' && ($debut === null || $d >= $debut) && ($fin === null || $d <= $fin);
        $rows = $this->redcapRows($tp, $in, $day);
        if ($tp === self::ACCUM_TP) {
            $rows = $rows->merge($this->accumulationRows($rows, $in, $day));
        }
        return $rows;
    }

    /** Ménages des Cohortes A et B (REDCap) visités au suivi, dont la date passe le filtre $in */
    private function redcapRows(string $tp, \Closure $in, \Closure $day): Collection
    {
        $rows = collect();

        if (isset(CohortAFollowUpService::FU_A_LABELS[$tp])) {
            foreach ($this->fuA->loadAll()['timepoints'][$tp]['households'] ?? [] as $h) {
                if (!$in($h['date'] ?? '')) continue;
                $rows->push([
                    'cohort' => 'A', 'tablet' => self::tabletKey($h['tablet'] ?? ''), 'day' => $day($h['date']),
                    'hh' => $h['id'], 'village' => $h['village'] ?? '',
                    'agent' => strtoupper(trim(preg_replace('/\s+/', ' ', (string) ($h['agent'] ?? '')))),
                    'followed' => $h['status'] === 'realise',
                    'nets' => (int) ($h['f7Count'] ?? 0),
                ]);
            }
        }
        if (isset(CohortBFollowUpService::FU_B_LABELS[$tp])) {
            foreach ($this->fuB->loadAll()['timepoints'][$tp]['households'] ?? [] as $h) {
                $date = ($h['visitDate'] ?? '') ?: ($h['date'] ?? '');
                if (!$in($date)) continue;
                $rows->push([
                    'cohort' => 'B', 'tablet' => self::tabletKey($h['tablet'] ?? ''), 'day' => $day($date),
                    'hh' => $h['id'], 'village' => $h['village'] ?? '',
                    'agent' => strtoupper(trim(preg_replace('/\s+/', ' ', (string) ($h['agent'] ?? '')))),
                    'followed' => in_array($h['status'], ['realise', 'en_cours'], true),
                    'nets' => (int) ($h['netsWithdrawn'] ?? 0),
                ]);
            }
        }
        return $rows;
    }

    /** Initiales REDCap d'une personne « Prénom NOM » : [initiale du nom, initiale du prénom] */
    private static function personInitials(string $name): ?array
    {
        $words = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        if (count($words) < 2) return null;
        $surname = collect($words)->filter(fn($w) => mb_strtoupper($w) === $w && preg_match('/\p{L}{2,}/u', $w))->first() ?? end($words);
        $first   = collect($words)->first(fn($w) => $w !== $surname) ?? $words[0];
        $letter  = fn($w) => strtoupper(substr(\Illuminate\Support\Str::ascii($w), 0, 1));
        return [$letter($surname), $letter($first)];
    }

    /**
     * Degré de correspondance entre des initiales REDCap et une personne [initiale du nom, initiale du prénom] :
     * 3 = « N-P » exact ; 2 = variante à 3 lettres (« N?P » ou « NP? », ex. OKY, KMG) ; 1 = ordre inversé (« P-N ») ; 0 = aucune.
     */
    private static function initialsScore(string $agent, array $p): int
    {
        $l = preg_replace('/[^A-Z]/', '', strtoupper($agent));
        return match (true) {
            $l === $p[0] . $p[1]                                                  => 3,
            strlen($l) === 3 && $l[0] === $p[0] && ($l[2] === $p[1] || $l[1] === $p[1]) => 2,
            $l === $p[1] . $p[0]                                                  => 1,
            default                                                               => 0,
        };
    }

    /**
     * Visites Accumulation MII (Kobo), rattachées à la tablette du binôme.
     * @param Collection $redcap lignes Cohortes A / B du suivi (agent, tablette, jour) servant à identifier la tablette
     */
    private function accumulationRows(Collection $redcap, \Closure $in, \Closure $day): Collection
    {
        try {
            $activity = collect($this->accum->loadAll()['activity'] ?? []);
        } catch (\Throwable $e) {
            $this->koboError = 'Accumulation MII (Kobo) indisponible : ' . $e->getMessage();
            return collect();
        }

        $tabletOf = $this->tabletResolver($redcap);
        return $activity->filter(fn($s) => $in($s['date'] ?? '') && ($s['hh'] ?? '') !== '')
            ->map(function ($s) use ($day, $tabletOf) {
                $binome = (string) ($s['binome'] ?? '');
                $tablet = $tabletOf($binome, $day($s['date']));
                return [
                    'cohort' => 'K', 'day' => $day($s['date']), 'hh' => $s['hh'],
                    'tablet' => $tablet ?? ('binôme ' . ($binome ?: '?') . ' — tablette non identifiée'),
                    'village' => ($s['village'] ?? '—') === '—' ? '' : $s['village'],
                    'agent' => '', 'binome' => $binome,
                    'followed' => ($s['status'] ?? '') === 'realise',
                    'nets' => 0,
                ];
            })->values();
    }

    /**
     * Tablette d'un binôme Accumulation MII (« NOM Prénom et NOM Prénom ») un jour donné, déduite des saisies REDCap
     * du suivi 6 mois : fn(string $binome, string $jour): ?string (null si non identifiée).
     */
    public function accumulationTabletResolver(): \Closure
    {
        return $this->tabletResolver($this->redcapRows(self::ACCUM_TP, fn($d) => substr((string) $d, 0, 10) !== '', fn($d) => substr((string) $d, 0, 10)));
    }

    /** @param Collection $redcap lignes Cohortes A / B (agent, tablette, jour) servant à identifier la tablette */
    private function tabletResolver(Collection $redcap): \Closure
    {
        $known = $redcap->filter(fn($r) => $r['tablet'] !== self::NO_TABLET && $r['agent'] !== '')->values();
        $cache = [];
        // Tablette d'un binôme un jour donné : parmi les tablettes où apparaissent le plus de membres du binôme
        // (les deux de préférence), celle qu'ils ont le plus utilisée ce jour-là, à défaut sur tout le suivi.
        return function (string $binome, string $d) use ($known, &$cache) {
            $key = "$binome|$d";
            if (array_key_exists($key, $cache)) return $cache[$key];
            $people = array_values(array_filter(array_map([self::class, 'personInitials'], preg_split('/\s+(?:et|&)\s+/i', $binome))));
            if (!$people) return $cache[$key] = null;
            $scored = $known->map(function ($r) use ($people) {
                $best = 0; $who = null;
                foreach ($people as $i => $p) {
                    if (($sc = self::initialsScore($r['agent'], $p)) > $best) { $best = $sc; $who = $i; }
                }
                return $r + ['score' => $best, 'who' => $who];
            })->where('score', '>', 0);
            if ($scored->isEmpty()) return $cache[$key] = null;
            $byTablet = $scored->groupBy('tablet')->map(fn($g) => [
                'members' => $g->pluck('who')->unique()->count(),
                'day'     => $g->where('day', $d)->sum('score'),
                'all'     => $g->sum('score'),
            ]);
            $maxMembers = $byTablet->max('members');
            return $cache[$key] = $byTablet->where('members', $maxMembers)
                ->sortByDesc(fn($v) => [$v['day'], $v['all']])->keys()->first();
        };
    }

    /** Nombre maximal de jours du calendrier (protège contre une date de visite aberrante) */
    public const MAX_DAYS = 400;

    /**
     * Rapport d'un suivi. Le calendrier de chaque tablette couvre chaque jour de la période des données
     * du suivi (première → dernière date de visite, toutes tablettes confondues), restreinte aux dates choisies ;
     * les jours sans activité de la tablette y figurent aussi.
     *
     * @return array{tablets: array, tabletOptions: array, calendar: array, totals: array, koboError: ?string, hasKobo: bool}
     */
    public function build(string $tp, ?string $debut, ?string $fin, ?string $onlyTablet = null): array
    {
        $allHh = $this->households($tp, null, null);
        $hh    = $allHh->filter(fn($r) => ($debut === null || $r['day'] >= $debut) && ($fin === null || $r['day'] <= $fin))->values();

        // Tablettes ayant des données à ce suivi (filtre)
        $tabletOptions = $allHh->pluck('tablet')->unique()->sort(SORT_NATURAL)->values()->all();

        // Période couverte par les données du suivi, restreinte aux dates choisies
        $eventDays = $allHh->pluck('day')->filter();
        $calendar  = [];
        $from = $debut ?? $eventDays->min();
        $to   = $fin ?? $eventDays->max();
        if ($from !== null && $to !== null && $from <= $to) {
            $start = \Carbon\Carbon::parse($from);
            $end   = \Carbon\Carbon::parse($to);
            if ($start->diffInDays($end) >= self::MAX_DAYS) $start = $end->copy()->subDays(self::MAX_DAYS - 1);
            for ($d = $start->copy(); $d->lte($end); $d->addDay()) $calendar[] = $d->format('Y-m-d');
        }

        if ($onlyTablet !== null && $onlyTablet !== '') {
            $hh = $hh->where('tablet', $onlyTablet)->values();
        }

        $metrics = function (Collection $h) {
            $a = $h->where('cohort', 'A');
            $b = $h->where('cohort', 'B');
            $k = $h->where('cohort', 'K');
            return [
                'aVisited'   => $a->count(),
                'aFollowed'  => $a->where('followed', true)->count(),
                'aNets'      => $a->sum('nets'),
                'bVisited'   => $b->count(),
                'bFollowed'  => $b->where('followed', true)->count(),
                'bWithdrawn' => $b->sum('nets'),
                'kVisited'   => $k->pluck('hh')->unique()->count(),
                'kDone'      => $k->where('followed', true)->pluck('hh')->unique()->count(),
            ];
        };

        $tabletList = $onlyTablet !== null && $onlyTablet !== ''
            ? [$onlyTablet]
            : $hh->pluck('tablet')->unique()->sort(SORT_NATURAL)->values()->all();

        $tablets = [];
        foreach ($tabletList as $t) {
            $th     = $hh->where('tablet', $t);
            $byDay  = $th->groupBy('day');
            $tablets[$t] = [
                'tablet'     => $t,
                'agents'     => $th->where('cohort', '!=', 'K')->pluck('agent')->filter()->unique()->sort()->implode(', '),
                'binomes'    => $th->where('cohort', 'K')->pluck('binome')->filter()->unique()->sort()->implode(' ; '),
                'villages'   => $th->pluck('village')->filter()->unique()->sort()->implode(', '),
                'activeDays' => $byDay->count(),
                // chaque jour de la période, avec ou sans activité
                'calendar'   => collect($calendar)->mapWithKeys(fn($d) => [$d => $metrics($byDay->get($d, collect()))])->all(),
                'total'      => $metrics($th),
            ];
        }

        return [
            'tablets'       => $tablets,
            'tabletOptions' => $tabletOptions,
            'calendar'      => $calendar,
            'totals'        => $metrics($hh),
            'koboError'     => $this->koboError,
            'hasKobo'       => $tp === self::ACCUM_TP,
        ];
    }
}
