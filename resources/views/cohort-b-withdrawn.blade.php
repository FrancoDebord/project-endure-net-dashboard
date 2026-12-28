<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cohorte B — Moustiquaires retirées | ENDURE-Net</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root { --red:#C41230; --red-dark:#8B0D21; --dark:#1A1A1A; }
        body { background:#F1F5F9; font-family: system-ui, sans-serif; }
        .card  { background:#fff; border-radius:1rem; box-shadow:0 2px 12px rgba(0,0,0,.09); }
        .btn { border-radius:.5rem; padding:.4rem .9rem; font-size:.75rem; font-weight:700;
               display:inline-flex; align-items:center; gap:.35rem; white-space:nowrap; transition:background .15s; }
        .btn-secondary { background:#fff; color:var(--dark); border:1.5px solid #E2E8F0; } .btn-secondary:hover { background:#F8FAFC; }
        .inp { border:1.5px solid #E2E8F0; border-radius:.5rem; padding:.35rem .6rem; font-size:.8rem; }
        .tbl { width:100%; border-collapse:collapse; font-size:.75rem; }
        .tbl thead th { background:#F1F5F9; color:#475569; font-size:.65rem; font-weight:700; letter-spacing:.05em;
                        text-transform:uppercase; padding:.55rem .6rem; border-bottom:2px solid #CBD5E1; white-space:nowrap; text-align:left; }
        .tbl tbody tr { border-bottom:1px solid #E2E8F0; }
        .tbl tbody td { padding:.45rem .6rem; vertical-align:top; }
        .tp-tab { padding:.6rem 1.1rem; font-size:.8rem; font-weight:700; color:#64748B; border-bottom:3px solid transparent; }
        .tp-tab.active { color:var(--red); border-color:var(--red); }
        .tag { border-radius:.35rem; padding:.1rem .45rem; font-size:.65rem; font-weight:700; white-space:nowrap; border:1px solid #E2E8F0; background:#F8FAFC; color:#475569; }
        .tag-off { background:#FFEDD5; color:#C2410C; border-color:#FED7AA; }
        @media print { header, nav, .no-print { display:none !important; } .card { box-shadow:none; } body { background:#fff; } }
    </style>
    @include('partials.responsive')
</head>
<body>
@php
    $suiviLabel = $suivis[$tp];
    $yn = fn($v) => $v === '1' ? '<span class="text-green-700 font-semibold">Oui</span>' : ($v === '0' ? '<span class="text-red-600">Non</span>' : '<span class="text-gray-300">—</span>');
@endphp

<header style="background:linear-gradient(135deg,#8B0D21,#C41230)" class="text-white">
    <div class="max-w-screen-2xl mx-auto px-6 py-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-[11px] uppercase tracking-widest text-white/70">ENDURE-Net · Suivi Cohorte B</p>
            <h1 class="text-lg font-extrabold">Moustiquaires retirées par bras — Suivi {{ $suiviLabel }}</h1>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('cb.selection.withdrawn', ['suivi' => $tp, 'format' => 'csv']) }}" class="btn bg-white/15 hover:bg-white/25 border border-white/30">⬇ CSV (deux bras)</a>
            <button onclick="window.print()" class="btn bg-white/15 hover:bg-white/25 border border-white/30">🖨 Imprimer</button>
            <a href="{{ route('cb.selection.index', ['suivi' => $tp]) }}" class="btn bg-white/15 hover:bg-white/25 border border-white/30">← Sélection</a>
        </div>
    </div>
</header>

<main class="max-w-screen-2xl mx-auto px-6 py-6 space-y-6">
    <nav class="card px-4 flex items-center gap-1 overflow-x-auto">
        @foreach ($suivis as $sk => $sl)
            <a href="{{ route('cb.selection.withdrawn', ['suivi' => $sk]) }}" class="tp-tab {{ $tp === $sk ? 'active' : '' }}">Suivi {{ $sl }}</a>
        @endforeach
    </nav>

    <p class="text-xs text-gray-500 no-print">
        Moustiquaires de l'étude dont le Form 10 « Suivi cohorte B » de ce suivi indique un retrait (moustiquaire vue et retirée).
        Données REDCap mises à jour avec « Actualiser REDCap » sur la page de sélection.
        La colonne <b>Sélection</b> indique comment le ménage est entré dans la sélection ; « Hors sélection » = Form 10 saisi pour un ménage non sélectionné.
    </p>

    @foreach ($arms as $ak => $a)
        @php $hh = collect($a['rows'])->pluck('hh')->unique()->count(); $off = collect($a['rows'])->where('selection', 'Hors sélection')->count(); @endphp
        <section class="card overflow-hidden" style="border-top:5px solid {{ $a['color'] }}">
            <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-3 border-b border-gray-100">
                <div>
                    <p class="text-base font-extrabold" style="color:{{ $a['color'] }}">{{ $a['label'] }} — Suivi {{ $suiviLabel }}</p>
                    <p class="text-[11px] text-gray-500">
                        <b class="text-lg text-gray-900">{{ count($a['rows']) }}</b> moustiquaire(s) retirée(s) dans {{ $hh }} ménage(s)
                        @if ($off) · <span class="text-orange-700">{{ $off }} hors sélection</span>@endif
                    </p>
                </div>
                <div class="flex gap-2 no-print">
                    <input type="text" placeholder="Rechercher (code, ménage, village…)" oninput="filterRows(this, 'tbl-{{ $ak }}')" class="inp w-64">
                    <a href="{{ route('cb.selection.withdrawn', ['suivi' => $tp, 'arm' => $ak, 'format' => 'csv']) }}" class="btn btn-secondary">⬇ CSV</a>
                </div>
            </div>
            @if (!count($a['rows']))
                <p class="px-5 py-6 text-sm text-gray-400">Aucune moustiquaire retirée pour ce bras à ce suivi.</p>
            @else
            <div class="overflow-x-auto">
                <table class="tbl" id="tbl-{{ $ak }}">
                    <thead>
                        <tr>
                            <th>#</th><th>Code moustiquaire</th><th>Ménage</th><th>Village / grappe</th><th>Chef de ménage</th>
                            <th>Date · agent</th><th>Emplacement</th><th>Nuit dern.</th><th>Usage 7 nuits</th><th>Utilisateur principal</th>
                            <th>Lavée (6 mois)</th><th>Code remplacement</th><th>Sélection</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($a['rows'] as $i => $r)
                        <tr>
                            <td class="text-gray-400">{{ $i + 1 }}</td>
                            <td class="font-mono font-semibold whitespace-nowrap {{ $r['known'] ? '' : 'text-red-600' }}"
                                @if (!$r['known']) title="Code absent des moustiquaires distribuées au ménage" @endif>{{ $r['code'] ?: '—' }}</td>
                            <td class="font-mono whitespace-nowrap">{{ $r['hh'] }}</td>
                            <td>{{ $r['village'] ?: '—' }}<br><span class="text-[10px] text-gray-400">{{ $r['cluster'] }}{{ $r['dag'] ? ' · ' . $r['dag'] : '' }}</span></td>
                            <td>{{ $r['chef'] ?: '—' }}</td>
                            <td class="whitespace-nowrap">{{ $r['date'] ?: '—' }}<br><span class="text-[10px] text-gray-400">{{ $r['agent'] }}</span></td>
                            <td>{{ $r['location'] ?: '—' }}</td>
                            <td class="text-center">{!! $yn($r['used']) !!}</td>
                            <td>{{ $r['use7'] ?: '—' }}</td>
                            <td>{{ $r['mainUser'] ?? '' ?: '—' }}</td>
                            <td class="whitespace-nowrap">{!! $yn($r['washed']) !!}@if (($r['washed'] ?? '') === '1' && is_numeric($r['washCount'] ?? '') && (int) $r['washCount'] !== 99) <span class="text-gray-500">({{ (int) $r['washCount'] }} fois)</span>@endif</td>
                            <td class="font-mono whitespace-nowrap">{{ $r['replacement'] ?: '—' }}</td>
                            <td><span class="tag {{ $r['selection'] === 'Hors sélection' ? 'tag-off' : '' }}">{{ $r['selection'] }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </section>
    @endforeach
</main>
<script>
    function filterRows(input, id) {
        const q = input.value.toLowerCase();
        document.querySelectorAll('#' + id + ' tbody tr').forEach(tr => { tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none'; });
    }
</script>
</body>
</html>
