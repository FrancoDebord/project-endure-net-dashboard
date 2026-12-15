<?php

namespace App\Http\Controllers;

use App\Models\CbSelectedHousehold;
use App\Models\CbSelectionDraw;
use App\Services\CohortBFollowUpService;
use App\Services\CohortBNetSelectionService;
use App\Services\RedCapService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Sélection aléatoire des ménages Cohorte B pour le prélèvement des moustiquaires
 * (cible par bras et par suivi), complément et libération des ménages restants.
 */
class CohortBSelectionController extends Controller
{
    public function __construct(private CohortBNetSelectionService $selection) {}

    private function validTp(?string $tp): string
    {
        return array_key_exists((string) $tp, CohortBFollowUpService::FU_B_LABELS) ? $tp : array_key_first(CohortBFollowUpService::FU_B_LABELS);
    }

    private function back(string $tp): RedirectResponse
    {
        return redirect()->route('cb.selection.index', ['suivi' => $tp]);
    }

    /** GET /cohorte-b/selection?suivi=suivi6 */
    public function index(Request $request): View|RedirectResponse
    {
        set_time_limit(300);
        $tp = $this->validTp($request->query('suivi'));

        if ($request->boolean('refresh')) {
            // Recharger les Form 10 depuis REDCap pour mettre à jour les moustiquaires prélevées
            Cache::store('file')->forget(CohortBFollowUpService::COMPUTED_CACHE_KEY);
            foreach (RedCapService::COHORT_B_EVENTS as $event) {
                RedCapService::forgetFollowUp("redcap.fu_b.$event");
            }
            return $this->back($tp);
        }

        return view('cohort-b-selection', [
            'tp'           => $tp,
            'suivis'       => CohortBFollowUpService::FU_B_LABELS,
            'arms'         => $this->selection->state($tp),
            'activeCounts' => CohortBNetSelectionService::activeCounts(),
            'defaultTarget'=> CohortBNetSelectionService::DEFAULT_TARGET,
            'members'      => \App\Services\CohortHouseholds::baselineMembers(app(RedCapService::class)->getMemberData()),
            'clusterOptions' => $this->clusterOptions($tp),
            // tirage ciblé : grappes et nombres de moustiquaires disponibles par bras
            'targetedOptions' => collect(CohortBNetSelectionService::ARMS)->map(fn($l, $arm) => $this->selection->targetedOptions($tp, (string) $arm))->all(),
        ]);
    }

    /** GET /cohorte-b/selection/print?suivi=suivi6&arm=1 — liste imprimable pour les équipes */
    public function print(Request $request): View
    {
        set_time_limit(300);
        $tp   = $this->validTp($request->query('suivi'));
        $arms = collect($this->selection->state($tp))
            ->when($request->filled('arm'), fn($c) => $c->only([$request->query('arm')]))
            ->filter(fn($a) => $a['state'] !== null && count($a['state']['rows']) > 0);

        return view('cohort-b-selection-print', [
            'suiviLabel' => CohortBFollowUpService::FU_B_LABELS[$tp],
            'arms'       => $arms,
            'onlyPending'=> $request->query('only') === 'pending',
            'members'    => \App\Services\CohortHouseholds::baselineMembers(app(RedCapService::class)->getMemberData()),
            // vt = « village|tablette » (les n° de tablette se répètent d'un village à l'autre)
            'village'    => (string) (explode('|', (string) $request->query('vt', ''), 2)[0] ?? ''),
            'tablet'     => (string) (explode('|', (string) $request->query('vt', ''), 2)[1] ?? $request->query('tablet', '')),
        ]);
    }

