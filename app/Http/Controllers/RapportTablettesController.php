<?php

namespace App\Http\Controllers;

use App\Services\TabletActivityReport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Rapport d'activité journalier par binôme (tablette) pour un suivi : Cohortes A et B, Accumulation MII.
 * Page de consultation + PDF par tablette (ou toutes les tablettes, une par page).
 */
class RapportTablettesController extends Controller
{
    public function __construct(private TabletActivityReport $report) {}

    /** Sans date : toutes les données du suivi ; sans tablette : toutes. @return array{tp: string, debut: ?string, fin: ?string, tablet: ?string} */
    private function params(Request $request): array
    {
        $parse = function (?string $v) {
            try { return $v ? Carbon::parse($v)->format('Y-m-d') : null; } catch (\Throwable) { return null; }
        };
        $tps   = TabletActivityReport::timepoints();
        $tp    = array_key_exists((string) $request->query('suivi'), $tps) ? (string) $request->query('suivi') : array_key_first($tps);
        $debut = $parse($request->query('date_debut'));
        $fin   = $parse($request->query('date_fin'));
        if ($debut !== null && $fin !== null && $fin < $debut) [$debut, $fin] = [$fin, $debut];
        $tablet = trim((string) $request->query('tablet', '')) ?: null;
        return compact('tp', 'debut', 'fin', 'tablet');
    }

    private static function periodLabel(?string $debut, ?string $fin): string
    {
        $fmt = fn(string $d) => Carbon::parse($d)->locale('fr')->isoFormat('dddd D MMMM YYYY');
        return match (true) {
            $debut === null && $fin === null => 'Toutes les dates',
            $fin === null                    => 'Depuis le ' . $fmt($debut),
            $debut === null                  => 'Jusqu\'au ' . $fmt($fin),
            $debut === $fin                  => 'Journée du ' . $fmt($debut),
            default                          => 'Du ' . $fmt($debut) . ' au ' . $fmt($fin),
        };
    }

    /** Partie du nom de fichier PDF correspondant à la période */
    private static function periodSlug(?string $debut, ?string $fin): string
    {
        return match (true) {
            $debut === null && $fin === null => 'toutes-dates',
            $fin === null                    => "depuis_{$debut}",
            $debut === null                  => "jusqu-au_{$fin}",
            $debut === $fin                  => $debut,
            default                          => "{$debut}_au_{$fin}",
        };
    }

    /**
     * GET /suivis/rapport-tablettes?suivi=suivi6[&tablet=ts-23-06][&date_debut=][&date_fin=]
     * Sans date : tout le suivi. Avec une tablette : rapport éclaté jour par jour sur la période des données du suivi.
     */
    public function index(Request $request): View
    {
        set_time_limit(600);
        ['tp' => $tp, 'debut' => $debut, 'fin' => $fin, 'tablet' => $tablet] = $this->params($request);

        return view('rapport-tablettes', $this->report->build($tp, $debut, $fin, $tablet) + [
            'tp' => $tp, 'debut' => $debut, 'fin' => $fin, 'tablet' => $tablet, 'suivis' => TabletActivityReport::timepoints(),
            'periodLabel' => self::periodLabel($debut, $fin),
        ]);
    }

    /** GET /suivis/rapport-tablettes/pdf?suivi=&date_debut=&date_fin=&tablet=ts-23-06[&format=html] — tablet vide : toutes, une par page */
    public function pdf(Request $request): \Illuminate\Http\Response
    {
        set_time_limit(600);
        ['tp' => $tp, 'debut' => $debut, 'fin' => $fin, 'tablet' => $tablet] = $this->params($request);
        $data   = $this->report->build($tp, $debut, $fin, $tablet);
        $suivi  = TabletActivityReport::timepoints()[$tp];
        $period = self::periodLabel($debut, $fin);

        $viewData = $data + [
            'suiviLabel'  => $suivi, 'periodLabel' => $period, 'tp' => $tp,
            'generatedAt' => now()->locale('fr')->isoFormat('D MMMM YYYY [à] HH:mm'),
            'generatedBy' => $request->user()?->name ?? '',
            'printMode'   => $request->query('format') === 'html',
        ];
        if ($viewData['printMode']) {
            return response()->view('rapport-tablettes-pdf', $viewData);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('rapport-tablettes-pdf', $viewData);
        $pdf->setPaper('A4', 'landscape');
        $pdf->setOption(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => false, 'isPhpEnabled' => false,
                         'defaultFont' => 'dejavu sans', 'dpi' => 96]);
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $grey   = [0.4, 0.45, 0.55];
        $canvas->page_text(28, $canvas->get_height() - 22,
            "ENDURE-Net · Rapport d'activité par tablette · Suivi {$suivi} · {$period}", $font, 7, $grey);
        $canvas->page_text($canvas->get_width() - 80, $canvas->get_height() - 22, 'Page {PAGE_NUM} / {PAGE_COUNT}', $font, 7, $grey);

        $slug = $tablet !== null ? preg_replace('/[^A-Za-z0-9-]+/', '-', $tablet) : 'toutes-tablettes';
        return $pdf->download("rapport-tablette_{$slug}_{$tp}_" . self::periodSlug($debut, $fin) . '.pdf');
    }
}
