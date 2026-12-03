<?php

namespace App\Http\Controllers;

use App\Services\AccumulationMiiService;
use App\Services\CohortAFollowUpService;
use App\Services\CohortBFollowUpService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Rapport d'activité des agents de terrain — Suivi 6 mois.
 * Journalier (date_debut = date_fin) ou sur une période, en PDF ou en aperçu imprimable.
 *
 * Sources : Cohorte A (Visite / Avant suivi / Form 7), Cohorte B (Form 10),
 * Accumulation MII (Kobo, optionnel).
 */
class RapportAgentsController extends Controller
{
    private const TP = 'suivi6';

    public function __construct(
        private CohortAFollowUpService $fuA,
        private CohortBFollowUpService $fuB,
        private AccumulationMiiService $accum,
    ) {}

    /**
     * GET /suivi-6-mois/rapport-synthese — synthèse courte pour la direction :
     * un tableau par date, puis le même par tablette.
     */
    public function synthese(Request $request)
    {
        set_time_limit(600);

        $parse = function (?string $v) {
            try { return $v ? Carbon::parse($v)->format('Y-m-d') : null; } catch (\Throwable) { return null; }
        };
        $debut = $parse($request->query('date_debut')) ?? now()->format('Y-m-d');
        $fin   = $parse($request->query('date_fin')) ?? $debut;
        if ($fin < $debut) [$debut, $fin] = [$fin, $debut];
        $withKobo = $request->boolean('kobo', true);

        $day      = fn(?string $d) => substr((string) $d, 0, 10);
        $inRange  = fn(?string $d) => ($d = substr((string) $d, 0, 10)) !== '' && $d >= $debut && $d <= $fin;
        $agentKey = fn(?string $a) => strtoupper(preg_replace('/[\s.]+/', '', (string) $a));

        // Cohorte A : un enregistrement par ménage visité
        $allA  = collect($this->fuA->loadAll()['timepoints'][self::TP]['households']);
        $rowsA = $allA->filter(fn($h) => $inRange($h['date']))->map(fn($h) => [
            'arm'    => (string) ($h['brasKey'] ?? ''),
            'day'    => $day($h['date']),
            'tablet' => ($h['tablet'] ?? '') ?: '(non renseignée)',
            'hh'     => $h['id'],
            'found'  => ($h['hhPresent'] ?? '') === '1',
            'nets'   => (int) $h['f7Count'],
        ]);

        // Cohorte B n'a pas de champ tablette : déduite des initiales de l'agent en Cohorte A
        // (tablette utilisée le même jour, à défaut la plus fréquente)
        $withTab = $allA->filter(fn($h) => ($h['tablet'] ?? '') !== '' && $h['agent'] !== '');
        $mostUsed = fn(Collection $g) => $g->countBy('tablet')->sortDesc()->keys()->first();
        $tabByAgentDay = $withTab->groupBy(fn($h) => $agentKey($h['agent']) . '|' . $day($h['date']))->map($mostUsed);
        $tabByAgent    = $withTab->groupBy(fn($h) => $agentKey($h['agent']))->map($mostUsed);

        // Cohorte B : une instance Form 10 par moustiquaire retirée
        $rowsB = collect($this->fuB->loadAll()['timepoints'][self::TP]['netRows'])
            ->filter(fn($r) => $inRange($r['date']))
            ->map(function ($r) use ($day, $agentKey, $tabByAgentDay, $tabByAgent) {
                $k = $agentKey($r['agent']);
                $t = $tabByAgentDay->get($k . '|' . $day($r['date'])) ?? $tabByAgent->get($k);
                return ['arm' => (string) ($r['brasKey'] ?? ''), 'day' => $day($r['date']), 'hh' => $r['hh'], 'withdrawn' => (bool) ($r['withdrawn'] ?? false),
                        'tablet' => $t ?: 'Cohorte B · ' . ($k ?: '?'), 'inferred' => (bool) $t];
            });

        // Accumulation MII (Kobo) : pas de numéro de tablette dans le formulaire → binôme
        $koboError = null;
        $rowsK = collect();
        if ($withKobo) {
            try {
                $rowsK = collect($this->accum->loadAll()['activity'] ?? [])
                    ->filter(fn($s) => $inRange($s['date']) && $s['status'] === 'realise')
                    ->map(fn($s) => ['day' => $day($s['date']), 'hh' => $s['hh'], 'binome' => $s['binome'],
                                     'arm' => match ($s['bras'] ?? '') { 'PermaNet Dual' => '1', 'Interceptor G2' => '2', default => '' }]);
            } catch (\Throwable $e) {
                $koboError = 'Données Kobo indisponibles : ' . $e->getMessage();
            }
        }

        $arms = ['1' => 'PermaNet Dual', '2' => 'Interceptor G2'];

        // Suivi des cohortes, mesuré séparément pour chaque bras
        $measure = function (Collection $a, Collection $b) {
            $hhB = $b->pluck('hh')->unique()->count();
            return [
                'visited' => $a->count() + $hhB,
                'found'   => $a->where('found', true)->count() + $hhB,
                'netsA'   => $a->sum('nets'),
                'netsB'   => $b->where('withdrawn', true)->count(),
            ];
        };
        $byArm = fn(Collection $a, Collection $b) => collect($arms)->map(fn($l, $k) =>
            $measure($a->where('arm', $k), $b->where('arm', $k)))->all();

        $dates  = $rowsA->pluck('day')->merge($rowsB->pluck('day'))->unique()->sort()->values();
        $byDate = $dates->map(fn($d) => ['label' => $d, 'arms' => $byArm($rowsA->where('day', $d), $rowsB->where('day', $d))])->all();

        $tablets  = $rowsA->pluck('tablet')->merge($rowsB->pluck('tablet'))->unique()->sort(SORT_NATURAL)->values();
        $byTablet = $tablets->map(fn($t) => [
            'label'    => $t,
            'arms'     => $byArm($rowsA->where('tablet', $t), $rowsB->where('tablet', $t)),
            'inferred' => $rowsB->where('tablet', $t)->contains('inferred', true),
        ])->all();
        $total = $byArm($rowsA, $rowsB);
        // Ménages sans bras connu (ne devrait pas arriver) : signalés sous le tableau
        $noArm = $rowsA->where('arm', '')->count() + $rowsB->where('arm', '')->pluck('hh')->unique()->count();

        // Accumulation MII (Kobo) : ménages enquêtés par bras, par date et par binôme
        $accumArms = fn(Collection $k) => collect($arms)->map(fn($l, $a) => $k->where('arm', $a)->pluck('hh')->unique()->count())->all()
            + ['all' => $k->pluck('hh')->unique()->count()];
        $accumByDate   = $rowsK->groupBy('day')->sortKeys()->map(fn($g, $d) => ['label' => $d] + $accumArms($g))->values()->all();
        $accumByBinome = $rowsK->groupBy('binome')->sortKeys(SORT_NATURAL)->map(fn($g, $b) => ['label' => $b] + $accumArms($g))->values()->all();
        $accumTotal    = $accumArms($rowsK);

        // ── Synthèse de la période et avancement cumulé (mêmes définitions que le rapport détaillé) ──
        $upToEnd  = fn(?string $d) => ($d = substr((string) $d, 0, 10)) !== '' && $d <= $fin;
        $tpA      = $this->fuA->loadAll()['timepoints'][self::TP];
        $tpB      = $this->fuB->loadAll()['timepoints'][self::TP];
        $periodA  = $allA->filter(fn($h) => $inRange($h['date']));
        $periodB  = collect($tpB['netRows'])->filter(fn($r) => $inRange($r['date']));
        $accAll   = collect();
        $accSum   = null;
        if ($withKobo && !$koboError) {
            try {
                $acc    = $this->accum->loadAll();
                $accAll = collect($acc['activity'] ?? []);
                $accSum = $acc['summary'];
            } catch (\Throwable) {}
        }
        $periodK = $accAll->filter(fn($s) => $inRange($s['date']));
        $kpi = [
            'aVisited' => $periodA->count(),
            'aDone'    => $periodA->where('status', 'realise')->count(),
            'aNotDone' => $periodA->where('status', 'non_realise')->count(),
            'aPartial' => $periodA->where('status', 'en_cours')->count(),
            'aF7'      => $periodA->sum('f7Count'),
            'bHh'      => $periodB->pluck('hh')->unique()->count(),
            'bNets'    => $periodB->count(),
            'bWithdrawn' => $periodB->where('withdrawn', true)->count(),
            'kVisits'  => $periodK->count(),
            'kDone'    => $periodK->where('status', 'realise')->count(),
        ];
        $cumA = $allA->filter(fn($h) => $upToEnd($h['date']));
        $cumB = collect($tpB['netRows'])->filter(fn($r) => $upToEnd($r['date']));
        $cumK = $accAll->filter(fn($s) => $upToEnd($s['date']));
        $cumulative = [
            'aExpected'  => $tpA['summary']['hhExpected'],
            'aVisited'   => $cumA->count(),
            'aDone'      => $cumA->where('status', 'realise')->count(),
            'aNotDone'   => $cumA->where('status', 'non_realise')->count(),
            'aF7'        => $cumA->sum('f7Count'),
            'bHh'        => $cumB->pluck('hh')->unique()->count(),
            'bNets'      => $cumB->count(),
            'bWithdrawn' => $cumB->where('withdrawn', true)->count(),
            'kExpected'  => $accSum['expected'] ?? null,
            'kHh'        => $cumK->pluck('hh')->filter()->unique()->count(),
            'kDone'      => $cumK->where('status', 'realise')->pluck('hh')->unique()->count(),
        ];

        // ── Résumé de l'attrition Cohorte A par bras (cumulé à la fin de la période) ──
        // Ménages perdus de vue = suivis non réalisés / ménages clôturés (réalisés + non réalisés).
        // Moustiquaires perdues = moustiquaires de l'étude absentes / évaluées (Form 7b),
        // classées usure (détruite, jetée, autres usages) / autres causes (volée, vendue, donnée…) / non précisée.
        $netsCum = collect($tpA['netRows'])->filter(fn($r) => $upToEnd($r['date']));
        $attrition = collect($arms)->map(function ($lbl, $k) use ($cumA, $netsCum) {
            $hh     = $cumA->where('brasKey', $k);
            $done   = $hh->where('status', 'realise')->count();
            $lost   = $hh->where('status', 'non_realise');
            $nets   = $netsCum->where('brasKey', $k)->where('present', '!==', '');
            $absent = $nets->where('present', '0');
            $wear   = $absent->whereIn('absenceCode', CohortAFollowUpService::ATTRITION_WEAR)->count();
            $other  = $absent->whereIn('absenceCode', CohortAFollowUpService::ATTRITION_OTHER)->count();
            return [
                'hhDone'    => $done,
                'hhLost'    => $lost->count(),
                'hhClosed'  => $done + $lost->count(),
                'lostReasons' => $lost->countBy(fn($h) => CohortAFollowUpService::FU_NOTDONE_REASONS[$h['notDoneReason'] ?? ''] ?? 'Raison non renseignée')
                    ->sortDesc()->all(),
                'nets'      => $nets->count(),
                'netsLost'  => $absent->count(),
                'wear'      => $wear,
                'other'     => $other,
                'unknown'   => $absent->count() - $wear - $other,
            ];
        })->all();

        $fmt = fn(string $d) => Carbon::parse($d)->locale('fr')->isoFormat('dddd D MMMM YYYY');
        $periodLabel = $debut === $fin ? 'Journée du ' . $fmt($debut) : 'Du ' . $fmt($debut) . ' au ' . $fmt($fin);

        $viewData = compact('debut', 'fin', 'periodLabel', 'arms', 'byDate', 'byTablet', 'total', 'noArm',
                            'accumByDate', 'accumByBinome', 'accumTotal', 'withKobo', 'koboError',
                            'kpi', 'cumulative', 'attrition') + [
            'hasInferredB' => $rowsB->contains('inferred', true),
            'generatedAt'  => now()->locale('fr')->isoFormat('D MMMM YYYY [à] HH:mm'),
            'printMode'    => $request->query('format') === 'html',
        ];

        if ($viewData['printMode']) {
            return response()->view('rapport-synthese-pdf', $viewData);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('rapport-synthese-pdf', $viewData);
        $pdf->setPaper('A4', 'portrait');
        $pdf->setOption(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => false, 'isPhpEnabled' => false,
                         'defaultFont' => 'dejavu sans', 'dpi' => 96]);
        return $pdf->download('synthese-suivi6_' . ($debut === $fin ? $debut : "{$debut}_au_{$fin}") . '.pdf');
    }