    /**
     * Lignes sélectionnées (non libérées) des deux bras, regroupées par village / grappe.
     * @return \Illuminate\Support\Collection<array{key: string, village: string, cluster: string, arm: string, armColor: string, rows: \Illuminate\Support\Collection, toTake: int, withdrawn: int}>
     */
    private function clusterSections(string $tp, bool $onlyPending, string $cluster = ''): \Illuminate\Support\Collection
    {
        $rows = collect();
        foreach ($this->selection->state($tp) as $arm => $a) {
            foreach ($a['state']['rows'] ?? [] as $r) {
                if ($r['state'] === 'released' || ($onlyPending && $r['state'] !== 'pending')) continue;
                $r['stKey'] = match (true) {
                    $r['state'] === 'pending' => $r['reserve'] ? 'reserve' : 'pending',
                    $r['failed']              => 'failed',
                    $r['shortfall'] > 0 && !$r['incomplete'] => 'partial',
                    default                   => 'visited',
                };
                $rows->push($r + ['arm' => $a['label'], 'armColor' => $a['color'], 'armKey' => $arm]);
            }
        }

        return $rows->groupBy(fn($r) => ($r['village'] ?? '—') . '|' . ($r['cluster'] ?? '—'))
            ->when($cluster !== '', fn($c) => $c->only([$cluster]))
            ->map(fn($g, $key) => [
                'key'       => $key,
                'village'   => $g->first()['village'] ?? '—',
                'cluster'   => $g->first()['cluster'] ?? '—',
                'arm'       => $g->pluck('arm')->unique()->implode(' + '),
                'armColor'  => $g->first()['armColor'],
                'rows'      => $g->sortBy(fn($r) => [$r['armKey'], $r['rank'], $r['rowId']])->values(),
                'toTake'    => $g->sum('toTake'),
                'withdrawn' => $g->where('state', 'visited')->sum(fn($r) => $r['tp']['withdrawn']),
            ])
            ->sortKeys(SORT_NATURAL)->values();
    }

    /** Liste des grappes (village|grappe => libellé) ayant des ménages sélectionnés, pour le menu PDF */
    private function clusterOptions(string $tp): array
    {
        return $this->clusterSections($tp, false)->mapWithKeys(fn($s) => [$s['key'] => "{$s['cluster']} ({$s['arm']}, {$s['rows']->count()} mén.)"])->all();
    }

