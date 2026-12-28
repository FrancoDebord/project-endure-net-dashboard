<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapport d'activité par tablette | ENDURE-Net</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root { --red:#C41230; --red-dark:#8B0D21; --dark:#1A1A1A; }
        body { background:#F1F5F9; font-family: system-ui, sans-serif; }
        .card  { background:#fff; border-radius:1rem; box-shadow:0 2px 12px rgba(0,0,0,.09); }
        .btn { border-radius:.5rem; padding:.4rem .9rem; font-size:.75rem; font-weight:700; display:inline-flex; align-items:center; gap:.35rem; white-space:nowrap; }
        .btn-primary { background:var(--red); color:#fff; } .btn-primary:hover { background:var(--red-dark); }
        .btn-secondary { background:#fff; color:var(--dark); border:1.5px solid #E2E8F0; } .btn-secondary:hover { background:#F8FAFC; }
        .btn-sm { padding:.25rem .55rem; font-size:.68rem; }
        .inp { border:1.5px solid #E2E8F0; border-radius:.5rem; padding:.35rem .6rem; font-size:.8rem; }
        .tbl { width:100%; border-collapse:collapse; font-size:.75rem; }
        .tbl th { background:#F1F5F9; color:#475569; font-size:.62rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; padding:.45rem .5rem; border:1px solid #E2E8F0; }
        .tbl th.ga { background:#FEF3C7; color:#92400E; } .tbl th.gb { background:#DBEAFE; color:#1E3A5F; } .tbl th.gk { background:#EDE9FE; color:#5B21B6; }
        .tbl td { padding:.35rem .5rem; border:1px solid #E2E8F0; text-align:center; }
        .tbl tr.tot td { background:#F1F5F9; font-weight:800; }
        .tbl tr.idle td { color:#94A3B8; background:#FAFAFA; }
        .zero { color:#CBD5E1; }
        .pill { border-radius:.4rem; padding:.15rem .5rem; font-size:.68rem; font-weight:700; white-space:nowrap; }
        .pa { background:#FEF3C7; color:#92400E; } .pb { background:#DBEAFE; color:#1E3A5F; } .pk { background:#EDE9FE; color:#5B21B6; }
    </style>
    @include('partials.responsive')
</head>
<body>
@php
    $z = fn($v) => $v ? $v : '<span class="zero">0</span>';
    $base = array_filter(['suivi' => $tp, 'date_debut' => $debut, 'date_fin' => $fin], fn($v) => $v !== null);
    $q = $base + array_filter(['tablet' => $tablet]);
    $dayShort = fn($d) => \Carbon\Carbon::parse($d)->locale('fr')->isoFormat('ddd D MMM');
    $range = $calendar ? \Carbon\Carbon::parse($calendar[0])->format('d/m/Y') . ' → ' . \Carbon\Carbon::parse(end($calendar))->format('d/m/Y') : '—';
@endphp
<header style="background:linear-gradient(135deg,#8B0D21,#C41230)" class="text-white">
    <div class="max-w-screen-2xl mx-auto px-6 py-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-[11px] uppercase tracking-widest text-white/70">ENDURE-Net · Suivis Cohortes A et B</p>
            <h1 class="text-lg font-extrabold">Rapport d'activité par binôme (tablette)</h1>
        </div>
        <a href="{{ route('dashboard') }}" class="btn bg-white/15 hover:bg-white/25 border border-white/30">← Dashboard</a>
    </div>
</header>

<main class="max-w-screen-2xl mx-auto px-6 py-6 space-y-6">
    @foreach (['success' => 'bg-green-50 border-green-200 text-green-800', 'error' => 'bg-red-50 border-red-200 text-red-800'] as $k => $cls)
        @if (session($k))<div class="border rounded-xl px-4 py-3 text-sm {{ $cls }}">{{ session($k) }}</div>@endif
    @endforeach

    @if ($koboError)<div class="border rounded-xl px-4 py-3 text-sm bg-amber-50 border-amber-200 text-amber-800">{{ $koboError }}</div>@endif

    {{-- Filtres --}}
    <section class="card p-5 space-y-3">
        <form method="GET" action="{{ route('suivis.rapport-tablettes') }}" id="rt-form" class="flex flex-wrap items-end gap-3">
            <label class="text-xs font-semibold text-gray-600">Suivi<br>
                <select name="suivi" class="inp mt-1" onchange="this.form.tablet.value='';this.form.submit()">
                    @foreach ($suivis as $k => $l)<option value="{{ $k }}" @selected($k === $tp)>{{ $l }}</option>@endforeach
                </select>
            </label>
            <label class="text-xs font-semibold text-gray-600">Tablette (binôme)<br>
                <select name="tablet" class="inp mt-1 font-mono" onchange="this.form.submit()">
                    <option value="">Toutes les tablettes</option>
                    @foreach ($tabletOptions as $t)<option value="{{ $t }}" @selected($t === $tablet)>{{ $t }}</option>@endforeach
                </select>
            </label>
            <label class="text-xs font-semibold text-gray-600" title="Laisser vide : depuis le début du suivi">Du<br><input type="date" name="date_debut" value="{{ $debut }}" class="inp mt-1"></label>
            <label class="text-xs font-semibold text-gray-600" title="Laisser vide : jusqu'à la dernière donnée du suivi">Au<br><input type="date" name="date_fin" value="{{ $fin }}" class="inp mt-1"></label>
            <div class="flex flex-wrap gap-1.5 pb-1">
                <button type="button" class="text-xs px-2.5 py-1 rounded-full border border-gray-300 hover:bg-gray-100"
                        onclick="var f=document.getElementById('rt-form');f.date_debut.value='';f.date_fin.value='';f.submit()">Toutes les dates</button>
                @foreach (['Aujourd\'hui' => [now(), now()], 'Hier' => [now()->subDay(), now()->subDay()],
                           'Cette semaine' => [now()->startOfWeek(), now()], 'Ce mois' => [now()->startOfMonth(), now()]] as $lbl => [$a, $b])
                    <button type="button" class="text-xs px-2.5 py-1 rounded-full border border-gray-300 hover:bg-gray-100"
                            onclick="var f=document.getElementById('rt-form');f.date_debut.value='{{ $a->format('Y-m-d') }}';f.date_fin.value='{{ $b->format('Y-m-d') }}';f.submit()">{{ $lbl }}</button>
                @endforeach
            </div>
            <button class="btn btn-primary">Afficher</button>
            <a href="{{ route('suivis.rapport-tablettes.pdf', $q) }}" class="btn btn-secondary">⬇ PDF {{ $tablet ? 'de la tablette ' . $tablet : 'toutes les tablettes' }}</a>
            <a href="{{ route('suivis.rapport-tablettes.pdf', $q + ['format' => 'html']) }}" target="_blank" class="btn btn-secondary">Aperçu</a>
        </form>
        <p class="text-[11px] text-gray-500 border-t border-gray-100 pt-3">
            <b>{{ $periodLabel }}</b> · Suivi {{ $suivis[$tp] }} · période couverte : <b>{{ $range }}</b> ({{ count($calendar) }} jour(s)).
        </p>
    </section>

@if (!$tablet)
    {{-- Toutes les tablettes : une ligne par tablette --}}
    <section class="card overflow-hidden">
        <p class="px-5 pt-4 pb-2 text-sm font-extrabold">Vue d'ensemble — {{ count($tablets) }} tablette(s) · choisir une tablette pour le détail jour par jour</p>
        <div class="overflow-x-auto">
        <table class="tbl">
            <thead>
                <tr><th rowspan="2" class="text-left">Tablette</th><th rowspan="2" class="text-left">Agents</th><th rowspan="2">Jours actifs</th>
                    <th class="ga" colspan="3">Cohorte A</th><th class="gb" colspan="3">Cohorte B</th>@if ($hasKobo)<th class="gk" colspan="2">Accumulation MII</th>@endif<th rowspan="2"></th></tr>
                <tr><th class="ga">Mén. visités</th><th class="ga">Mén. suivis</th><th class="ga">Moustiq. suivies</th>
                    <th class="gb">Mén. visités</th><th class="gb">Mén. suivis</th><th class="gb">Moustiq. retirées</th>
                    @if ($hasKobo)<th class="gk">Mén. visités</th><th class="gk">Entretiens réalisés</th>@endif</tr>
            </thead>
            <tbody>
            @forelse ($tablets as $t)
                @php $m = $t['total']; @endphp
                <tr>
                    <td class="text-left font-mono font-semibold" style="min-width:11rem"><a href="{{ route('suivis.rapport-tablettes', $base + ['tablet' => $t['tablet']]) }}" class="hover:underline" style="color:var(--red)">{{ $t['tablet'] }}</a></td>
                    <td class="text-left text-[11px]">{{ $t['agents'] ?: '—' }}</td>
                    <td>{{ $t['activeDays'] }}</td>
                    <td>{!! $z($m['aVisited']) !!}</td><td>{!! $z($m['aFollowed']) !!}</td><td>{!! $z($m['aNets']) !!}</td>
                    <td>{!! $z($m['bVisited']) !!}</td><td>{!! $z($m['bFollowed']) !!}</td><td>{!! $z($m['bWithdrawn']) !!}</td>
                    @if ($hasKobo)<td>{!! $z($m['kVisited']) !!}</td><td>{!! $z($m['kDone']) !!}</td>@endif
                    <td class="whitespace-nowrap">
                        <a href="{{ route('suivis.rapport-tablettes', $base + ['tablet' => $t['tablet']]) }}" class="btn btn-secondary btn-sm">Par jour</a>
                        <a href="{{ route('suivis.rapport-tablettes.pdf', $base + ['tablet' => $t['tablet']]) }}" class="btn btn-primary btn-sm">⬇ PDF</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="12" class="text-gray-400 py-6">Aucune activité pour cette période.</td></tr>
            @endforelse
            @if (count($tablets))
                <tr class="tot"><td class="text-left" colspan="3">Total</td>
                    <td>{{ $totals['aVisited'] }}</td><td>{{ $totals['aFollowed'] }}</td><td>{{ $totals['aNets'] }}</td>
                    <td>{{ $totals['bVisited'] }}</td><td>{{ $totals['bFollowed'] }}</td><td>{{ $totals['bWithdrawn'] }}</td>
                    @if ($hasKobo)<td>{{ $totals['kVisited'] }}</td><td>{{ $totals['kDone'] }}</td>@endif
                    <td></td></tr>
            @endif
            </tbody>
        </table>
        </div>
    </section>
@else
    {{-- Une tablette : rapport éclaté jour par jour --}}
    @php $t = $tablets[$tablet]; $m = $t['total']; @endphp
    <section class="card overflow-hidden">
        <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-3 border-b border-gray-100">
            <div>
                <p class="text-base font-extrabold">Tablette <span class="font-mono">{{ $tablet }}</span> — Suivi {{ $suivis[$tp] }}</p>
                @if ($t['binomes'])<p class="text-xs text-violet-700">Binôme Accumulation MII : {{ $t['binomes'] }}</p>@endif
                <p class="text-xs text-gray-500">Agents : {{ $t['agents'] ?: '—' }} · Villages : {{ $t['villages'] ?: '—' }} · {{ $t['activeDays'] }} jour(s) actif(s) sur {{ count($calendar) }}</p>
            </div>
            <a href="{{ route('suivis.rapport-tablettes', $base) }}" class="btn btn-secondary">← Toutes les tablettes</a>
        </div>
        <div class="overflow-x-auto">
        <table class="tbl">
            <thead>
                <tr><th rowspan="2" class="text-left">Date</th><th class="ga" colspan="3">Cohorte A</th><th class="gb" colspan="3">Cohorte B</th>@if ($hasKobo)<th class="gk" colspan="2">Accumulation MII</th>@endif</tr>
                <tr><th class="ga">Mén. visités</th><th class="ga">Mén. suivis</th><th class="ga">Moustiq. suivies</th>
                    <th class="gb">Mén. visités</th><th class="gb">Mén. suivis</th><th class="gb">Moustiq. retirées</th>@if ($hasKobo)<th class="gk">Mén. visités</th><th class="gk">Entretiens réalisés</th>@endif</tr>
            </thead>
            <tbody>
            @foreach ($t['calendar'] as $d => $c)
                @php $dm = $c; $idle = !array_sum($dm); @endphp
                <tr class="{{ $idle ? 'idle' : '' }}">
                    <td class="text-left {{ $idle ? '' : 'font-semibold' }}">{{ $dayShort($d) }}</td>
                    <td>{!! $z($dm['aVisited']) !!}</td><td>{!! $z($dm['aFollowed']) !!}</td><td>{!! $z($dm['aNets']) !!}</td>
                    <td>{!! $z($dm['bVisited']) !!}</td><td>{!! $z($dm['bFollowed']) !!}</td><td>{!! $z($dm['bWithdrawn']) !!}</td>
                    @if ($hasKobo)<td>{!! $z($dm['kVisited']) !!}</td><td>{!! $z($dm['kDone']) !!}</td>@endif
                </tr>
            @endforeach
                <tr class="tot"><td class="text-left">Total</td>
                    <td>{{ $m['aVisited'] }}</td><td>{{ $m['aFollowed'] }}</td><td>{{ $m['aNets'] }}</td>
                    <td>{{ $m['bVisited'] }}</td><td>{{ $m['bFollowed'] }}</td><td>{{ $m['bWithdrawn'] }}</td>
                    @if ($hasKobo)<td>{{ $m['kVisited'] }}</td><td>{{ $m['kDone'] }}</td>@endif</tr>
            </tbody>
        </table>
        </div>
    </section>

@endif

    <p class="text-[11px] text-gray-500">
        Cohorte A — visité : au moins un formulaire du suivi ; suivi : suivi réalisé (Avant suivi) ; moustiquaires suivies : Form 7 saisis. Tablette : formulaire Visite du suivi.
        Cohorte B — visité : Form 10a ou Form 10 ; suivi : au moins un Form 10 ; moustiquaires retirées : Form 10 avec retrait. Tablette : Form 10a (Q02 Utilisateur).
        @if ($hasKobo)Accumulation MII (Kobo) — visité : formulaire soumis ; entretien réalisé : statut « réalisé ». Le formulaire n'a pas de tablette : elle est déduite des initiales des agents du binôme, d'après la tablette qu'ils ont utilisée dans REDCap le même jour.@endif
        Période couverte : du premier au dernier jour de données du suivi (toutes tablettes), limitée aux dates choisies.
    </p>
</main>
</body>
</html>
