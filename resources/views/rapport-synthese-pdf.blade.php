<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Synthèse Suivi 6 mois — {{ $debut === $fin ? $debut : $debut . ' au ' . $fin }}</title>
@php
    $dayLbl = fn($d) => ucfirst(\Carbon\Carbon::parse($d)->locale('fr')->isoFormat('ddd D MMM YYYY'));
    $z = fn($v) => $v ? $v : '<span class="zero">0</span>';
    // Indicateurs du suivi des cohortes, répétés pour chaque bras
    $cols = [
        'visited' => 'Ménages visités',
        'found'   => 'Ménages trouvés',
        'netsA'   => 'Moustiq. suivies (A)',
        'netsB'   => 'Moustiq. retirées (B)',
    ];
    $armCls = ['1' => 'pd', '2' => 'g2'];
@endphp
<style>
/* Pas de « * » ni « html { margin:0 } » : dompdf porte les marges @page sur l'élément html */
body, div, p, h2, table, tr, td, th { margin:0; padding:0; box-sizing:border-box; }
/* Marges normales A4 : 2,5 cm de chaque côté (zone utile 16 × 24,7 cm) */
@page { margin: 25mm; size: A4 portrait; }
body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color:#1E293B; background:#fff; line-height:1.4; }

.head { border-bottom:2.5px solid #C41230; padding-bottom:6px; margin-bottom:10px; }
.head table { width:100%; border-collapse:collapse; }
.org   { font-size:6.5px; font-weight:bold; color:#94A3B8; text-transform:uppercase; letter-spacing:.12em; }
.title { font-size:13px; font-weight:bold; }
.per   { font-size:9px; color:#C41230; font-weight:bold; margin-top:2px; }
.meta  { text-align:right; vertical-align:bottom; font-size:7px; color:#64748B; }

/* Bandeau de partie : sépare clairement suivi des cohortes et Accumulation MII */
.part { margin:14px 0 6px; padding:5px 8px; color:#fff; font-size:9px; font-weight:bold; letter-spacing:.04em; text-transform:uppercase; }
.part.cohort { background:#1E293B; }
.part.accum  { background:#0F766E; }
.part small  { font-weight:normal; text-transform:none; letter-spacing:0; font-size:7.5px; }
h2 { font-size:8.5px; font-weight:bold; color:#1E293B; margin:9px 0 4px; }

table.t { width:100%; border-collapse:collapse; table-layout:fixed; }
table.t th { font-size:6.6px; font-weight:bold; padding:3px 2px; color:#fff; text-align:center; border:1px solid #fff; line-height:1.2; }
table.t th.l, table.t td.l { text-align:left; }
table.t thead th { background:#475569; }
table.t thead th.pd { background:#C41230; }
table.t thead th.g2 { background:#374151; }
table.t thead th.ac { background:#0F766E; }
table.t td { padding:3px 4px; border:1px solid #CBD5E1; text-align:center; font-size:8.5px; }
table.t td.first-pd, table.t td.first-g2 { border-left:1.5px solid #64748B; }
table.t tbody tr:nth-child(even) td { background:#F8FAFC; }
table.t tr.tot td { background:#E2E8F0 !important; font-weight:bold; border-top:1.5px solid #475569; }
.zero { color:#CBD5E1; }
.small { font-size:6.8px; color:#64748B; }
.pd-txt { color:#C41230; } .g2-txt { color:#374151; }

/* Cartes de la synthèse de la période */
.kpi { width:100%; border-collapse:separate; border-spacing:3px 0; }
.kpi td { background:#F8FAFC; border:1px solid #E2E8F0; padding:5px 3px; text-align:center; vertical-align:top; }
.kpi .grp { font-size:5.8px; font-weight:bold; text-transform:uppercase; letter-spacing:.06em; }
.kpi .lbl { font-size:6px; color:#64748B; text-transform:uppercase; }
.kpi .val { font-size:15px; font-weight:bold; }
.kpi .sub { font-size:6.2px; color:#475569; }
.ca { color:#92400E; } .cb { color:#1E3A5F; } .ck { color:#065F46; } .ok { color:#15803D; }
.note { font-size:6.6px; color:#64748B; margin-top:4px; line-height:1.5; }
.bad  { color:#B91C1C; }
.avoid { page-break-inside: avoid; }

.toolbar { position:sticky; top:0; background:#1E293B; color:#fff; padding:8px 14px; font-size:12px; }
.toolbar button { background:#C41230; color:#fff; border:none; border-radius:6px; padding:6px 14px; font-weight:bold; cursor:pointer; font-size:12px; margin-right:10px; }
/* Aperçu écran : la feuille A4 avec ses marges ; à l'impression, @page gère les marges */
.page { padding: {{ $printMode ? '25mm' : '0' }}; max-width: {{ $printMode ? '210mm' : 'none' }}; margin:0 auto; background:#fff; }
@if ($printMode) body { background:#E2E8F0; } .page { box-shadow:0 2px 12px rgba(0,0,0,.15); margin:16px auto; } @endif
@media print { .toolbar { display:none; } .page { padding:0; margin:0; box-shadow:none; max-width:none; } body { background:#fff; } }
</style>
</head>
<body>
@if ($printMode)
<div class="toolbar"><button onclick="window.print()">🖨 Imprimer / Enregistrer en PDF</button>Synthèse — {{ $periodLabel }}</div>
@endif
<div class="page">

<div class="head">
    <table><tr>
        <td>
            <div class="org">ENDURE-Net · AIRID</div>
            <div class="title">Synthèse des activités — Suivi 6 mois</div>
            <div class="per">{{ $periodLabel }}</div>
        </td>
        <td class="meta">Généré le {{ $generatedAt }}</td>
    </tr></table>
</div>

@php
    $pctF   = fn($n, $d) => $d > 0 ? number_format($n / $d * 100, 1, ',', ' ') . ' %' : '—';
    $finLbl = \Carbon\Carbon::parse($fin)->locale('fr')->isoFormat('D MMMM YYYY');
    $showK  = $withKobo && !$koboError;
@endphp

{{-- ════════════ 1. SYNTHÈSE DE LA PÉRIODE ════════════ --}}
<div class="avoid">
<div class="part cohort">1. Synthèse de la période</div>
<table class="kpi">
    <tr>
        <td><div class="grp ca">Cohorte A</div><div class="lbl">Ménages visités</div><div class="val ca">{{ $kpi['aVisited'] }}</div></td>
        <td><div class="grp ca">Cohorte A</div><div class="lbl">Suivis réalisés</div><div class="val ok">{{ $kpi['aDone'] }}</div>
            <div class="sub">{{ $pctF($kpi['aDone'], $kpi['aVisited']) }} des visités</div></td>
        <td><div class="grp ca">Cohorte A</div><div class="lbl">Non réalisés</div><div class="val bad">{{ $kpi['aNotDone'] }}</div>
            <div class="sub">{{ $kpi['aPartial'] }} en cours</div></td>
        <td><div class="grp ca">Cohorte A</div><div class="lbl">Moustiq. suivies (7b)</div><div class="val ca">{{ $kpi['aF7'] }}</div></td>
        <td><div class="grp cb">Cohorte B</div><div class="lbl">Ménages visités</div><div class="val cb">{{ $kpi['bHh'] }}</div></td>
        <td><div class="grp cb">Cohorte B</div><div class="lbl">Moustiq. retirées</div><div class="val cb">{{ $kpi['bWithdrawn'] }}</div>
            <div class="sub">{{ $kpi['bNets'] }} fiche(s) Form 10</div></td>
        @if ($showK)
        <td><div class="grp ck">Accumulation MII</div><div class="lbl">Visites</div><div class="val ck">{{ $kpi['kVisits'] }}</div>
            <div class="sub">{{ $kpi['kDone'] }} entretien(s) réalisé(s)</div></td>
        @endif
    </tr>
</table>
</div>

{{-- ════════════ 2. AVANCEMENT CUMULÉ ════════════ --}}
<div class="avoid">
<div class="part cohort">2. Avancement cumulé au {{ $finLbl }}</div>
<table class="t">
    <thead><tr><th class="l" style="width:30%">Activité</th><th>Attendus</th><th>Visités</th><th>Réalisés</th><th>% réalisé</th><th>Restants</th><th style="width:22%">Autres indicateurs</th></tr></thead>
    <tbody>
        <tr>
            <td class="l"><b class="ca">Cohorte A</b> — ménages (Avant suivi / 7b)</td>
            <td>{{ $cumulative['aExpected'] }}</td>
            <td>{{ $cumulative['aVisited'] }}</td>
            <td><b class="ok">{{ $cumulative['aDone'] }}</b></td>
            <td><b>{{ $pctF($cumulative['aDone'], $cumulative['aExpected']) }}</b></td>
            <td>{{ max(0, $cumulative['aExpected'] - $cumulative['aDone']) }}</td>
            <td class="l small">{{ $cumulative['aNotDone'] }} non réalisé(s) · {{ $cumulative['aF7'] }} moustiq. suivie(s)</td>
        </tr>
        <tr>
            <td class="l"><b class="cb">Cohorte B</b> — retraits (Form 10)</td>
            <td>—</td>
            <td>{{ $cumulative['bHh'] }}</td>
            <td><b class="ok">{{ $cumulative['bWithdrawn'] }}</b> <span class="small">moustiq.</span></td>
            <td>—</td><td>—</td>
            <td class="l small">{{ $cumulative['bNets'] }} fiche(s) Form 10</td>
        </tr>
        @if ($showK)
        <tr>
            <td class="l"><b class="ck">Accumulation MII</b> — ménages (Kobo)</td>
            <td>{{ $cumulative['kExpected'] ?? '—' }}</td>
            <td>{{ $cumulative['kHh'] }}</td>
            <td><b class="ok">{{ $cumulative['kDone'] }}</b></td>
            <td><b>{{ $cumulative['kExpected'] ? $pctF($cumulative['kDone'], $cumulative['kExpected']) : '—' }}</b></td>
            <td>{{ $cumulative['kExpected'] ? max(0, $cumulative['kExpected'] - $cumulative['kDone']) : '—' }}</td>
            <td class="l small">Entretiens consentis</td>
        </tr>
        @endif
    </tbody>
</table>
<p class="note">Cohorte B : le nombre de ménages attendus dépend du tirage aléatoire (sélection Cohorte B) ; seuls les retraits effectués sont comptés.</p>
</div>

{{-- ════════════ 3. RÉSUMÉ DE L'ATTRITION ════════════ --}}
<div class="avoid">
<div class="part cohort">3. Résumé de l'attrition — Cohorte A <small>— cumulé au {{ $finLbl }}, par bras</small></div>
<table class="t">
    <thead>
        <tr>
            <th class="l" rowspan="2" style="width:17%">Bras</th>
            <th colspan="3">Ménages</th>
            <th colspan="5">Moustiquaires de l'étude (Form 7b)</th>
        </tr>
        <tr>
            <th>Suivis réalisés</th><th>Perdus de vue</th><th>Attrition ménages</th>
            <th>Évaluées</th><th>Perdues</th><th>Attrition</th><th>dont usure</th><th>dont autres causes</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($arms as $k => $lbl)
        @php $a = $attrition[$k]; @endphp
        <tr>
            <td class="l"><b class="{{ $armCls[$k] }}-txt">{{ $lbl }}</b></td>
            <td>{{ $a['hhDone'] }}</td>
            <td>{{ $a['hhLost'] }}</td>
            <td><b>{{ $pctF($a['hhLost'], $a['hhClosed']) }}</b></td>
            <td>{{ $a['nets'] }}</td>
            <td>{{ $a['netsLost'] }}</td>
            <td><b class="{{ $armCls[$k] }}-txt" style="font-size:10px">{{ $pctF($a['netsLost'], $a['nets']) }}</b></td>
            <td>{{ $a['wear'] }} <span class="small">({{ $pctF($a['wear'], $a['nets']) }})</span></td>
            <td>{{ $a['other'] }} <span class="small">({{ $pctF($a['other'], $a['nets']) }})</span></td>
        </tr>
        @endforeach
    </tbody>
</table>
<p class="note">
    @foreach ($arms as $k => $lbl)
        @if ($attrition[$k]['hhLost'])
            <b>Perdus de vue {{ $lbl }}</b> : {{ collect($attrition[$k]['lostReasons'])->map(fn($n, $r) => "$r ($n)")->implode(', ') }}.
        @endif
        @if ($attrition[$k]['unknown'])
            {{ $attrition[$k]['unknown'] }} moustiquaire(s) perdue(s) {{ $lbl }} au sort « autre / ne sait pas ».
        @endif
    @endforeach
    <br><b>Attrition ménages</b> = suivis non réalisés / ménages clôturés (réalisés + non réalisés).
    <b>Attrition moustiquaires</b> = moustiquaires absentes / évaluées.
    <b>Usure</b> : détruite, jetée, utilisée à d'autres usages. <b>Autres causes</b> : volée, vendue, donnée, utilisée par la famille ailleurs.
</p>
</div>

{{-- ════════════ 4. SUIVI DES COHORTES A ET B, PAR BRAS ════════════ --}}
<div class="part cohort">4. Suivi des cohortes A et B <small>— par bras : PermaNet Dual / Interceptor G2</small></div>

@php
    // En-tête à deux niveaux : bras, puis indicateurs
    $thead = function (string $firstLbl) use ($arms, $cols, $armCls) {
        $h = '<thead><tr><th class="l" rowspan="2" style="width:19%">' . e($firstLbl) . '</th>';
        foreach ($arms as $k => $lbl) $h .= '<th colspan="' . count($cols) . '" class="' . $armCls[$k] . '">' . e($lbl) . '</th>';
        $h .= '</tr><tr>';
        foreach ($arms as $k => $lbl) {
            foreach ($cols as $c) $h .= '<th class="' . $armCls[$k] . '">' . e($c) . '</th>';
        }
        return $h . '</tr></thead>';
    };
    $cells = function (array $armsData) use ($arms, $cols, $armCls, $z) {
        $h = '';
        foreach ($arms as $k => $lbl) {
            $i = 0;
            foreach ($cols as $c => $cl) $h .= '<td' . ($i++ === 0 ? ' class="first-' . $armCls[$k] . '"' : '') . '>' . $z($armsData[$k][$c] ?? 0) . '</td>';
        }
        return $h;
    };
    $nCols = 1 + count($arms) * count($cols);
@endphp

<div class="avoid">
<h2>Tableau 1 — Résumé par date</h2>
<table class="t">
    {!! $thead('Date') !!}
    <tbody>
        @forelse ($byDate as $r)
        <tr><td class="l">{{ $dayLbl($r['label']) }}</td>{!! $cells($r['arms']) !!}</tr>
        @empty
        <tr><td colspan="{{ $nCols }}">Aucune activité sur la période.</td></tr>
        @endforelse
        @if (count($byDate) > 1)
        <tr class="tot"><td class="l">Total</td>{!! $cells($total) !!}</tr>
        @endif
    </tbody>
</table>
</div>

<div class="avoid">
<h2>Tableau 2 — Détail par tablette</h2>
<table class="t">
    {!! $thead('Tablette') !!}
    <tbody>
        @forelse ($byTablet as $r)
        <tr><td class="l">{{ $r['label'] }}{{ !empty($r['inferred']) ? ' *' : '' }}</td>{!! $cells($r['arms']) !!}</tr>
        @empty
        <tr><td colspan="{{ $nCols }}">Aucune activité sur la période.</td></tr>
        @endforelse
        @if (count($byTablet) > 1)
        <tr class="tot"><td class="l">Total</td>{!! $cells($total) !!}</tr>
        @endif
    </tbody>
</table>
<p class="note">
    <b>Ménages visités</b> : ménages Cohorte A visités + ménages Cohorte B visités.
    <b>Ménages trouvés</b> : ménages Cohorte A présents (Avant suivi, Q2) + ménages Cohorte B visités.
    <b>Moustiq. suivies (A)</b> : fiches Form 7b de la Cohorte A.
    <b>Moustiq. retirées (B)</b> : moustiquaires de la Cohorte B effectivement retirées et remplacées (Form 10).
    @if ($hasInferredB)<br>* Tablette de la Cohorte B déduite des initiales de l'agent (le Form 10 n'enregistre pas la tablette).@endif
    @if ($noArm)<br><span class="bad">{{ $noArm }} ménage(s) sans bras connu, non comptés dans ces tableaux.</span>@endif
</p>
</div>

{{-- ════════════ PARTIE 2 : ACCUMULATION MII (FORMULAIRE KOBO) ════════════ --}}
@if ($withKobo)
<div class="avoid">
<div class="part accum">5. Accumulation, stockage et utilisation des MII <small>— formulaire KoboToolbox, distinct du suivi REDCap</small></div>

@if ($koboError)
    <p class="note bad">{{ $koboError }}</p>
@else
<table style="width:100%; border-collapse:collapse"><tr>
    <td style="width:49%; vertical-align:top; padding-right:2%">
        <h2>Tableau 3 — Ménages enquêtés par date</h2>
        <table class="t">
            <thead><tr><th class="l ac" style="width:40%">Date</th><th class="pd">PermaNet Dual</th><th class="g2">Interceptor G2</th><th class="ac">Total</th></tr></thead>
            <tbody>
                @forelse ($accumByDate as $r)
                <tr><td class="l">{{ $dayLbl($r['label']) }}</td><td>{!! $z($r['1']) !!}</td><td>{!! $z($r['2']) !!}</td><td><b>{{ $r['all'] }}</b></td></tr>
                @empty
                <tr><td colspan="4">Aucun entretien sur la période.</td></tr>
                @endforelse
                @if (count($accumByDate) > 1)
                <tr class="tot"><td class="l">Total</td><td>{{ $accumTotal['1'] }}</td><td>{{ $accumTotal['2'] }}</td><td>{{ $accumTotal['all'] }}</td></tr>
                @endif
            </tbody>
        </table>
    </td>
    <td style="width:49%; vertical-align:top">
        <h2>Tableau 4 — Ménages enquêtés par binôme</h2>
        <table class="t">
            <thead><tr><th class="l ac" style="width:40%">Binôme</th><th class="pd">PermaNet Dual</th><th class="g2">Interceptor G2</th><th class="ac">Total</th></tr></thead>
            <tbody>
                @forelse ($accumByBinome as $r)
                <tr><td class="l">{{ $r['label'] }}</td><td>{!! $z($r['1']) !!}</td><td>{!! $z($r['2']) !!}</td><td><b>{{ $r['all'] }}</b></td></tr>
                @empty
                <tr><td colspan="4">Aucun entretien sur la période.</td></tr>
                @endforelse
                @if (count($accumByBinome) > 1)
                <tr class="tot"><td class="l">Total</td><td>{{ $accumTotal['1'] }}</td><td>{{ $accumTotal['2'] }}</td><td>{{ $accumTotal['all'] }}</td></tr>
                @endif
            </tbody>
        </table>
    </td>
</tr></table>
<p class="note">
    Ménages enquêtés = entretiens réalisés avec consentement. Présentés par binôme : le formulaire Kobo n'enregistre pas le numéro de tablette.
    @if ($accumTotal['all'] > $accumTotal['1'] + $accumTotal['2'])
        <br>{{ $accumTotal['all'] - $accumTotal['1'] - $accumTotal['2'] }} ménage(s) hors liste cible (bras inconnu), compté(s) seulement dans le total.
    @endif
</p>
@endif
</div>
@endif

</div>
</body>
</html>