    /** GET /cohorte-b/selection/pdf?suivi=suivi6&cluster=Village|Grappe&only=pending[&format=html] — une page par village / grappe */
    public function pdf(Request $request): \Illuminate\Http\Response
    {
        set_time_limit(300);
        $tp          = $this->validTp($request->query('suivi'));
        $cluster     = (string) $request->query('cluster', '');
        $onlyPending = $request->query('only') === 'pending';
        $suiviLabel  = CohortBFollowUpService::FU_B_LABELS[$tp];

        $viewData = [
            'sections'    => $this->clusterSections($tp, $onlyPending, $cluster),
            'suiviLabel'  => $suiviLabel,
            'onlyPending' => $onlyPending,
            'cluster'     => $cluster !== '' ? (explode('|', $cluster, 2)[1] ?? $cluster) : '',
            'members'     => \App\Services\CohortHouseholds::baselineMembers(app(RedCapService::class)->getMemberData()),
        ];
        if ($request->query('format') === 'html') {
            return response()->view('cohort-b-selection-pdf', $viewData + ['printMode' => true]);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('cohort-b-selection-pdf', $viewData);
        $pdf->setPaper('A4', 'landscape');
        $pdf->setOption([
            'isHtml5ParserEnabled' => true, 'isRemoteEnabled' => false, 'isPhpEnabled' => false,
            'defaultFont' => 'dejavu sans', 'dpi' => 96,
        ]);
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $grey   = [0.4, 0.45, 0.55];
        $canvas->page_text(28, $canvas->get_height() - 24,
            "ENDURE-Net · Cohorte B · Prélèvement des moustiquaires · {$suiviLabel} · imprimé le " . now()->format('d/m/Y H:i'), $font, 7, $grey);
        $canvas->page_text($canvas->get_width() - 90, $canvas->get_height() - 24, 'Page {PAGE_NUM} / {PAGE_COUNT}', $font, 7, $grey);

        $slug = $viewData['cluster'] !== '' ? '_' . preg_replace('/[^A-Za-z0-9-]+/', '-', $viewData['cluster']) : '_toutes-grappes';
        $name = 'cohorteB-prelevement_' . str_replace(' ', '', $suiviLabel) . $slug . ($onlyPending ? '_a-visiter' : '') . '_' . now()->format('Y-m-d') . '.pdf';
        return $pdf->download($name);
    }

    /**
     * GET /cohorte-b/selection/retirees?suivi=suivi6[&arm=1][&format=csv] — moustiquaires retirées à ce suivi, par bras
     * (code, ménage, village, infos du Form 10).
     */
    public function withdrawn(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        set_time_limit(300);
        $tp   = $this->validTp($request->query('suivi'));
        $arms = collect($this->selection->withdrawnNets($tp))
            ->when(in_array($request->query('arm'), ['1', '2'], true), fn($c) => $c->only([$request->query('arm')]));

        if ($request->query('format') !== 'csv') {
            return view('cohort-b-withdrawn', ['tp' => $tp, 'suivis' => CohortBFollowUpService::FU_B_LABELS, 'arms' => $arms->all()]);
        }

        $suivi = CohortBFollowUpService::FU_B_LABELS[$tp];
        $name  = 'cohorteB-moustiquaires-retirees_' . str_replace(' ', '', $suivi)
            . ($arms->count() === 1 ? '_bras' . $arms->keys()->first() : '') . '_' . now()->format('Y-m-d') . '.csv';
        $yn = fn($v) => $v === '1' ? 'Oui' : ($v === '0' ? 'Non' : '');

        return response()->streamDownload(function () use ($arms, $suivi, $yn) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Suivi', 'Bras', 'Code moustiquaire', 'Ménage', 'Village', 'Grappe', 'DAG', 'Chef de ménage', 'Date de visite', 'Agent',
                'Emplacement', 'Utilisée la nuit dernière', 'Usage sur 7 nuits', 'Utilisateur principal', 'Déjà lavée', 'Lavages (6 mois)',
                'Code de remplacement', 'Sélection'], ';');
            foreach ($arms as $a) {
                foreach ($a['rows'] as $r) {
                    fputcsv($out, [$suivi, $a['label'], $r['code'], $r['hh'], $r['village'], $r['cluster'], $r['dag'], $r['chef'], $r['date'], $r['agent'],
                        $r['location'], $yn($r['used']), $r['use7'], $r['mainUser'] ?? '', $yn($r['washed']), $r['washCount'] ?? '',
                        $r['replacement'], $r['selection']], ';');
                }
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** POST — tirage initial */
    public function draw(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'suivi'   => 'required|in:' . implode(',', array_keys(CohortBFollowUpService::FU_B_LABELS)),
            'arm'     => 'nullable|in:1,2',
            'target'  => 'required|integer|min:1|max:500',
            'reserve' => 'nullable|integer|min:0|max:50',
            'spread'  => 'nullable|boolean',
            'seed'    => 'nullable|integer|min:1|max:' . CohortBNetSelectionService::SEED_MAX,
        ]);

        $msgs = [];
        foreach ($v['arm'] ? [$v['arm']] : array_keys(CohortBNetSelectionService::ARMS) as $arm) {
            $label = CohortBNetSelectionService::ARMS[$arm];
            try {
                $r = $this->selection->draw($v['suivi'], $arm, (int) $v['target'], (int) ($v['reserve'] ?? 0), $request->boolean('spread'),
                    isset($v['seed']) ? (int) $v['seed'] : null);
                $msgs[] = "{$label} (graine {$r['seed']}) : {$r['households']} ménage(s) tiré(s) parmi {$r['poolSize']} éligibles, {$r['nets']} moustiquaire(s) à prélever pour une cible de {$v['target']} (toutes les moustiquaires de chaque ménage)"
                        . ($r['nets'] < (int) $v['target'] ? ' — ⚠ pas assez de ménages éligibles pour atteindre la cible' : '');
            } catch (\RuntimeException $e) {
                $msgs[] = "{$label} : " . $e->getMessage();
            }
        }
        return $this->back($v['suivi'])->with('success', implode("\n", $msgs));
    }

