<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Cohorte B — Prélèvement des moustiquaires — Suivi {{ $suiviLabel }}</title>
<style>
* { margin:0; padding:0; box-sizing:border-box; }
@page { margin: 12mm 10mm 14mm 10mm; size: A4 landscape; }
body { font-family: DejaVu Sans, sans-serif; font-size: 7.6px; color:#1E293B; line-height:1.35; }

.page { page-break-after: always; }
.page:last-child { page-break-after: auto; }

.hdr { border-bottom: 3px solid #C41230; padding-bottom: 5px; margin-bottom: 7px; width:100%; border-collapse:collapse; }
.hdr td { vertical-align: bottom; }
.org { font-size:6.5px; font-weight:bold; color:#94A3B8; text-transform:uppercase; letter-spacing:.1em; }
.title { font-size:13px; font-weight:bold; }
.sub { font-size:7.5px; color:#64748B; margin-top:2px; }
.grp { font-size:15px; font-weight:bold; color:#C41230; text-align:right; }
.meta { font-size:7px; color:#64748B; text-align:right; }

table.list { width:100%; border-collapse:collapse; }
table.list th { background:#1E293B; color:#fff; font-size:6.6px; text-transform:uppercase; letter-spacing:.03em;
                padding:4px 3px; border:1px solid #1E293B; text-align:left; }
table.list td { border:1px solid #94A3B8; padding:3px 3px; vertical-align:top; }
table.list tr.alt td { background:#F8FAFC; }
table.list td.blank { background:#fff; }
.mono { font-family: DejaVu Sans Mono, monospace; font-size:7.2px; }
.small { font-size:6.6px; color:#475569; }
.c { text-align:center; }
.st { font-size:6.4px; font-weight:bold; padding:1px 3px; border-radius:2px; }
.st-pending  { background:#FEF3C7; color:#92400E; }
.st-reserve  { background:#E0F2FE; color:#075985; }
.st-visited  { background:#DCFCE7; color:#15803D; }
.st-failed   { background:#FEE2E2; color:#991B1B; }
.st-partial  { background:#FFEDD5; color:#C2410C; }

.sign { margin-top:10px; width:100%; border-collapse:collapse; font-size:7.5px; }
.sign td { padding:4px 6px; }
.line { border-bottom:1px solid #475569; display:inline-block; width:150px; height:10px; }
.empty { padding:20px; text-align:center; color:#94A3B8; font-size:10px; }
@if (!empty($printMode))
@media screen { body { background:#E2E8F0; } .page { background:#fff; width:277mm; margin:10px auto; padding:8mm; box-shadow:0 2px 8px rgba(0,0,0,.15); } }
@media print { * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } .noprint { display:none; } }
.noprint { position:sticky; top:0; background:#1E293B; color:#fff; padding:8px 14px; font-size:12px; z-index:5; }
.noprint button { background:#C41230; color:#fff; border:0; padding:5px 14px; border-radius:4px; font-weight:bold; cursor:pointer; margin-left:10px; }
@endif
</style>
</head>
<body>
@php
    $stLabels = ['pending' => 'À visiter', 'reserve' => 'Réserve', 'visited' => 'Visité', 'failed' => 'Aucun retrait', 'partial' => 'Retrait partiel'];
@endphp
@if (!empty($printMode))
<div class="noprint">
    {{ $sections->count() }} village(s) / grappe(s) · {{ $sections->sum(fn($s) => $s['rows']->count()) }} ménage(s) — « Imprimer » puis « Enregistrer au format PDF » (paysage).
    <button onclick="window.print()">Imprimer / PDF</button>
</div>
@endif

@forelse ($sections as $sec)
<div class="page">
    <table class="hdr">
        <tr>
            <td>
                <div class="org">AIRID-Africa · CREC · ENDURE-Net (REDCap #46)</div>
                <div class="title">Suivi Cohorte B — {{ $suiviLabel }} · Prélèvement des moustiquaires · {{ $onlyPending ? 'ménages restant à visiter' : 'ménages sélectionnés' }}</div>
                <div class="sub">Form 10a puis un Form 10 par moustiquaire. Visiter dans l'ordre indiqué et retirer toutes les moustiquaires de l'étude du ménage
                    (« Réserve » : seulement si un ménage précédent n'a pas pu fournir sa part).</div>
            </td>
            <td style="width:260px">
                <div class="grp">{{ $sec['cluster'] }}</div>
                <div class="meta"><b style="color:{{ $sec['armColor'] }}">{{ $sec['arm'] }}</b> · {{ $sec['rows']->count() }} ménage(s)
                    · {{ $sec['toTake'] }} moustiquaire(s) à retirer @if ($sec['withdrawn']) · {{ $sec['withdrawn'] }} déjà retirée(s) @endif</div>
            </td>
        </tr>
    </table>

    @foreach ($sec['rows']->chunk(14) as $ci => $chunk)
    @if ($ci > 0)<div style="page-break-before: always;"></div>
    <div class="meta" style="text-align:left;margin-bottom:4px"><b style="color:#C41230">{{ $sec['cluster'] }}</b> · Suivi Cohorte B — {{ $suiviLabel }} (suite)</div>@endif
    <table class="list">
        <thead>
            <tr>
                <th class="c" style="width:28px">Ordre</th>
                <th style="width:92px">Ménage</th>
                <th style="width:54px">Statut</th>
                <th style="width:100px">Chef de ménage</th>
                <th>Membres du ménage (baseline)</th>
                <th style="width:90px">Contact</th>
                <th style="width:90px">Adresse</th>
                <th class="c" style="width:34px">À retirer</th>
                <th style="width:112px">Moustiquaires (n° : code)</th>
                <th style="width:44px">Retirées</th>
                <th style="width:80px">Codes remplacement</th>
                <th style="width:80px">Observations</th>
            </tr>
        </thead>
        <tbody>
        @foreach ($chunk as $i => $r)
            <tr class="{{ $loop->even ? 'alt' : '' }}">
                <td class="c"><b>{{ $r['rank'] }}</b></td>
                <td><span class="mono"><b>{{ $r['id'] }}</b></span>
                    @if ($r['replaces'])<br><span class="small">remplace {{ $r['replaces'] }}</span>@endif
                    @if ($r['replacedBy'])<br><span class="small">remplacé par {{ $r['replacedBy'] }}</span>@endif</td>
                <td><span class="st st-{{ $r['stKey'] }}">{{ $stLabels[$r['stKey']] }}</span>
                    @if ($r['state'] === 'visited')<br><span class="small">{{ $r['tp']['withdrawn'] }} retirée(s) · {{ $r['tp']['date'] }}</span>@endif</td>
                <td>{{ $r['chef'] ?? '' }}<br><span class="small">{{ $r['chefPhone'] ?? '' }}</span></td>
                <td class="small">@include('partials.hh-members', ['list' => $members[$r['id']] ?? []])</td>
                <td>{{ $r['contact'] ?? '' }}<br><span class="small">{{ $r['contactPhone'] ?? '' }}</span></td>
                <td class="small">{{ $r['address'] ?? '' }}</td>
                <td class="c">@if ($r['state'] === 'pending')<b style="font-size:9px">{{ $r['reserve'] ? '(' . $r['netsAvailable'] . ')' : $r['toTake'] }}</b>@else — @endif</td>
                <td class="mono">@foreach ($r['availableCodes'] ?? [] as $n => $c){{ $n }} : {{ $c ?: '—' }}@if (!$loop->last)<br>@endif @endforeach</td>
                <td class="blank"></td>
                <td class="blank"></td>
                <td class="blank"></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endforeach

    <table class="sign">
        <tr>
            <td>Enquêteur(s) : <span class="line"></span></td>
            <td>Superviseur : <span class="line"></span></td>
            <td>Date : <span class="line" style="width:90px"></span></td>
            <td>Signature : <span class="line" style="width:110px"></span></td>
        </tr>
    </table>
</div>
@empty
<div class="empty">Aucun ménage sélectionné pour ce suivi{{ $cluster !== '' ? ' dans ' . $cluster : '' }}.</div>
@endforelse
</body>
</html>
