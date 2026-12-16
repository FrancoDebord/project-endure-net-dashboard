<?php

namespace App\Http\Controllers;

use App\Services\AccumulationMiiService;
use App\Services\AccumulationThemes;
use App\Services\TabletActivityReport;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Formulaire Kobo « Accumulation, stockage et utilisation des MII » (suivi 6 mois) :
 * avancement, ménages restants (PDF), résultats, réponses ouvertes, queries.
 */
class AccumulationMiiController extends Controller
{
    private const TABS = [
        'avancement' => 'Avancement',
        'menages'    => 'Ménages',
        'resultats'  => 'Résultats',
        'ouvertes'   => 'Réponses ouvertes',
        'queries'    => 'Queries',
    ];

    public function __construct(private AccumulationMiiService $svc) {}

    /** GET /accumulation-mii */
    public function index(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        set_time_limit(300);
        if ($request->boolean('refresh')) {
            $this->svc->clearCache();
            return redirect()->route('accumulation.index', $request->except(['refresh', 'page']));
        }

        try {
            $data = $this->svc->loadAll();
        } catch (\Throwable $e) {
            report($e);
            return view('accumulation-mii', ['error' => $e->getMessage(), 'tab' => 'avancement', 'tabs' => self::TABS]);
        }

        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'avancement';
        $filters = $this->filters($request);
        $view = ['data' => $data, 'tab' => $tab, 'tabs' => self::TABS, 'filters' => $filters,
                 'statusLabels' => AccumulationMiiService::STATUS_LABELS, 'statusColors' => AccumulationMiiService::STATUS_COLORS];

        $all = collect($data['households']);
        $view['villages'] = $all->pluck('village')->unique()->sort()->values();
        $view['grappes']  = $all->when($filters['village'] !== '', fn($c) => $c->where('village', $filters['village']))
                                ->pluck('grappe')->unique()->sort(SORT_NATURAL)->values();
        $view['dags']     = $all->pluck('dagLabel')->unique()->sort(SORT_NATURAL)->values();

        if ($tab === 'menages') {
            $rows    = $this->filtered($all, $filters);
            $perPage = 100;
            $pages   = max(1, (int) ceil($rows->count() / $perPage));
            $page    = min($pages, max(1, (int) $request->query('page', 1)));
            $view   += ['rows' => $rows->slice(($page - 1) * $perPage, $perPage), 'filteredCount' => $rows->count(),
                        'page' => $page, 'pages' => $pages];
        }
        if ($tab === 'resultats') {
            $view['compare'] = in_array($request->query('compare'), ['bras', 'cohorte'], true) ? $request->query('compare') : 'bras';
            $view['themes']  = AccumulationThemes::analyse($data['openAnswers']);
        }
        if ($tab === 'queries') {
            $sev  = (string) $request->query('severity', '');
            $code = (string) $request->query('code', '');
            $queries = collect($data['queries'])
                ->when($sev !== '',  fn($c) => $c->where('severity', $sev))
                ->when($code !== '', fn($c) => $c->where('code', $code))->values();
            // Tablette du binôme (le formulaire Kobo n'en a pas : déduite des saisies REDCap du suivi 6 mois)
            try {
                $tabletOf = app(TabletActivityReport::class)->accumulationTabletResolver();
                $queries  = $queries->map(fn($qq) => $qq + ['tablet' => $qq['binome'] !== '' ? ($tabletOf($qq['binome'], substr((string) $qq['date'], 0, 10)) ?? '') : '']);
            } catch (\Throwable $e) {
                report($e);
                $view['tabletError'] = 'Tablettes indisponibles (REDCap injoignable) : ' . $e->getMessage();
            }
            $view['queries'] = $queries;
            $view['querySev']  = $sev;
            $view['queryCode'] = $code;
            $view['queryCodes'] = AccumulationMiiService::QUERY_CODES;
        }
        return view('accumulation-mii', $view);
    }