    /** POST — compléter la sélection d'un bras (déficit de moustiquaires) */
    public function complete(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'suivi'   => 'required|in:' . implode(',', array_keys(CohortBFollowUpService::FU_B_LABELS)),
            'arm'     => 'required|in:1,2',
            'reserve' => 'nullable|integer|min:0|max:50',
            'seed'    => 'nullable|integer|min:1|max:' . CohortBNetSelectionService::SEED_MAX,
        ]);
        $label = CohortBNetSelectionService::ARMS[$v['arm']];
        try {
            $r = $this->selection->complete($v['suivi'], $v['arm'], (int) ($v['reserve'] ?? 0), isset($v['seed']) ? (int) $v['seed'] : null);
        } catch (\RuntimeException $e) {
            return $this->back($v['suivi'])->with('error', "{$label} : " . $e->getMessage());
        }
        if ($r['households'] === 0) {
            return $this->back($v['suivi'])->with('error', "{$label} : aucun ménage éligible restant pour compléter.");
        }
        return $this->back($v['suivi'])->with('success',
            "{$label} (graine {$r['seed']}) : déficit de {$r['deficit']} moustiquaire(s) — {$r['households']} ménage(s) ajouté(s) ({$r['nets']} moustiquaire(s) attendue(s))."
            . ($r['nets'] < $r['deficit'] ? ' ⚠ Le déficit n\'est pas entièrement couvert : plus de ménages éligibles.' : ''));
    }

    /** POST — libérer tous les ménages non visités d'un bras */
    public function release(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'suivi' => 'required|in:' . implode(',', array_keys(CohortBFollowUpService::FU_B_LABELS)),
            'arm'   => 'required|in:1,2',
        ]);
        $state = collect($this->selection->state($v['suivi'])[$v['arm']]['state'] ?? []);
        $reason = ($state['reached'] ?? false) ? 'Cible atteinte' : 'Libéré manuellement';
        try {
            $n = $this->selection->releasePending($v['suivi'], $v['arm'], $reason);
        } catch (\RuntimeException $e) {
            return $this->back($v['suivi'])->with('error', $e->getMessage());
        }

        return $this->back($v['suivi'])->with('success',
            CohortBNetSelectionService::ARMS[$v['arm']] . " : {$n} ménage(s) non visité(s) libéré(s) — de nouveau disponibles pour les autres suivis.");
    }

    /**
     * GET — export CSV d'un tirage pour vérification indépendante : ménages éligibles au moment du tirage,
     * clé SHA-256(graine:household_id), rang dans l'ordre aléatoire et ménages retenus.
     */
    public function exportDraw(CbSelectionDraw $draw): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $order  = CohortBNetSelectionService::randomOrder($draw->pool, $draw->seed, $draw->spread_clusters);
        $picked = array_flip($draw->picked);
        $name   = "tirage-cohorteB_{$draw->timepoint}_bras{$draw->arm}_lot{$draw->batch}_graine{$draw->seed}.csv";

        return response()->streamDownload(function () use ($draw, $order, $picked) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $meta = [
                ['Suivi', CohortBFollowUpService::FU_B_LABELS[$draw->timepoint] ?? $draw->timepoint],
                ['Bras', CohortBNetSelectionService::ARMS[$draw->arm] ?? $draw->arm],
                ['Lot', CohortBNetSelectionService::batchLabel($draw->batch, $draw->replaces_household, $draw->criteria !== null)],
                ...($draw->criteria ? [['Critères du tirage ciblé', "Grappe {$draw->criteria['cluster']} ({$draw->criteria['village']}), "
                    . "{$draw->criteria['nets']} moustiquaire(s) disponible(s), {$draw->criteria['count']} ménage(s)"]] : []),
                ['Graine', $draw->seed],
                ['Moustiquaires à couvrir', $draw->need_nets],
                ['Ménages de réserve', $draw->reserve],
                ['Répartition entre grappes', $draw->spread_clusters ? 'oui' : 'non'],
                ['Date', $draw->created_at?->format('d/m/Y H:i')],
                ['Par', $draw->creator?->name ?? '—'],
                ['État', $draw->reset_at
                    ? 'Annulé par réinitialisation le ' . $draw->reset_at->format('d/m/Y H:i') . ' par ' . ($draw->resetter?->name ?? '—')
                    : 'Actif'],
                ['Méthode', 'Ordre = tri croissant de SHA-256("<graine>:<household_id>")'
                    . ($draw->spread_clusters ? ' dans chaque grappe ; grappes triées par SHA-256("<graine>:grappe:<grappe>") et parcourues à tour de rôle' : '')
                    . ' ; ménages retenus dans cet ordre jusqu\'à couvrir les moustiquaires, puis les ménages de réserve.'],
                [],
                ['Ordre aléatoire', 'Ménage', 'Grappe', 'Moustiquaires disponibles', 'Clé SHA-256', 'Retenu', 'Ordre de visite (dans ce lot)'],
            ];
            foreach ($meta as $line) fputcsv($out, $line, ';');
            foreach ($order as $i => $h) {
                fputcsv($out, [
                    $i + 1, $h['id'], $h['cluster'], $h['nets'],
                    CohortBNetSelectionService::sortKey($draw->seed, $h['id']),
                    isset($picked[$h['id']]) ? 'oui' : '',
                    isset($picked[$h['id']]) ? $picked[$h['id']] + 1 : '',
                ], ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** POST — verrouiller définitivement le tirage d'un bras */
    public function lock(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'suivi' => 'required|in:' . implode(',', array_keys(CohortBFollowUpService::FU_B_LABELS)),
            'arm'   => 'required|in:1,2',
        ]);
        try {
            $this->selection->lock($v['suivi'], $v['arm']);
        } catch (\RuntimeException $e) {
            return $this->back($v['suivi'])->with('error', $e->getMessage());
        }
        return $this->back($v['suivi'])->with('success', CohortBNetSelectionService::ARMS[$v['arm']]
            . ' : tirage verrouillé. Les ménages sélectionnés ne peuvent plus être libérés, remplacés ni supprimés.');
    }

    /** POST — libérer un ménage */
    public function releaseOne(CbSelectedHousehold $row): RedirectResponse
    {
        try {
            $this->selection->releaseOne($row, 'Libéré individuellement');
        } catch (\RuntimeException $e) {
            return $this->back($row->timepoint)->with('error', $e->getMessage());
        }
        return $this->back($row->timepoint)->with('success', "Ménage {$row->household_id} libéré.");
    }

    /**
     * POST — remplacer un ménage indisponible par un ménage du même village, de la même grappe et, si possible,
     * avec le même nombre de moustiquaires. Le ménage est libéré automatiquement s'il ne l'était pas.
     */
    public function replaceOne(Request $request, CbSelectedHousehold $row): RedirectResponse
    {
        $v = $request->validate([
            'reason' => 'nullable|string|max:100',
            'seed'   => 'nullable|integer|min:1|max:' . CohortBNetSelectionService::SEED_MAX,
        ]);
        try {
            $r = $this->selection->replace($row, trim((string) ($v['reason'] ?? '')) ?: 'Ménage indisponible', isset($v['seed']) ? (int) $v['seed'] : null);
        } catch (\RuntimeException $e) {
            return $this->back($row->timepoint)->with('error', $e->getMessage());
        }
        return $this->back($row->timepoint)->with('success',
            "Ménage {$row->household_id}" . ($r['released'] ? ' libéré et' : '') . ($r['visited'] ? ($r['partial'] ? " (retrait partiel : {$r['withdrawn']} retirée(s), {$r['wanted']} manquante(s))" : ' (visité sans retrait)') : '') . " remplacé par {$r['replacement']}"
            . " (tiré au hasard parmi {$r['poolSize']} candidat(s) du même village / même grappe, graine {$r['seed']})."
            . ($r['exact']
                ? " Même nombre de moustiquaires : {$r['nets']}."
                : " ⚠ Aucun candidat avec {$r['wanted']} moustiquaire(s) : nombre le plus proche retenu ({$r['nets']})."));
    }

    /**
     * POST — tirage ciblé : tirer au hasard un (ou quelques) ménage(s) d'une grappe précise ayant un nombre précis
     * de moustiquaires disponibles. Ajouté à la sélection existante, qui n'est pas modifiée.
     */
    public function drawTargeted(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'suivi'   => 'required|in:' . implode(',', array_keys(CohortBFollowUpService::FU_B_LABELS)),
            'arm'     => 'required|in:1,2',
            'cluster' => 'required|string|max:200',          // « village|grappe »
            'nets'    => 'required|integer|min:1|max:50',
            'count'   => 'nullable|integer|min:1|max:20',
            'seed'    => 'nullable|integer|min:1|max:' . CohortBNetSelectionService::SEED_MAX,
        ]);
        [$village, $cluster] = array_pad(explode('|', $v['cluster'], 2), 2, '');
        $label = CohortBNetSelectionService::ARMS[$v['arm']];
        $count = (int) ($v['count'] ?? 1);
        try {
            $r = $this->selection->drawTargeted($v['suivi'], $v['arm'], $village, $cluster, (int) $v['nets'], $count,
                isset($v['seed']) ? (int) $v['seed'] : null);
        } catch (\RuntimeException $e) {
            return $this->back($v['suivi'])->with('error', "{$label} : " . $e->getMessage());
        }
        return $this->back($v['suivi'])->with('success',
            "{$label} — tirage ciblé (graine {$r['seed']}) : " . implode(', ', $r['picked'])
            . " tiré(s) au hasard parmi {$r['poolSize']} ménage(s) de la grappe {$cluster} ({$village}) ayant {$v['nets']} moustiquaire(s) disponible(s)."
            . " Ajouté(s) en fin de liste, à prélever.");
    }

    /**
     * POST — rattacher à la sélection un ménage visité hors sélection (Form 10 avec retrait) : ses moustiquaires
     * retirées comptent dans la cible. Hors tirage, motif obligatoire.
     */
    public function attach(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'suivi'     => 'required|in:' . implode(',', array_keys(CohortBFollowUpService::FU_B_LABELS)),
            'arm'       => 'required|in:1,2',
            'household' => 'required|string|max:40',
            'reason'    => 'required|string|max:100',
        ]);
        $label = CohortBNetSelectionService::ARMS[$v['arm']];
        try {
            $r = $this->selection->attach($v['suivi'], $v['arm'], $v['household'], 'Rattaché — ' . trim($v['reason']));
        } catch (\RuntimeException $e) {
            return $this->back($v['suivi'])->with('error', "{$label} : " . $e->getMessage());
        }
        return $this->back($v['suivi'])->with('success',
            "{$label} : ménage {$v['household']} rattaché à la sélection (hors tirage) — {$r['withdrawn']} moustiquaire(s) retirée(s) comptée(s) dans la cible.");
    }

    /** POST — supprimer la sélection d'un bras pour ce suivi */
    public function reset(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'suivi' => 'required|in:' . implode(',', array_keys(CohortBFollowUpService::FU_B_LABELS)),
            'arm'   => 'required|in:1,2',
        ]);
        try {
            $this->selection->reset($v['suivi'], $v['arm']);
        } catch (\RuntimeException $e) {
            return $this->back($v['suivi'])->with('error', $e->getMessage());
        }
        return $this->back($v['suivi'])->with('success', CohortBNetSelectionService::ARMS[$v['arm']] . ' : sélection supprimée.');
    }
}
