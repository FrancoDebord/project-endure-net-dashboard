<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Rapport agents — Suivi 6 mois — {{ $debut === $fin ? $debut : $debut . ' au ' . $fin }}</title>
@php
    $pct = fn($n, $d) => $d > 0 ? number_format($n / $d * 100, 1, ',', ' ') . ' %' : '—';
    $dayLbl = fn($d) => \Carbon\Carbon::parse($d)->locale('fr')->isoFormat('dddd D MMMM YYYY');
    $finLbl = \Carbon\Carbon::parse($fin)->locale('fr')->isoFormat('D MMMM YYYY');
    $z = fn($v) => $v ? $v : '<span class="zero">0</span>';
@endphp
<style>
/* Pas de « * » : dompdf porte les marges @page sur l élément html, que « * { margin:0 } » annulait */
body, body * { margin:0; padding:0; box-sizing:border-box; }
@page { margin: 12mm 11mm 16mm 11mm; size: A4 portrait; }
body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color:#1E293B; background:#fff; line-height:1.45; }

.doc-header { border-bottom:3px solid #C41230; padding-bottom:7px; margin-bottom:12px; }
.doc-header table { width:100%; border-collapse:collapse; }
.logo { width:40px; height:40px; background:#C41230; color:#fff; border-radius:6px; text-align:center;
        line-height:40px; font-size:9px; font-weight:bold; }
.h-org   { font-size:6.5px; font-weight:bold; color:#94A3B8; text-transform:uppercase; letter-spacing:.12em; }
.h-title { font-size:13px; font-weight:bold; }
.h-sub   { font-size:9px; color:#C41230; font-weight:bold; margin-top:2px; }
.h-meta  { text-align:right; vertical-align:top; font-size:7px; color:#64748B; width:170px; }
.h-meta b { color:#1E293B; }

h2 { font-size:9.5px; font-weight:bold; text-transform:uppercase; letter-spacing:.06em; color:#fff;
     background:#1E293B; padding:4px 8px; border-radius:3px 3px 0 0; margin-top:14px; }
h2.a { background:#92400E; } h2.b { background:#1E3A5F; } h2.k { background:#065F46; }
.note { font-size:6.8px; color:#64748B; font-style:italic; margin-top:3px; }

.kpi { width:100%; border-collapse:separate; border-spacing:4px 4px; margin:0 -4px; }
.kpi td { background:#F8FAFC; border:1px solid #E2E8F0; border-radius:4px; padding:5px 6px; text-align:center; vertical-align:top; }
.kpi .grp { font-size:6px; font-weight:bold; text-transform:uppercase; letter-spacing:.08em; }
.kpi .lbl { font-size:6.3px; color:#64748B; text-transform:uppercase; letter-spacing:.04em; }
.kpi .val { font-size:16px; font-weight:bold; }
.kpi .sub { font-size:6.5px; color:#475569; }
.ca { color:#92400E; } .cb { color:#1E3A5F; } .ck { color:#065F46; } .ok { color:#15803D; } .bad { color:#B91C1C; }

table.t { width:100%; border-collapse:collapse; border:1px solid #94A3B8; page-break-inside:auto; }
table.t tr { page-break-inside:avoid; }
table.t th { font-size:6.4px; font-weight:bold; text-transform:uppercase; letter-spacing:.03em; padding:3px 4px;
             border:1px solid #94A3B8; background:#F1F5F9; color:#334155; text-align:center; }
table.t th.ga { background:#FEF3C7; color:#92400E; } table.t th.gb { background:#DBEAFE; color:#1E3A5F; }
table.t th.gk { background:#D1FAE5; color:#065F46; }
table.t td { padding:3px 4px; border:1px solid #CBD5E1; text-align:center; font-size:7.8px; }
table.t td.l { text-align:left; }
table.t tbody tr:nth-child(even) td { background:#F8FAFC; }
table.t tr.tot td { background:#E2E8F0 !important; font-weight:bold; border-top:1.5px solid #64748B; }
.zero { color:#CBD5E1; }
.small { font-size:6.8px; color:#64748B; }

.day { page-break-inside:avoid; margin-top:8px; }
.day-h { font-size:8px; font-weight:bold; padding:3px 6px; background:#F1F5F9; border:1px solid #94A3B8; border-bottom:none; }

.sign { width:100%; border-collapse:collapse; margin-top:16px; page-break-inside:avoid; }
.sign td { width:50%; vertical-align:top; padding:6px 8px; border:1px solid #CBD5E1; height:70px; font-size:7.5px; }
.lines div { border-bottom:1px dotted #94A3B8; height:15px; }

.toolbar { position:sticky; top:0; background:#1E293B; color:#fff; padding:8px 14px; font-size:12px; display:flex; gap:10px; align-items:center; z-index:9; }
.toolbar button { background:#C41230; color:#fff; border:none; border-radius:6px; padding:6px 14px; font-weight:bold; cursor:pointer; font-size:12px; }
.page { padding: {{ $printMode ? '14px 20px' : '0' }}; max-width: {{ $printMode ? '210mm' : 'none' }}; margin:0 auto; }
@media print { .toolbar { display:none; } .page { padding:0; } }
</style>
</head>
<body>
@if ($printMode)
<div class="toolbar">
    <button onclick="window.print()">🖨 Imprimer / Enregistrer en PDF</button>
    <span>Aperçu du rapport — {{ $periodLabel }}</span>
</div>
@endif
<div class="page">

{{-- ── En-tête ─────────────────────────────────────────────────────────── --}}
<div class="doc-header">
    <table><tr>
        <td style="width:46px"><div class="logo">AIRID</div></td>
        <td style="padding-left:8px">
            <div class="h-org">ENDURE-Net · AIRID · District de Dassa-Zoumè</div>
            <div class="h-title">Rapport d'activité des agents de terrain — Suivi 6 mois</div>
            <div class="h-sub">{{ ucfirst($periodLabel) }}</div>
        </td>
        <td class="h-meta">
            Généré le <b>{{ $generatedAt }}</b><br>
            @if ($generatedBy) Par <b>{{ $generatedBy }}</b><br> @endif
            Jours d'activité : <b>{{ $kpi['days'] }}</b><br>
            Agents REDCap : <b>{{ $kpi['agents'] }}</b>@if ($withKobo) · Binômes Kobo : <b>{{ $kpi['binomes'] }}</b>@endif
        </td>
    </tr></table>
</div>

{{-- ── Synthèse de la période ──────────────────────────────────────────── --}}
<h2>Synthèse de la période</h2>
<table class="kpi">
    <tr>
        <td><div class="grp ca">Cohorte A</div><div class="lbl">Ménages visités</div><div class="val ca">{{ $kpi['aVisited'] }}</div></td>
        <td><div class="grp ca">Cohorte A</div><div class="lbl">Suivis réalisés</div><div class="val ok">{{ $kpi['aDone'] }}</div>
            <div class="sub">{{ $pct($kpi['aDone'], $kpi['aVisited']) }} des visités</div></td>
        <td><div class="grp ca">Cohorte A</div><div class="lbl">Non réalisés</div><div class="val bad">{{ $kpi['aNotDone'] }}</div>
            <div class="sub">{{ $kpi['aPartial'] }} en cours</div></td>
        <td><div class="grp ca">Cohorte A</div><div class="lbl">Moustiq. évaluées (F7)</div><div class="val ca">{{ $kpi['aF7'] }}</div></td>
        <td><div class="grp cb">Cohorte B</div><div class="lbl">Ménages visités</div><div class="val cb">{{ $kpi['bHh'] }}</div></td>
        <td><div class="grp cb">Cohorte B</div><div class="lbl">Moustiq. prélevées</div><div class="val cb">{{ $kpi['bNets'] }}</div>
            <div class="sub">{{ $kpi['bReplaced'] }} remplacée(s)</div></td>
        @if ($withKobo && !$koboError)
        <td><div class="grp ck">Accumulation MII</div><div class="lbl">Visites</div><div class="val ck">{{ $kpi['kVisits'] }}</div>
            <div class="sub">{{ $kpi['kDone'] }} entretien(s) réalisé(s)</div></td>
        @endif
    </tr>
</table>
@if ($koboError)<p class="note bad">{{ $koboError }}</p>@endif

{{-- ── Avancement cumulé ───────────────────────────────────────────────── --}}
<h2>Avancement cumulé au {{ $finLbl }}</h2>
<table class="t">
    <thead><tr><th style="width:28%">Activité</th><th>Attendus</th><th>Visités</th><th>Réalisés</th><th>% réalisé</th><th>Restants</th><th>Autres indicateurs</th></tr></thead>
    <tbody>
        <tr>
            <td class="l"><b class="ca">Cohorte A</b> — ménages (Avant suivi / F7)</td>
            <td>{{ $cumulative['aExpected'] }}</td>
            <td>{{ $cumulative['aVisited'] }}</td>
            <td><b class="ok">{{ $cumulative['aDone'] }}</b></td>
            <td><b>{{ $pct($cumulative['aDone'], $cumulative['aExpected']) }}</b></td>
            <td>{{ max(0, $cumulative['aExpected'] - $cumulative['aDone']) }}</td>
            <td class="l small">{{ $cumulative['aNotDone'] }} non réalisé(s) · {{ $cumulative['aF7'] }} moustiq. évaluée(s)</td>
        </tr>
        <tr>
            <td class="l"><b class="cb">Cohorte B</b> — prélèvements (Form 10)</td>
            <td>—</td>
            <td>{{ $cumulative['bHh'] }}</td>
            <td><b class="ok">{{ $cumulative['bNets'] }}</b> <span class="small">moustiq.</span></td>
            <td>—</td><td>—</td>
            <td class="l small">{{ $cumulative['bReplaced'] }} moustiq. remplacée(s)</td>
        </tr>
        @if ($withKobo && !$koboError)
        <tr>
            <td class="l"><b class="ck">Accumulation MII</b> — ménages (Kobo)</td>
            <td>{{ $cumulative['kExpected'] ?? '—' }}</td>
            <td>{{ $cumulative['kHh'] }}</td>
            <td><b class="ok">{{ $cumulative['kDone'] }}</b></td>
            <td><b>{{ $cumulative['kExpected'] ? $pct($cumulative['kDone'], $cumulative['kExpected']) : '—' }}</b></td>
            <td>{{ $cumulative['kExpected'] ? max(0, $cumulative['kExpected'] - $cumulative['kDone']) : '—' }}</td>
            <td class="l small">Entretiens consentis</td>
        </tr>
        @endif
    </tbody>
</table>
<p class="note">Cohorte B : le nombre de ménages attendus dépend du tirage aléatoire (sélection Cohorte B) ; seuls les prélèvements effectués sont comptés.</p>

{{-- ── Synthèse par agent ──────────────────────────────────────────────── --}}
<h2>Activité par agent — REDCap (Cohortes A et B){{ $singleDay ? '' : ' · total de la période' }}</h2>
@include('partials.rapport-agents-table', ['rows' => $byAgent, 'totals' => $agentTotals, 'showDays' => !$singleDay])

@if ($withKobo && !$koboError)
<h2 class="k">Accumulation MII (Kobo) — activité par binôme{{ $singleDay ? '' : ' · total de la période' }}</h2>
@include('partials.rapport-binomes-table', ['rows' => $byBinome, 'showDays' => !$singleDay])
@endif

{{-- ── Par village ─────────────────────────────────────────────────────── --}}
@if (count($byVillage))
<h2>Répartition par village</h2>
<table class="t">
    <thead>
        <tr><th rowspan="2" style="width:26%">Village</th><th colspan="2" class="ga">Cohorte A</th><th colspan="2" class="gb">Cohorte B</th>
            @if ($withKobo && !$koboError)<th colspan="2" class="gk">Accumulation MII</th>@endif</tr>
        <tr><th class="ga">Visités</th><th class="ga">Réalisés</th><th class="gb">Ménages</th><th class="gb">Moustiq.</th>
            @if ($withKobo && !$koboError)<th class="gk">Visites</th><th class="gk">Entretiens</th>@endif</tr>
    </thead>
    <tbody>
        @foreach ($byVillage as $v)
        <tr>
            <td class="l">{{ $v['village'] }}</td>
            <td>{!! $z($v['aVisited']) !!}</td><td>{!! $z($v['aDone']) !!}</td>
            <td>{!! $z($v['bHh']) !!}</td><td>{!! $z($v['bNets']) !!}</td>
            @if ($withKobo && !$koboError)<td>{!! $z($v['kVisits']) !!}</td><td>{!! $z($v['kDone']) !!}</td>@endif
        </tr>
        @endforeach
    </tbody>
</table>
@endif

{{-- ── Détail jour par jour ────────────────────────────────────────────── --}}
@if (!$singleDay && count($daily))
<h2>Détail jour par jour</h2>
@foreach ($daily as $d)
<div class="day">
    <div class="day-h">{{ ucfirst($dayLbl($d['date'])) }}</div>
    @if (count($d['agents']))
        @include('partials.rapport-agents-table', ['rows' => $d['agents'], 'totals' => null, 'showDays' => false, 'compact' => true])
    @endif
    @if ($withKobo && !$koboError && count($d['binomes']))
        <div style="height:3px"></div>
        @include('partials.rapport-binomes-table', ['rows' => $d['binomes'], 'showDays' => false])
    @endif
</div>
@endforeach
@endif

{{-- ── Points d'attention ──────────────────────────────────────────────── --}}
<h2 class="a">Points d'attention — Cohorte A : suivis non réalisés ou incomplets ({{ count($issues) }})</h2>
@if (count($issues))
<table class="t">
    <thead><tr><th>Date</th><th>Ménage</th><th>Village</th><th>Agent</th><th>Statut</th><th style="width:34%">Motif / formulaires manquants</th></tr></thead>
    <tbody>
        @foreach ($issues as $i)
        <tr>
            <td>{{ \Carbon\Carbon::parse($i['date'])->format('d/m/Y') }}</td>
            <td><b>{{ $i['hh'] }}</b></td>
            <td class="l">{{ $i['village'] }}</td>
            <td>{{ $i['agent'] }}</td>
            <td>{{ $i['status'] }}</td>
            <td class="l">{{ $i['detail'] }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
@else
<p class="note" style="padding:6px 2px">Aucun suivi non réalisé ou incomplet sur la période.</p>
@endif

{{-- ── Observations et visas ───────────────────────────────────────────── --}}
<table class="sign">
    <tr>
        <td><b>Observations / difficultés rencontrées</b>
            <div class="lines"><div></div><div></div><div></div></div></td>
        <td><b>Établi par</b> (superviseur terrain)<br><br>Nom : ……………………………………<br><br>Signature :</td>
    </tr>
</table>

<p class="note" style="margin-top:8px">
    Agents identifiés par leurs initiales saisies dans REDCap (Visite Ménage / Questionnaire Base / Form 7 pour la Cohorte A, Form 10 pour la Cohorte B) ;
    un ménage Cohorte A est rattaché à la date de l'« Avant suivi » (à défaut, de la Visite Ménage).
    « Réalisé » = suivi administré (Q5 de l'Avant suivi = Oui). Total ménages = ménages Cohorte A visités + ménages Cohorte B visités.
</p>

</div>
</body>
</html>
