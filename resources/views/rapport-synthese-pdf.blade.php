<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Synthèse Suivi 6 mois — {{ $debut === $fin ? $debut : $debut . ' au ' . $fin }}</title>
@php
    $dayLbl = fn($d) => ucfirst(\Carbon\Carbon::parse($d)->locale('fr')->isoFormat('ddd D MMM YYYY'));
    $z = fn($v) => $v ? $v : '<span class="zero">0</span>';
@endphp
<style>
* { margin:0; padding:0; box-sizing:border-box; }
@page { margin: 14mm 13mm; size: A4 portrait; }
body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color:#1E293B; background:#fff; line-height:1.45; }

.head { border-bottom:3px solid #C41230; padding-bottom:7px; margin-bottom:14px; }
.head table { width:100%; border-collapse:collapse; }
.org   { font-size:6.5px; font-weight:bold; color:#94A3B8; text-transform:uppercase; letter-spacing:.12em; }
.title { font-size:14px; font-weight:bold; }
.per   { font-size:9.5px; color:#C41230; font-weight:bold; margin-top:2px; }
.meta  { text-align:right; vertical-align:bottom; font-size:7px; color:#64748B; }

h2 { font-size:9px; font-weight:bold; text-transform:uppercase; letter-spacing:.06em; color:#1E293B; margin:16px 0 5px; }

table.t { width:100%; border-collapse:collapse; }
table.t th { font-size:7px; font-weight:bold; text-transform:uppercase; letter-spacing:.03em; padding:5px 5px;
             background:#1E293B; color:#fff; text-align:center; border:1px solid #1E293B; }
table.t th.l, table.t td.l { text-align:left; }
table.t td { padding:4px 6px; border:1px solid #CBD5E1; text-align:center; font-size:9px; }
table.t tbody tr:nth-child(even) td { background:#F8FAFC; }
table.t tr.tot td { background:#E2E8F0 !important; font-weight:bold; border-top:1.5px solid #475569; }
table.t tr.sep td { border-top:1.5px solid #64748B; }
.zero { color:#CBD5E1; }
.note { font-size:6.8px; color:#64748B; margin-top:4px; line-height:1.5; }
.bad  { color:#B91C1C; }

.toolbar { position:sticky; top:0; background:#1E293B; color:#fff; padding:8px 14px; font-size:12px; }
.toolbar button { background:#C41230; color:#fff; border:none; border-radius:6px; padding:6px 14px; font-weight:bold; cursor:pointer; font-size:12px; margin-right:10px; }
.page { padding: {{ $printMode ? '16px 22px' : '0' }}; max-width: {{ $printMode ? '210mm' : 'none' }}; margin:0 auto; }
@media print { .toolbar { display:none; } .page { padding:0; } }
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
            <div class="org">ENDURE-Net · CREC / AIRID</div>
            <div class="title">Synthèse des activités — Suivi 6 mois</div>
            <div class="per">{{ $periodLabel }}</div>
        </td>
        <td class="meta">Généré le {{ $generatedAt }}</td>
    </tr></table>
</div>

@php
    $cols = [
        'visited' => 'Ménages visités',
        'found'   => 'Ménages trouvés',
        'netsA'   => 'Moustiquaires suivies',
        'netsB'   => 'Moustiquaires retirées (Cohorte B)',
    ] + ($withKobo ? ['accum' => 'Ménages enquêtés Accumulation MII'] : []);
@endphp

{{-- ── Tableau 1 : par date ─────────────────────────────────────────────── --}}
<h2>1. Résumé par date</h2>
<table class="t">
    <thead><tr><th class="l" style="width:20%">Date</th>@foreach ($cols as $lbl)<th>{{ $lbl }}</th>@endforeach</tr></thead>
    <tbody>
        @forelse ($byDate as $r)
        <tr><td class="l">{{ $dayLbl($r['label']) }}</td>@foreach ($cols as $k => $lbl)<td>{!! $z($r[$k]) !!}</td>@endforeach</tr>
        @empty
        <tr><td colspan="{{ count($cols) + 1 }}">Aucune activité sur la période.</td></tr>
        @endforelse
        @if (count($byDate) > 1)
        <tr class="tot"><td class="l">Total</td>@foreach ($cols as $k => $lbl)<td>{{ $total[$k] }}</td>@endforeach</tr>
        @endif
    </tbody>
</table>

{{-- ── Tableau 2 : par tablette ─────────────────────────────────────────── --}}
<h2>2. Détail par tablette</h2>
<table class="t">
    <thead><tr><th class="l" style="width:27%">Tablette / binôme</th>@foreach ($cols as $lbl)<th>{{ $lbl }}</th>@endforeach</tr></thead>
    <tbody>
        @php $prevKobo = false; @endphp
        @forelse ($byTablet as $r)
        @php $isKobo = str_starts_with($r['label'], 'Kobo · '); @endphp
        <tr class="{{ $isKobo && !$prevKobo ? 'sep' : '' }}">
            <td class="l">{{ $r['label'] }}{{ !empty($r['inferred']) ? ' *' : '' }}</td>@foreach ($cols as $k => $lbl)<td>{!! $z($r[$k]) !!}</td>@endforeach
        </tr>
        @php $prevKobo = $isKobo; @endphp
        @empty
        <tr><td colspan="{{ count($cols) + 1 }}">Aucune activité sur la période.</td></tr>
        @endforelse
        @if (count($byTablet) > 1)
        <tr class="tot"><td class="l">Total</td>@foreach ($cols as $k => $lbl)<td>{{ $total[$k] }}</td>@endforeach</tr>
        @endif
    </tbody>
</table>

@if ($koboError)<p class="note bad">{{ $koboError }}</p>@endif
<p class="note">
    <b>Ménages visités</b> : ménages Cohorte A visités + ménages Cohorte B visités.
    <b>Ménages trouvés</b> : ménages Cohorte A présents (Avant suivi, Q2) + ménages Cohorte B où une moustiquaire a été retirée.
    <b>Moustiquaires suivies</b> : formulaires Form 7 (Cohorte A). <b>Moustiquaires retirées</b> : formulaires Form 10 (Cohorte B).
    @if ($withKobo)<b>Ménages enquêtés Accumulation MII</b> : entretiens consentis (Kobo), présentés par binôme car le formulaire Kobo n'enregistre pas le numéro de tablette.@endif
    @if ($hasInferredB)<br>* Tablette de la Cohorte B déduite des initiales de l'agent (tablette utilisée en Cohorte A).@endif
</p>

</div>
</body>
</html>