    /** GET /accumulation-mii/pdf — liste des ménages par village / grappe (restants par défaut) */
    public function pdf(Request $request): \Illuminate\Http\Response
    {
        set_time_limit(300);
        $data    = $this->svc->loadAll();
        $filters = $this->filters($request);
        $only    = $request->query('only', 'remaining') === 'all' ? 'all' : 'remaining';

        $rows = $this->filtered(collect($data['households']), $filters)
            ->when($only === 'remaining', fn($c) => $c->where('status', '!=', 'realise'));

        $groups = $rows->groupBy('grappe')
            ->map(fn($g, $k) => ['label' => $k, 'rows' => $g->sortBy('id')->values()])
            ->sortBy('label', SORT_NATURAL)->values();

        $viewData = ['groups' => $groups, 'only' => $only, 'statusLabels' => AccumulationMiiService::STATUS_LABELS,
                     'formName' => $data['formName']];

        if ($request->query('format') === 'html') {
            return response()->view('accumulation-mii-pdf', $viewData + ['printMode' => true]);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('accumulation-mii-pdf', $viewData);
        $pdf->setPaper('A4', 'landscape');
        $pdf->setOption(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => false, 'isPhpEnabled' => false,
                         'defaultFont' => 'dejavu sans', 'dpi' => 96]);
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $grey   = [0.4, 0.45, 0.55];
        $canvas->page_text(28, $canvas->get_height() - 24,
            'ENDURE-Net · Accumulation et stockage des MII · Suivi 6 mois · imprimé le ' . now()->format('d/m/Y H:i'), $font, 7, $grey);
        $canvas->page_text($canvas->get_width() - 90, $canvas->get_height() - 24, 'Page {PAGE_NUM} / {PAGE_COUNT}', $font, 7, $grey);

        $scope = $filters['grappe'] ?: ($filters['village'] ?: 'tous-villages');
        $name  = 'accumulation-mii_' . str_replace([' ', '–'], ['', '-'], $scope) . ($only === 'remaining' ? '_restants' : '') . '_' . now()->format('Y-m-d') . '.pdf';
        return $pdf->download($name);
    }

