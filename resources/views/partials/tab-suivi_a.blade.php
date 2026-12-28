    <div id="tab-suivi_a" class="tab-panel">
@php
    $fuA = $followUpA ?? [];
    $pctA = fn($n, $d) => $d > 0 ? round($n / $d * 100, 1) : 0;
@endphp

        {{-- ── En-tête : formulaires de la Cohorte A ─────────────────────────── --}}
        <section class="card p-5 mb-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div>
                    <p class="section-title mb-1">Suivi Cohorte A — Attrition et intégrité des moustiquaires</p>
                    <p class="text-xs text-gray-500">Suivis à 6, 12, 24 et 36 mois. Formulaires remplis dans chaque ménage de la Cohorte A :</p>
                </div>
                <div class="flex flex-wrap gap-2 sm:shrink-0">
                    <a href="{{ route('suivi-a.graphiques') }}"
                       class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold sm:whitespace-nowrap border-2"
                       style="border-color:var(--red);color:var(--red)">
                        📊 Graphiques par question
                    </a>
                    <a href="{{ route('suivi-a.menages') }}"
                       class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold text-white sm:whitespace-nowrap sm:shrink-0"
                       style="background:var(--red)">
                        Suivi des ménages &amp; listes PDF par DAG →
                    </a>
                </div>
            </div>
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 mt-3">
                <div class="flex flex-wrap gap-1.5">
                    @foreach (['Visite Ménage', 'Questionnaire Base', 'Membres du ménage', 'Avant Suivi', 'Form 7 · Attrition & intégrité', 'Form 9 · Moustiquaires (Q29/Q30)'] as $f)
                        <span class="text-[11px] font-medium px-2 py-1 rounded-md bg-amber-50 text-amber-800 border border-amber-200">{{ $f }}</span>
                    @endforeach
                </div>
            </div>
        </section>

        @include('partials.rapport-agents-form', ['uid' => 'suivi-a'])

        {{-- ── Vue d'ensemble longitudinale ─────────────────────────────────── --}}
        <section class="card overflow-hidden mb-6">
            <div class="px-5 pt-4 pb-2">
                <p class="section-title">Vue d'ensemble par suivi</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-xs text-gray-400 uppercase border-b bg-gray-50">
                            <th class="py-2.5 px-4 text-left">Suivi</th>
                            <th class="py-2.5 px-3 text-center">Ménages attendus</th>
                            <th class="py-2.5 px-3 text-center">Visités</th>
                            <th class="py-2.5 px-3 text-center">Suivi réalisé</th>
                            <th class="py-2.5 px-3 text-center">Moustiq. évaluées</th>
                            <th class="py-2.5 px-3 text-center">Présentes</th>
                            <th class="py-2.5 px-3 text-center">Suspendues</th>
                            <th class="py-2.5 px-3 text-center">Utilisées nuit dern.</th>
                            <th class="py-2.5 px-3 text-center">pHI bon / accept. / déchiré</th>
                            <th class="py-2.5 px-3 text-center">Alertes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @foreach ($fuA as $tp)
                        @php $s = $tp['summary']; $n = $s['nets']; @endphp
                        <tr class="hov-row">
                            <td class="py-2.5 px-4 font-semibold text-gray-700">{{ $tp['label'] }}</td>
                            <td class="py-2.5 px-3 text-center">{{ $s['hhExpected'] }}</td>
                            <td class="py-2.5 px-3 text-center">{{ $s['hhVisited'] }} <span class="text-xs text-gray-400">({{ $pctA($s['hhVisited'], $s['hhExpected']) }}%)</span></td>
                            <td class="py-2.5 px-3 text-center font-semibold text-green-700">{{ $s['hhDone'] }} <span class="text-xs text-gray-400 font-normal">({{ $pctA($s['hhDone'], $s['hhExpected']) }}%)</span></td>
                            <td class="py-2.5 px-3 text-center">{{ $n['assessed'] }} <span class="text-xs text-gray-400">/ {{ $s['netsExpectedDone'] }}</span></td>
                            <td class="py-2.5 px-3 text-center">{{ $n['present'] }} <span class="text-xs text-gray-400">({{ $pctA($n['present'], $n['assessed']) }}%)</span></td>
                            <td class="py-2.5 px-3 text-center">{{ $n['hanging'] }} <span class="text-xs text-gray-400">({{ $pctA($n['hanging'], $n['present']) }}%)</span></td>
                            <td class="py-2.5 px-3 text-center">{{ $n['usedLastNight'] }} <span class="text-xs text-gray-400">({{ $pctA($n['usedLastNight'], $n['present']) }}%)</span></td>
                            <td class="py-2.5 px-3 text-center text-xs">
                                <span class="text-green-700 font-semibold">{{ $n['phiGood'] }}</span> /
                                <span class="text-amber-600 font-semibold">{{ $n['phiAcceptable'] }}</span> /
                                <span class="text-red-700 font-semibold">{{ $n['phiTorn'] }}</span>
                            </td>
                            <td class="py-2.5 px-3 text-center">
                                @if (count($tp['alerts']))
                                    <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-red-50 text-red-700">{{ count($tp['alerts']) }}</span>
                                @else
                                    <span class="text-xs text-gray-300">0</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="px-5 py-2 text-[11px] text-gray-400 italic border-t border-gray-50">
                « Moustiq. évaluées » = moustiquaires de l'étude ayant une fiche Form 7 / moustiquaires distribuées (baseline), dans les ménages dont le suivi est réalisé. Une moustiquaire est comptée une seule fois ; le détail est dans chaque suivi.
                pHI calculé sur les moustiquaires présentes et disponibles : bon ≤ 64, acceptable 65–642, déchiré ≥ 643.
            </p>
        </section>

        {{-- ── Attrition par bras au fil des suivis ─────────────────────────── --}}
@php
    $armColorA = ['1' => '#C41230', '2' => '#374151'];
    // Seuls les suivis ayant au moins un ménage clôturé (réalisé ou non réalisé)
    $attrTps = collect($fuA)->filter(fn($tp) => $tp['summary']['hhDone'] + $tp['summary']['hhNotDone'] > 0);
    $attrChart = [
        'labels' => $attrTps->pluck('label')->values(),
        'arms'   => collect($attrTps->first()['byArm'] ?? [])->map(fn($a, $bk) => [
            'label' => $a['label'],
            'color' => $armColorA[$bk] ?? '#374151',
            'nets'  => $attrTps->map(fn($tp) => $pctA($tp['byArm'][$bk]['nets']['absent'], $tp['byArm'][$bk]['nets']['assessed']))->values(),
            'hh'    => $attrTps->map(fn($tp) => $pctA($tp['byArm'][$bk]['hhNotDone'], $tp['byArm'][$bk]['hhDone'] + $tp['byArm'][$bk]['hhNotDone']))->values(),
        ])->values(),
    ];
@endphp
        <section class="card overflow-hidden mb-6">
            <div class="px-5 pt-4 pb-2">
                <p class="section-title mb-0.5">Attrition par bras au fil des suivis</p>
                <p class="text-xs text-gray-400">PermaNet Dual vs Interceptor G2 — moustiquaires de l'étude perdues (Form 7) et ménages perdus de vue, à chaque suivi.</p>
            </div>
            @if ($attrTps->isEmpty())
                <p class="px-5 pb-5 text-sm text-gray-400 italic">Aucun suivi clôturé pour le moment.</p>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-[11px] text-gray-400 uppercase border-b bg-gray-50">
                            <th rowspan="2" class="py-2 px-4 text-left">Suivi</th>
                            <th rowspan="2" class="py-2 px-3 text-left">Bras</th>
                            <th colspan="3" class="py-1.5 px-3 text-center border-l border-gray-200">Ménages</th>
                            <th colspan="6" class="py-1.5 px-3 text-center border-l border-gray-200">Moustiquaires de l'étude</th>
                        </tr>
                        <tr class="text-[11px] text-gray-400 uppercase border-b bg-gray-50">
                            <th class="py-2 px-3 text-center border-l border-gray-200">Suivi réalisé</th>
                            <th class="py-2 px-3 text-center">Perdus de vue</th>
                            <th class="py-2 px-3 text-center">Attrition ménages</th>
                            <th class="py-2 px-3 text-center border-l border-gray-200">Évaluées</th>
                            <th class="py-2 px-3 text-center">Perdues</th>
                            <th class="py-2 px-3 text-center">Attrition</th>
                            <th class="py-2 px-3 text-center">dont usure</th>
                            <th class="py-2 px-3 text-center">dont autres causes</th>
                            <th class="py-2 px-3 text-center">non précisée</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($attrTps as $tp)
                            @foreach ($tp['byArm'] as $bk => $a)
                            @php
                                $an = $a['nets'];
                                $closed = $a['hhDone'] + $a['hhNotDone'];
                                $netRate = $pctA($an['absent'], $an['assessed']);
                            @endphp
                            <tr class="hov-row {{ $loop->first ? 'border-t-2 border-gray-200' : '' }}">
                                @if ($loop->first)
                                <td rowspan="{{ count($tp['byArm']) }}" class="py-2.5 px-4 font-semibold text-gray-700 align-middle">{{ $tp['label'] }}</td>
                                @endif
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <span class="inline-block w-2.5 h-2.5 rounded-sm mr-1.5" style="background:{{ $armColorA[$bk] ?? '#374151' }}"></span><span class="text-xs font-bold uppercase text-gray-700">{{ $a['label'] }}</span>
                                </td>
                                <td class="py-2.5 px-3 text-center border-l border-gray-100">{{ $a['hhDone'] }}</td>
                                <td class="py-2.5 px-3 text-center" title="{{ $a['hhAbsent'] }} absent(s) · {{ $a['hhMoved'] }} déménagé(s)">
                                    {{ $a['hhNotDone'] }}
                                    @if ($a['notDoneReasons'])
                                        <div class="text-[10px] text-gray-400 leading-tight">{{ collect($a['notDoneReasons'])->map(fn($v, $k) => "$k : $v")->implode(' · ') }}</div>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-center font-semibold">{{ $pctA($a['hhNotDone'], $closed) }}%</td>
                                <td class="py-2.5 px-3 text-center border-l border-gray-100">{{ $an['assessed'] }}</td>
                                <td class="py-2.5 px-3 text-center">{{ $an['absent'] }}</td>
                                <td class="py-2.5 px-3 text-center">
                                    <span class="font-extrabold text-base" style="color:{{ $armColorA[$bk] ?? '#374151' }}">{{ $netRate }}%</span>
                                </td>
                                <td class="py-2.5 px-3 text-center">{{ $an['attrWear'] }} <span class="text-xs text-gray-400">({{ $pctA($an['attrWear'], $an['assessed']) }}%)</span></td>
                                <td class="py-2.5 px-3 text-center">{{ $an['attrOther'] }} <span class="text-xs text-gray-400">({{ $pctA($an['attrOther'], $an['assessed']) }}%)</span></td>
                                <td class="py-2.5 px-3 text-center text-gray-500">{{ $an['attrUnknown'] }}</td>
                            </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($attrTps->count() > 1)
            <div class="px-5 py-4 border-t border-gray-50">
                <div style="height:240px"><canvas id="attrArmChart"></canvas></div>
            </div>
            @endif
            <p class="px-5 py-2 text-[11px] text-gray-400 italic border-t border-gray-50">
                <b>Attrition moustiquaires</b> = moustiquaires de l'étude absentes / moustiquaires évaluées (Form 7), dans les ménages dont le suivi est réalisé. Les moustiquaires des ménages perdus de vue ne sont pas comptées comme perdues : leur sort est inconnu.
                <b>Usure</b> : détruite, jetée, utilisée à d'autres usages. <b>Autres causes</b> : volée, vendue, donnée, utilisée par la famille ailleurs.
                <b>Non précisée</b> : « autre » ou « ne sait pas ».
                <b>Attrition ménages</b> = suivis non réalisés / ménages clôturés (réalisés + non réalisés) ; les ménages en cours de saisie ne sont pas comptés.
            </p>
            @endif
        </section>
        @if ($attrTps->count() > 1)
        <script>
        (function () {
            const d = @json($attrChart);
            const el = document.getElementById('attrArmChart');
            if (!el || typeof Chart === 'undefined') return;
            const ds = [];
            d.arms.forEach(a => {
                ds.push({ label: a.label + ' — moustiquaires', data: a.nets, borderColor: a.color, backgroundColor: a.color, tension: .25 });
                ds.push({ label: a.label + ' — ménages', data: a.hh, borderColor: a.color, backgroundColor: a.color, borderDash: [5, 4], tension: .25 });
            });
            new Chart(el, {
                type: 'line',
                data: { labels: d.labels, datasets: ds },
                options: {
                    maintainAspectRatio: false,
                    scales: { y: { beginAtZero: true, ticks: { callback: v => v + '%' }, title: { display: true, text: 'Attrition (%)' } } },
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
                               tooltip: { callbacks: { label: c => c.dataset.label + ' : ' + c.parsed.y + '%' } } }
                }
            });
        })();
        </script>
        @endif

        {{-- ── Détail par suivi ─────────────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden suivi-bloc">
            <div class="flex items-center overflow-x-auto border-b border-gray-100 px-4 gap-0">
                @foreach ($fuA as $k => $tp)
                    <button class="suivi-tp-btn {{ $loop->first ? 'active' : '' }}"
                            onclick="showSuiviTab('a-{{ $k }}', this)">
                        {{ $tp['label'] }}
                        @if ($tp['summary']['hhVisited'] > 0)
                            <span class="ml-1 text-[10px] px-1.5 rounded-full bg-amber-100 text-amber-700">{{ $tp['summary']['hhVisited'] }}</span>
                        @endif
                    </button>
                @endforeach
            </div>

            @foreach ($fuA as $k => $tp)
                <div id="suivitp-a-{{ $k }}" class="suivi-tp-panel {{ $loop->first ? 'active' : '' }} p-6 space-y-6">
                    @include('partials.suivi-a-timepoint', ['d' => $tp, 'tk' => 'a_' . $k])
                </div>
            @endforeach
        </div>

<script>
if (typeof showSuiviTab === 'undefined') {
    window.showSuiviTab = function(key, btn) {
        const bloc = btn.closest('.suivi-bloc');
        if (!bloc) return;
        bloc.querySelectorAll('.suivi-tp-panel').forEach(p => p.classList.remove('active'));
        bloc.querySelectorAll('.suivi-tp-btn').forEach(b => b.classList.remove('active'));
        document.getElementById('suivitp-' + key)?.classList.add('active');
        btn.classList.add('active');
    };
}
window.filterFuaTable = function(tk) {
    const q  = (document.getElementById('fuaSearch-' + tk)?.value || '').toLowerCase();
    const st = document.getElementById('fuaStatus-' + tk)?.value || '';
    const ar = document.getElementById('fuaArm-' + tk)?.value || '';
    let shown = 0;
    document.querySelectorAll('#fuaTable-' + tk + ' tbody tr').forEach(row => {
        const ok = row.textContent.toLowerCase().includes(q)
            && (!st || row.dataset.status === st)
            && (!ar || row.dataset.arm === ar);
        row.style.display = ok ? '' : 'none';
        if (ok) shown++;
    });
    const c = document.getElementById('fuaCount-' + tk);
    if (c) c.textContent = shown;
};
window.filterFuaNets = function(input, tk) {
    const q = input.value.toLowerCase();
    document.querySelectorAll('#fuaNets-' + tk + ' tbody tr').forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
};
</script>

    </div>{{-- /tab-suivi_a --}}
