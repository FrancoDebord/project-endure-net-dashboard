<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Rapport par tablette — Suivi {{ $suiviLabel }} — {{ $periodLabel }}</title>
@php
    $dayLbl = fn($d) => \Carbon\Carbon::parse($d)->locale('fr')->isoFormat('ddd D MMM YYYY');
    $z = fn($v) => $v ? $v : '<span class="zero">0</span>';
@endphp
<style>
body, body * { margin:0; padding:0; box-sizing:border-box; }
@page { margin: 10mm 12mm 14mm 12mm; size: A4 landscape; }
body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color:#1E293B; background:#fff; line-height:1.45; }

.doc-header { border-bottom:3px solid #C41230; padding-bottom:5px; margin-bottom:6px; }
.doc-header table { width:100%; border-collapse:collapse; }
.logo { width:40px; height:40px; background:#C41230; color:#fff; border-radius:6px; text-align:center; line-height:40px; font-size:9px; font-weight:bold; }
.h-org   { font-size:6.5px; font-weight:bold; color:#94A3B8; text-transform:uppercase; letter-spacing:.12em; }
.h-title { font-size:13px; font-weight:bold; }
.h-sub   { font-size:9px; color:#C41230; font-weight:bold; margin-top:2px; }
.h-meta  { text-align:right; vertical-align:top; font-size:7px; color:#64748B; width:330px; }
.h-meta b { color:#1E293B; }

h2 { font-size:9px; font-weight:bold; text-transform:uppercase; letter-spacing:.06em; color:#fff;
     background:#1E293B; padding:3px 8px; border-radius:3px 3px 0 0; margin-top:6px; }
h2.a { background:#92400E; } h2.b { background:#1E3A5F; } h2.q { background:#065F46; }
.note { font-size:6.8px; color:#64748B; font-style:italic; margin-top:3px; }

.kpi { width:100%; border-collapse:separate; border-spacing:4px 4px; margin:0 -4px; }
.kpi td { background:#F8FAFC; border:1px solid #E2E8F0; border-radius:4px; padding:3px 5px; text-align:center; vertical-align:top; }
.kpi .lbl { font-size:6.3px; color:#64748B; text-transform:uppercase; letter-spacing:.04em; }
.kpi .val { font-size:13px; font-weight:bold; }
.ca { color:#92400E; } .cb { color:#1E3A5F; } .ck { color:#5B21B6; }

table.t { width:100%; border-collapse:collapse; border:1px solid #94A3B8; page-break-inside:auto; }
table.t tr { page-break-inside:avoid; }
table.t th { font-size:6.8px; font-weight:bold; text-transform:uppercase; letter-spacing:.03em; padding:3px 4px;
             border:1px solid #94A3B8; background:#F1F5F9; color:#334155; text-align:center; }
table.t th.ga { background:#FEF3C7; color:#92400E; } table.t th.gb { background:#DBEAFE; color:#1E3A5F; } table.t th.gk { background:#EDE9FE; color:#5B21B6; }
table.t td { padding:1.6px 5px; border:1px solid #CBD5E1; text-align:center; font-size:8.2px; }
table.t td.l { text-align:left; }
table.t tbody tr:nth-child(even) td { background:#F8FAFC; }
table.t tr.tot td { background:#E2E8F0 !important; font-weight:bold; border-top:1.5px solid #64748B; }
.zero { color:#CBD5E1; }
.small { font-size:6.6px; color:#64748B; }
.mono { font-family: DejaVu Sans Mono, monospace; }

.sign { width:100%; border-collapse:collapse; margin-top:8px; page-break-inside:avoid; }
.sign td { width:50%; vertical-align:top; padding:4px 8px; border:1px solid #CBD5E1; height:42px; font-size:7.5px; }
.break { page-break-before:always; }
table.t tr.idle td { color:#94A3B8; background:#FAFAFA !important; }
.dayblock { margin-top:9px; }
.day-h { font-size:7.8px; font-weight:bold; padding:3px 6px; background:#F1F5F9; border:1px solid #94A3B8; border-bottom:none; page-break-after:avoid; }

.toolbar { position:sticky; top:0; background:#1E293B; color:#fff; padding:8px 14px; font-size:12px; display:flex; gap:10px; align-items:center; z-index:9; }
.toolbar button { background:#C41230; color:#fff; border:none; border-radius:6px; padding:6px 14px; font-weight:bold; cursor:pointer; font-size:12px; }
.page { padding: {{ $printMode ? '14px 20px' : '0' }}; max-width: {{ $printMode ? '297mm' : 'none' }}; margin:0 auto; }
@media print { .toolbar { display:none; } .page { padding:0; } }
</style>
</head>
<body>
@if ($printMode)
<div class="toolbar">
    <button onclick="window.print()">🖨 Imprimer / Enregistrer en PDF</button>
    <span>Rapport par tablette — Suivi {{ $suiviLabel }} — {{ $periodLabel }}</span>
</div>
@endif
<div class="page">

@forelse ($tablets as $t)
<div class="{{ $loop->first ? '' : 'break' }}">
    <div class="doc-header">
        <table><tr>
            <td style="width:48px"><div class="logo">CREC</div></td>
            <td>
                <div class="h-org">ENDURE-Net · Suivi des cohortes A et B{{ $hasKobo ? ' · Accumulation MII' : '' }}</div>
                <div class="h-title">Rapport d'activité du binôme — tablette <span class="mono">{{ $t['tablet'] }}</span></div>
                <div class="h-sub">Suivi {{ $suiviLabel }} · {{ $periodLabel }}</div>
            </td>
            <td class="h-meta">
                Agents (initiales) : <b>{{ $t['agents'] ?: '—' }}</b><br>
                @if ($t['binomes'])Binôme Accum. MII : <b>{{ $t['binomes'] }}</b><br>@endif
                Villages : <b>{{ $t['villages'] ?: '—' }}</b><br>
                Édité le {{ $generatedAt }}@if ($generatedBy) par {{ $generatedBy }}@endif
            </td>
        </tr></table>
    </div>

    @php $m = $t['total']; @endphp
    <table class="kpi"><tr>
        <td><div class="lbl ca">A · ménages visités</div><div class="val ca">{{ $m['aVisited'] }}</div></td>
        <td><div class="lbl ca">A · ménages suivis</div><div class="val ca">{{ $m['aFollowed'] }}</div></td>
        <td><div class="lbl ca">A · moustiquaires suivies</div><div class="val ca">{{ $m['aNets'] }}</div></td>
        <td><div class="lbl cb">B · ménages visités</div><div class="val cb">{{ $m['bVisited'] }}</div></td>
        <td><div class="lbl cb">B · ménages suivis</div><div class="val cb">{{ $m['bFollowed'] }}</div></td>
        <td><div class="lbl cb">B · moustiquaires retirées</div><div class="val cb">{{ $m['bWithdrawn'] }}</div></td>
        @if ($hasKobo)<td><div class="lbl ck">Accum. MII · ménages visités</div><div class="val ck">{{ $m['kVisited'] }}</div></td>
        <td><div class="lbl ck">Accum. MII · entretiens réalisés</div><div class="val ck">{{ $m['kDone'] }}</div></td>@endif
    </tr></table>

    <h2>Activité jour par jour — {{ count($t['calendar']) }} jour(s), {{ $t['activeDays'] }} actif(s)</h2>
    <table class="t">
        <thead>
            <tr><th rowspan="2">Date</th><th class="ga" colspan="3">Cohorte A</th><th class="gb" colspan="3">Cohorte B</th>@if ($hasKobo)<th class="gk" colspan="2">Accumulation MII</th>@endif</tr>
            <tr><th class="ga">Ménages visités</th><th class="ga">Ménages suivis</th><th class="ga">Moustiq. suivies</th>
                <th class="gb">Ménages visités</th><th class="gb">Ménages suivis</th><th class="gb">Moustiq. retirées</th>
                @if ($hasKobo)<th class="gk">Ménages visités</th><th class="gk">Entretiens réalisés</th>@endif</tr>
        </thead>
        <tbody>
        @foreach ($t['calendar'] as $d => $c)
            @php $dm = $c; @endphp
            <tr class="{{ array_sum($dm) ? '' : 'idle' }}"><td class="l" style="white-space:nowrap">{{ $dayLbl($d) }}</td>
                <td>{!! $z($dm['aVisited']) !!}</td><td>{!! $z($dm['aFollowed']) !!}</td><td>{!! $z($dm['aNets']) !!}</td>
                <td>{!! $z($dm['bVisited']) !!}</td><td>{!! $z($dm['bFollowed']) !!}</td><td>{!! $z($dm['bWithdrawn']) !!}</td>
                @if ($hasKobo)<td>{!! $z($dm['kVisited']) !!}</td><td>{!! $z($dm['kDone']) !!}</td>@endif</tr>
        @endforeach
            <tr class="tot"><td class="l">Total</td>
                <td>{{ $m['aVisited'] }}</td><td>{{ $m['aFollowed'] }}</td><td>{{ $m['aNets'] }}</td>
                <td>{{ $m['bVisited'] }}</td><td>{{ $m['bFollowed'] }}</td><td>{{ $m['bWithdrawn'] }}</td>
                @if ($hasKobo)<td>{{ $m['kVisited'] }}</td><td>{{ $m['kDone'] }}</td>@endif</tr>
        </tbody>
    </table>
    <p class="note">Cohorte A : visité = au moins un formulaire du suivi ; suivi = suivi réalisé (Avant suivi) ; moustiquaires suivies = Form 7 saisis.
        Cohorte B : visité = Form 10a ou Form 10 ; suivi = au moins un Form 10 ; moustiquaires retirées = Form 10 avec retrait.
        @if ($hasKobo)Accumulation MII (Kobo) : visité = formulaire soumis ; entretien réalisé = statut « réalisé » ; tablette déduite des initiales des agents du binôme (tablette utilisée le même jour dans REDCap).@endif
        Période : du premier au dernier jour de données du suivi (toutes tablettes), limitée aux dates choisies ; les jours sans activité sont grisés.</p>

    <table class="sign"><tr>
        <td><b>Binôme (noms et signatures)</b></td>
        <td><b>Superviseur (nom, date et signature)</b></td>
    </tr></table>
</div>
@empty
    <p style="font-size:10px;padding:20px">Aucune activité enregistrée pour cette période ({{ $periodLabel }}, suivi {{ $suiviLabel }}).</p>
@endforelse

</div>
</body>
</html>
