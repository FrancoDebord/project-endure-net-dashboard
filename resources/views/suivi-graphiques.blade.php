<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suivi Cohorte {{ $cfg['letter'] }} — Graphiques par question | ENDURE-Net</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        :root { --red:#C41230; --dark:#1A1A1A; }
        body { background:#F1F5F9; font-family: system-ui, sans-serif; }
        .card  { background:#fff; border-radius:1rem; box-shadow:0 2px 12px rgba(0,0,0,.09); }
        .section-title {
            font-size:.78rem; font-weight:800; letter-spacing:.07em; text-transform:uppercase;
            color:var(--dark); border-left:4px solid var(--red); padding-left:.65rem;
        }
        .btn { border-radius:.5rem; padding:.4rem .9rem; font-size:.75rem; font-weight:700;
               display:inline-flex; align-items:center; gap:.35rem; white-space:nowrap; transition:background .15s; }
        .tp-tab { padding:.6rem 1.1rem; font-size:.8rem; font-weight:700; color:#64748B; border-bottom:3px solid transparent; }
        .tp-tab.active { color:var(--red); border-color:var(--red); }
    </style>
    @include('partials.responsive')
</head>
<body>
@php
    $armColor   = ['1' => '#C41230', '2' => '#374151'];
    $suiviLabel = $suivis[$suivi];
@endphp

<header style="background:linear-gradient(135deg,#8B0D21,#C41230)" class="text-white">
    <div class="max-w-screen-2xl mx-auto px-6 py-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-xs text-white/80">ENDURE-Net · Suivi Cohorte {{ $cfg['letter'] }}</p>
            <h1 class="text-lg font-extrabold">Graphiques et tableaux par question</h1>
        </div>
        <div class="flex gap-2">
            <a href="{{ route($cfg['chartsRoute'], ['suivi' => $suivi, 'refresh' => 1]) }}" class="btn bg-white/15 hover:bg-white/25 border border-white/30"
               title="Recharger les données de suivi depuis REDCap">⟳ Actualiser</a>
            <a href="{{ url($cfg['tabUrl']) }}" class="btn bg-white/15 hover:bg-white/25 border border-white/30">← Retour au suivi Cohorte {{ $cfg['letter'] }}</a>
        </div>
    </div>
</header>

<main class="max-w-screen-2xl mx-auto px-6 py-6 space-y-6">
    <nav class="card px-4 flex items-center gap-1 overflow-x-auto">
        @foreach ($suivis as $sk => $sl)
            <a href="{{ route($cfg['chartsRoute'], ['suivi' => $sk]) }}" class="tp-tab {{ $suivi === $sk ? 'active' : '' }}"
               @if ($suivi === $sk) aria-current="page" @endif>Suivi {{ $sl }}</a>
        @endforeach
    </nav>

    @include('partials.question-charts-js')

    @forelse ($sections as $s)
    <section class="card overflow-hidden">
        <div class="px-5 pt-4 pb-3">
            <h2 class="section-title mb-0.5">{{ $s['title'] }}</h2>
            <p class="text-xs text-gray-500">{{ $s['sub'] }} · suivi {{ $suiviLabel }}</p>
        </div>
        @include('partials.question-charts', ['qcId' => $s['id'], 'qcLabel' => $suiviLabel, 'qcSource' => $s['source'], 'qcQuestions' => $s['questions']])
    </section>
    @empty
    <section class="card p-10 text-center text-sm text-gray-500">Aucune fiche saisie au suivi {{ $suiviLabel }} pour le moment.</section>
    @endforelse
</main>
</body>
</html>
