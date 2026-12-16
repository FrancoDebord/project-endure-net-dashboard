{{-- Encart « Rapport d'activité des agents — Suivi 6 mois » (journalier ou par période) --}}
@php
    $rid   = 'ra-' . ($uid ?? 'x');
    $today = now()->format('Y-m-d');
@endphp
<section class="card p-5 mb-6 border-l-4" style="border-color:var(--red)">
    <form id="{{ $rid }}" action="{{ route('suivi6.rapport-agents') }}" method="GET" target="_blank"
          class="flex flex-col xl:flex-row xl:items-end gap-4">
        <div class="xl:w-72 shrink-0">
            <p class="section-title mb-1">📄 Rapport d'activité des agents — Suivi 6 mois</p>
            <p class="text-xs text-gray-500">Journalier ou par période · par agent, par jour et par village · Cohortes A, B et Accumulation MII. À imprimer ou partager en PDF.</p>
            <a href="{{ route('suivis.rapport-tablettes') }}" class="inline-block mt-1 text-xs font-semibold hover:underline" style="color:var(--red)">→ Rapport par tablette (binôme), tous les suivis</a>
        </div>
        <div class="flex flex-wrap items-end gap-3 flex-1">
            <label class="text-xs text-gray-600">Du
                <input type="date" name="date_debut" value="{{ $today }}" max="{{ $today }}" required
                       class="block mt-1 border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
            </label>
            <label class="text-xs text-gray-600">Au
                <input type="date" name="date_fin" value="{{ $today }}" max="{{ $today }}" required
                       class="block mt-1 border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
            </label>
            <div class="flex flex-wrap gap-1.5 pb-0.5">
                @foreach ([
                    'Aujourd\'hui'    => [now(), now()],
                    'Hier'            => [now()->subDay(), now()->subDay()],
                    'Cette semaine'   => [now()->startOfWeek(), now()],
                    'Semaine passée'  => [now()->subWeek()->startOfWeek(), now()->subWeek()->endOfWeek()],
                    'Ce mois'         => [now()->startOfMonth(), now()],
                ] as $lbl => [$a, $b])
                <button type="button"
                        class="text-xs px-2.5 py-1 rounded-full border border-gray-300 hover:bg-gray-100"
                        onclick="var f=document.getElementById('{{ $rid }}');f.date_debut.value='{{ $a->format('Y-m-d') }}';f.date_fin.value='{{ $b->format('Y-m-d') }}';">
                    {{ $lbl }}
                </button>
                @endforeach
            </div>
            <label class="text-xs text-gray-600 flex items-center gap-1.5 pb-1.5">
                <input type="hidden" name="kobo" value="0">
                <input type="checkbox" name="kobo" value="1" checked> Inclure Accumulation MII (Kobo)
            </label>
        </div>
        <div class="flex flex-col gap-2 shrink-0">
            <div class="flex items-center gap-2">
                <span class="text-[11px] font-semibold text-gray-500 w-16">Synthèse</span>
                <button type="submit" name="format" value="html" formaction="{{ route('suivi6.rapport-synthese') }}"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold border-2 whitespace-nowrap"
                        style="border-color:var(--red);color:var(--red)">Aperçu</button>
                <button type="submit" name="format" value="pdf" formaction="{{ route('suivi6.rapport-synthese') }}"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold text-white whitespace-nowrap"
                        style="background:var(--red)" title="Résumé par date et par tablette (1 page)">⬇ PDF synthèse</button>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-[11px] font-semibold text-gray-500 w-16">Détaillé</span>
                <button type="submit" name="format" value="html" formaction="{{ route('suivi6.rapport-agents') }}"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold border-2 whitespace-nowrap border-gray-300 text-gray-600">Aperçu</button>
                <button type="submit" name="format" value="pdf" formaction="{{ route('suivi6.rapport-agents') }}"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap bg-gray-700 text-white">⬇ PDF détaillé</button>
            </div>
        </div>
    </form>
</section>