    /**
     * GET /accumulation-mii/verbatims — réponses ouvertes en Excel pour l'analyse manuelle :
     * une feuille « Tous les verbatims », une feuille par question, la grille de codage automatique.
     */
    public function verbatims(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        set_time_limit(300);
        $data = $this->svc->loadAll();
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->getProperties()->setTitle('Accumulation des MII — verbatims')->setCreator('ENDURE-Net dashboard');

        $headers = ['Question', 'Libellé de la question', 'Section', 'Ménage', 'Village', 'Grappe', 'Bras', 'Cohorte',
                    'Date de visite', 'Binôme', 'ID soumission Kobo', 'Verbatim', 'Informative', 'Thèmes (codage automatique)', 'Codage manuel', 'Notes'];
        $labelsOf = fn(string $q) => collect(AccumulationThemes::CODEBOOK[$q] ?? [])->map(fn($t) => $t[0]);

        $rowsFor = function (array $oa) use ($labelsOf) {
            $labels = $labelsOf($oa['name']);
            return collect($oa['answers'])->map(fn($a) => [
                $oa['name'], $oa['label'], $oa['section'], $a['hh'], $a['village'] ?? '', $a['grappe'] ?? '', $a['bras'], $a['cohorte'],
                $a['date'], $a['binome'], $a['subId'] ?? '', $a['text'],
                AccumulationThemes::informative($a['text']) ? 'oui' : 'non',
                collect(AccumulationThemes::themesOf($oa['name'], $a['text']))->map(fn($k) => $labels[$k] ?? $k)->implode(' ; '),
                '', '',
            ])->all();
        };
        $fill = function (\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sh, array $rows) use ($headers) {
            $sh->fromArray($headers, null, 'A1');
            if ($rows) $sh->fromArray($rows, null, 'A2', true);
            $n    = count($rows) + 1;
            $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
            $sh->getStyle("A1:{$last}1")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $sh->getStyle("A1:{$last}1")->getFill()->setFillType('solid')->getStartColor()->setRGB('1E293B');
            $sh->freezePane('A2');
            $sh->setAutoFilter("A1:{$last}{$n}");
            foreach (['A' => 12, 'B' => 40, 'C' => 28, 'D' => 18, 'E' => 12, 'F' => 18, 'G' => 15, 'H' => 11, 'I' => 12, 'J' => 22, 'K' => 12, 'L' => 70, 'M' => 11, 'N' => 45, 'O' => 30, 'P' => 30] as $col => $w) {
                $sh->getColumnDimension($col)->setWidth($w);
            }
            $sh->getStyle("L2:L{$n}")->getAlignment()->setWrapText(true);
            $sh->getStyle("N2:N{$n}")->getAlignment()->setWrapText(true);
        };

        // Feuille 1 : tous les verbatims
        $fill($book->getActiveSheet()->setTitle('Tous les verbatims'), collect($data['openAnswers'])->flatMap($rowsFor)->all());

        // Une feuille par question
        foreach ($data['openAnswers'] as $oa) {
            $fill($book->createSheet()->setTitle(mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], '-', $oa['name']), 0, 31)), $rowsFor($oa));
        }

        // Grille de codage
        $g = $book->createSheet()->setTitle('Grille de codage');
        $g->fromArray(['Question', 'Groupe', 'Thème', 'Motifs recherchés (texte sans accents, minuscules)'], null, 'A1');
        $r = 2;
        foreach (AccumulationThemes::CODEBOOK as $q => $themes) {
            foreach ($themes as [$label, $regex, $group]) {
                $g->fromArray([$q, $group, $label, trim($regex, '/')], null, "A{$r}", true);
                $r++;
            }
        }
        $g->getStyle('A1:D1')->getFont()->setBold(true);
        foreach (['A' => 18, 'B' => 14, 'C' => 60, 'D' => 110] as $col => $w) $g->getColumnDimension($col)->setWidth($w);
        $g->setCellValue('A' . ($r + 1), 'Codage déductif par mots-clés, indicatif : une réponse peut relever de plusieurs thèmes ; « RAS », « non », « rien » sont comptées comme non informatives. Utiliser la colonne « Codage manuel » pour l\'analyse de référence.');

        $book->setActiveSheetIndex(0);
        $name = 'accumulation-mii_verbatims_' . now()->format('Y-m-d') . '.xlsx';
        return response()->streamDownload(function () use ($book) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Réponses d'une question filtrées par texte (verbatim ou ID ménage), bras et cohorte */
    private static function filterAnswers(array $answers, Request $request): array
    {
        $q    = mb_strtolower(trim((string) $request->query('q', '')));
        $bras = (string) $request->query('bras', '');
        $coh  = (string) $request->query('coh', '');
        return array_values(array_filter($answers, fn($a) =>
            ($q === '' || str_contains(mb_strtolower($a['text'] . ' ' . $a['hh']), $q))
            && ($bras === '' || $a['bras'] === $bras)
            && ($coh === '' || $a['cohorte'] === $coh)));
    }

    /** GET /accumulation-mii/ouvertes/question?name=A6[&q=&bras=&coh=] — contenu d'une question (chargé au dépliage) */
    public function openQuestion(Request $request): \Illuminate\Http\Response
    {
        $oa = collect($this->svc->loadAll()['openAnswers'])->firstWhere('name', (string) $request->query('name'));
        abort_if($oa === null, 404);
        $total = count($oa['answers']);
        $oa['answers'] = self::filterAnswers($oa['answers'], $request);
        return response()->view('partials.accum-open-body', ['oa' => $oa, 'total' => $total]);
    }

    /** GET /accumulation-mii/ouvertes/recherche?q=&bras=&coh= — nombre de réponses correspondantes par question */
    public function openSearch(Request $request): \Illuminate\Http\JsonResponse
    {
        return response()->json(collect($this->svc->loadAll()['openAnswers'])
            ->mapWithKeys(fn($oa) => [$oa['name'] => count(self::filterAnswers($oa['answers'], $request))]));
    }

    /** GET /accumulation-mii/photo/{submission}/{field} — photo jointe (relais authentifié vers Kobo) */
    public function photo(Request $request, int $submission, string $field)
    {
        abort_unless(in_array($field, ['photo_mii', 'photo_lieu'], true), 404);
        $size  = in_array($request->query('size'), ['small', 'medium'], true) ? $request->query('size') : 'large';
        $photo = $this->svc->photo($submission, $field, $size);
        abort_if($photo === null, 404, 'Photo non disponible');
        return response($photo[0], 200, ['Content-Type' => $photo[1], 'Cache-Control' => 'private, max-age=3600']);
    }

    private function filters(Request $request): array
    {
        return [
            'village' => (string) $request->query('village', ''),
            'grappe'  => (string) $request->query('grappe', ''),
            'cohorte' => (string) $request->query('cohorte', ''),
            'bras'    => (string) $request->query('bras', ''),
            'dag'     => (string) $request->query('dag', ''),
            'status'  => (string) $request->query('status', ''),
            'search'  => trim((string) $request->query('search', '')),
        ];
    }

    private function filtered(Collection $rows, array $f): Collection
    {
        return $rows
            ->when($f['village'] !== '', fn($c) => $c->where('village', $f['village']))
            ->when($f['grappe'] !== '',  fn($c) => $c->where('grappe', $f['grappe']))
            ->when($f['cohorte'] !== '', fn($c) => $c->where('cohorte', $f['cohorte']))
            ->when($f['bras'] !== '',    fn($c) => $c->where('bras', $f['bras']))
            ->when($f['dag'] !== '',     fn($c) => $c->where('dagLabel', $f['dag']))
            ->when($f['status'] === 'restants', fn($c) => $c->where('status', '!=', 'realise'))
            ->when($f['status'] !== '' && $f['status'] !== 'restants', fn($c) => $c->where('status', $f['status']))
            ->when($f['search'] !== '',  fn($c) => $c->filter(fn($r) =>
                str_contains(mb_strtolower($r['id'] . ' ' . $r['chef'] . ' ' . $r['contact'] . ' ' . $r['chefPhone']), mb_strtolower($f['search']))))
            ->values();
    }
}