    /** GET /suivi-6-mois/rapport-agents?date_debut=&date_fin=&kobo=1&format=pdf|html */
    public function show(Request $request)
    {
        set_time_limit(600);

        $parse = function (?string $v) {
            try { return $v ? Carbon::parse($v)->format('Y-m-d') : null; } catch (\Throwable) { return null; }
        };
        $debut = $parse($request->query('date_debut')) ?? now()->format('Y-m-d');
        $fin   = $parse($request->query('date_fin')) ?? $debut;
        if ($fin < $debut) [$debut, $fin] = [$fin, $debut];
        $withKobo = $request->boolean('kobo', true);

        $inRange = fn(?string $d) => ($d = substr((string) $d, 0, 10)) !== '' && $d >= $debut && $d <= $fin;
        $upToEnd = fn(?string $d) => ($d = substr((string) $d, 0, 10)) !== '' && $d <= $fin;
        $agentKey = fn(?string $a) => ($a = strtoupper(preg_replace('/[\s.]+/', '', (string) $a))) !== '' ? $a : '(non renseigné)';

        // ── Cohorte A (un enregistrement par ménage visité) ─────────────────
        $tpA        = $this->fuA->loadAll()['timepoints'][self::TP];
        $hhA        = collect($tpA['households']);
        $statusA    = $tpA['statusById'];
        $periodA    = $hhA->filter(fn($h) => $inRange($h['date']))
            ->map(fn($h) => $h + ['agentKey' => $agentKey($h['agent']), 'day' => substr($h['date'], 0, 10)]);

        // ── Cohorte B (une instance Form 10 par moustiquaire) ───────────────
        $tpB      = $this->fuB->loadAll()['timepoints'][self::TP];
        $hhB      = collect($tpB['households'])->keyBy('id');
        $periodB  = collect($tpB['netRows'])->filter(fn($r) => $inRange($r['date']))
            ->map(fn($r) => $r + ['agentKey' => $agentKey($r['agent']), 'day' => substr($r['date'], 0, 10),
                                  'village' => $hhB->get($r['hh'])['village'] ?? '—']);

        // ── Accumulation MII (Kobo) ─────────────────────────────────────────
        $koboError = null;
        $periodK   = collect();
        $accSum    = null;
        $accAll    = collect();
        if ($withKobo) {
            try {
                $acc     = $this->accum->loadAll();
                $accAll  = collect($acc['activity'] ?? []);
                $accSum  = $acc['summary'];
                $periodK = $accAll->filter(fn($s) => $inRange($s['date']))->map(fn($s) => $s + ['day' => substr($s['date'], 0, 10)]);
            } catch (\Throwable $e) {
                $koboError = 'Données Kobo indisponibles : ' . $e->getMessage();
            }
        }

        // ── Agrégats par agent (REDCap A + B, fusionnés sur les initiales) ──
        $aggAgent = function (Collection $a, Collection $b) {
            $keys = $a->pluck('agentKey')->merge($b->pluck('agentKey'))->unique()->sort(SORT_NATURAL)->values();
            return $keys->map(function ($k) use ($a, $b) {
                $ra = $a->where('agentKey', $k);
                $rb = $b->where('agentKey', $k);
                $days = $ra->pluck('day')->merge($rb->pluck('day'))->unique();
                $hh   = $ra->count() + $rb->pluck('hh')->unique()->count();
                return [
                    'agent'      => $k,
                    'tablets'    => $ra->pluck('tablet')->filter()->unique()->sort(SORT_NATURAL)->implode(', '),
                    'aVisited'   => $ra->count(),
                    'aDone'      => $ra->where('status', 'realise')->count(),
                    'aNotDone'   => $ra->where('status', 'non_realise')->count(),
                    'aPartial'   => $ra->where('status', 'en_cours')->count(),
                    'aF7'        => $ra->sum('f7Count'),
                    'aIncomplete'=> $ra->filter(fn($h) => $h['status'] === 'realise' && !empty($h['missing']))->count(),
                    'bHh'        => $rb->pluck('hh')->unique()->count(),
                    'bNets'      => $rb->count(),
                    'bVerified'  => $rb->where('verified', '1')->count(),
                    'bReplaced'  => $rb->filter(fn($r) => $r['replacement'] !== '')->count(),
                    'hhTotal'    => $hh,
                    'days'       => $days->count(),
                    'perDay'     => $days->count() ? round($hh / $days->count(), 1) : 0,
                ];
            })->values();
        };
        $sumRows = fn(Collection $rows) => collect(['aVisited', 'aDone', 'aNotDone', 'aPartial', 'aF7', 'aIncomplete', 'bHh', 'bNets', 'bVerified', 'bReplaced', 'hhTotal'])
            ->mapWithKeys(fn($f) => [$f => $rows->sum($f)])->all();

        $byAgent = $aggAgent($periodA, $periodB);

        $aggBinome = fn(Collection $k) => $k->groupBy('binome')->map(fn($g, $b) => [
            'binome'      => $b,
            'visits'      => $g->count(),
            'realise'     => $g->where('status', 'realise')->count(),
            'refus'       => $g->where('status', 'refus')->count(),
            'absent'      => $g->where('status', 'absent')->count(),
            'introuvable' => $g->where('status', 'introuvable')->count(),
            'days'        => $g->pluck('day')->unique()->count(),
        ])->sortKeys(SORT_NATURAL)->values();
        $byBinome = $aggBinome($periodK);

        // ── Détail jour par jour ────────────────────────────────────────────
        $days = $periodA->pluck('day')->merge($periodB->pluck('day'))->merge($periodK->pluck('day'))->unique()->sort()->values();
        $daily = $days->map(fn($d) => [
            'date'     => $d,
            'agents'   => $aggAgent($periodA->where('day', $d), $periodB->where('day', $d)),
            'binomes'  => $aggBinome($periodK->where('day', $d)),
        ])->all();

        // ── Par village ─────────────────────────────────────────────────────
        $villages = $periodA->pluck('village')->merge($periodB->pluck('village'))->merge($periodK->pluck('village'))
            ->unique()->sort(SORT_NATURAL)->values();
        $byVillage = $villages->map(fn($v) => [
            'village'  => $v,
            'aVisited' => $periodA->where('village', $v)->count(),
            'aDone'    => $periodA->where('village', $v)->where('status', 'realise')->count(),
            'bHh'      => $periodB->where('village', $v)->pluck('hh')->unique()->count(),
            'bNets'    => $periodB->where('village', $v)->count(),
            'kVisits'  => $periodK->where('village', $v)->count(),
            'kDone'    => $periodK->where('village', $v)->where('status', 'realise')->count(),
        ])->all();

        // ── Avancement cumulé à la fin de la période ────────────────────────
        $cumA = $hhA->filter(fn($h) => $upToEnd($h['date']));
        $cumB = collect($tpB['netRows'])->filter(fn($r) => $upToEnd($r['date']));
        $cumK = $accAll->filter(fn($s) => $upToEnd($s['date']));
        $cumulative = [
            'aExpected' => $tpA['summary']['hhExpected'],
            'aVisited'  => $cumA->count(),
            'aDone'     => $cumA->where('status', 'realise')->count(),
            'aNotDone'  => $cumA->where('status', 'non_realise')->count(),
            'aF7'       => $cumA->sum('f7Count'),
            'bHh'       => $cumB->pluck('hh')->unique()->count(),
            'bNets'     => $cumB->count(),
            'bReplaced' => $cumB->filter(fn($r) => $r['replacement'] !== '')->count(),
            'kExpected' => $accSum['expected'] ?? null,
            'kHh'       => $cumK->pluck('hh')->filter()->unique()->count(),
            'kDone'     => $cumK->where('status', 'realise')->pluck('hh')->unique()->count(),
        ];

        // ── Points d'attention : ménages Cohorte A non réalisés / partiels ─
        $issues = $periodA->filter(fn($h) => $h['status'] !== 'realise' || !empty($h['missing']))
            ->map(fn($h) => [
                'date'    => $h['day'],
                'hh'      => $h['id'],
                'village' => $h['village'],
                'agent'   => $h['agentKey'],
                'status'  => CohortAFollowUpService::STATUS_LABELS[$h['status']] ?? $h['status'],
                'detail'  => $h['status'] === 'non_realise'
                    ? (($h['hhPresent'] ?? '') === '0' ? 'Ménage absent' : (($statusA[$h['id']]['notDoneReason'] ?? '') ?: '—'))
                    : (implode(', ', $h['missing']) ?: 'Formulaires en cours'),
            ])->sortBy(fn($r) => [$r['date'], $r['agent'], $r['hh']])->values()->all();

        $kpi = [
            'agents'   => $byAgent->count(),
            'binomes'  => $byBinome->count(),
            'days'     => $days->count(),
            'kVisits'  => $periodK->count(),
            'kDone'    => $periodK->where('status', 'realise')->count(),
            'kRefus'   => $periodK->where('status', 'refus')->count(),
            'kAbsent'  => $periodK->whereIn('status', ['absent', 'introuvable'])->count(),
        ] + $sumRows($byAgent);

        $fmt = fn(string $d) => Carbon::parse($d)->locale('fr')->isoFormat('dddd D MMMM YYYY');
        $periodLabel = $debut === $fin ? 'Journée du ' . $fmt($debut) : 'Du ' . $fmt($debut) . ' au ' . $fmt($fin);

        $viewData = compact('debut', 'fin', 'periodLabel', 'kpi', 'byAgent', 'byBinome', 'daily', 'byVillage',
            'cumulative', 'issues', 'withKobo', 'koboError') + [
            'agentTotals' => $sumRows($byAgent),
            'singleDay'   => $debut === $fin,
            'generatedAt' => now()->locale('fr')->isoFormat('D MMMM YYYY [à] HH:mm'),
            'generatedBy' => $request->user()?->name ?? '',
            'printMode'   => false,
        ];

        if ($request->query('format') === 'html') {
            return response()->view('rapport-agents-pdf', ['printMode' => true] + $viewData);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('rapport-agents-pdf', $viewData);
        $pdf->setPaper('A4', 'portrait');
        $pdf->setOption(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => false, 'isPhpEnabled' => false,
                         'defaultFont' => 'dejavu sans', 'dpi' => 96]);
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $grey   = [0.4, 0.45, 0.55];
        $canvas->page_text(28, $canvas->get_height() - 22,
            'ENDURE-Net · Rapport d\'activité des agents · Suivi 6 mois · ' . $periodLabel, $font, 7, $grey);
        $canvas->page_text($canvas->get_width() - 80, $canvas->get_height() - 22, 'Page {PAGE_NUM} / {PAGE_COUNT}', $font, 7, $grey);

        $name = 'rapport-agents-suivi6_' . ($debut === $fin ? $debut : "{$debut}_au_{$fin}") . '.pdf';
        return $pdf->download($name);
    }
}
