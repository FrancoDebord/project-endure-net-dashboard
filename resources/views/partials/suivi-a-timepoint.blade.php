{{--
    Suivi Cohorte A — un moment de suivi (6 / 12 / 24 / 36 mois)
    Variables : $d (buildCohortAFollowUp), $tk (préfixe DOM unique)
--}}
@php
    $s      = $d['summary'];
    $n      = $s['nets'];
    $pct    = fn($a, $b) => $b > 0 ? round($a / $b * 100, 1) : 0;
    $statusMeta = [
        'realise'     => ['Suivi réalisé',     'bg-green-50 text-green-700 border-green-200'],
        'non_realise' => ['Non réalisé',       'bg-red-50 text-red-700 border-red-200'],
        'en_cours'    => ['En cours / à compléter', 'bg-amber-50 text-amber-700 border-amber-200'],
        'non_visite'  => ['Non visité',        'bg-gray-50 text-gray-500 border-gray-200'],
    ];
    $formCols = ['visite' => 'Vis.', 'qb' => 'QB', 'membres' => 'Mbr', 'avant' => 'AvS', 'f7' => 'F7', 'f9' => 'F9'];
    $armColor = ['1' => '#C41230', '2' => '#374151'];
@endphp

@if ($s['hhVisited'] === 0)
<div class="rounded-lg border border-dashed border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800">
    Aucune donnée saisie pour le suivi {{ $d['label'] }}.
    {{ $s['hhExpected'] }} ménages de la Cohorte A sont à suivre (voir l'avancement par village / grappe ci-dessous).
</div>
@endif

{{-- ── KPIs ──────────────────────────────────────────────────────────── --}}
<section class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
    @foreach ([
        ['Ménages attendus', $s['hhExpected'], 'Cohorte A consentis', 'var(--red)', null],
        ['Visités', $s['hhVisited'], $pct($s['hhVisited'], $s['hhExpected']) . '% des attendus', '#2563EB', null],
        ['Suivi réalisé', $s['hhDone'], $pct($s['hhDone'], $s['hhExpected']) . '% des attendus', '#16A34A', null],
        ['Non réalisé', $s['hhNotDone'], $s['hhAbsent'] . ' absent(s) · ' . $s['hhMoved'] . ' déménagé(s)', '#DC2626', null],
        ['Saisie incomplète', $s['hhIncomplete'] + $s['hhInProgress'], $s['hhInProgress'] . ' en cours · ' . $s['hhIncomplete'] . ' form. manquants', '#D97706', null],
        ['Alertes cohérence', count($d['alerts']), 'à vérifier', '#7C3AED', null],
    ] as [$lbl, $val, $sub, $color])
    <div class="kpi-card card border-t-2 p-4" style="border-color:{{ $color }}">
        <p class="text-xs text-gray-400 uppercase tracking-widest mb-1">{{ $lbl }}</p>
        <p class="text-3xl font-extrabold" style="color:{{ $color }}">{{ $val }}</p>
        <p class="text-xs text-gray-400 mt-1">{{ $sub }}</p>
    </div>
    @endforeach
</section>

{{-- ── Par bras ──────────────────────────────────────────────────────── --}}
<section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    @foreach ($d['byArm'] as $bk => $a)
    @php $an = $a['nets']; $c = $armColor[$bk] ?? '#374151'; @endphp
    <div class="card overflow-hidden">
        <div class="h-1.5" style="background:{{ $c }}"></div>
        <div class="p-5">
            <div class="flex items-center justify-between mb-4">
                <span class="text-xs font-bold uppercase tracking-widest px-3 py-1 rounded-full {{ $bk === '1' ? 'badge-red' : 'badge-gray' }}">
                    Bras {{ $bk }} · {{ $a['label'] }}
                </span>
                <span class="text-xs text-gray-400">{{ $a['hhDone'] }} / {{ $a['hhExpected'] }} ménages suivis</span>
            </div>

            <p class="text-[11px] font-bold uppercase tracking-wide text-gray-500 mb-2">Ménages</p>
            <div class="space-y-2 mb-4">
                @foreach ([
                    ['Visités', $a['hhVisited'], $a['hhExpected'], '#2563EB'],
                    ['Suivi réalisé', $a['hhDone'], $a['hhExpected'], '#16A34A'],
                ] as [$lbl, $v, $t, $col])
                <div>
                    <div class="flex justify-between text-xs mb-1">
                        <span class="text-gray-600">{{ $lbl }}</span>
                        <span class="font-semibold text-gray-800">{{ $v }} / {{ $t }} <span class="text-gray-400 font-normal">({{ $pct($v, $t) }}%)</span></span>
                    </div>
                    <div class="prog"><div class="prog-fill" style="width:{{ $pct($v, $t) }}%;background:{{ $col }}"></div></div>
                </div>
                @endforeach
            </div>

            <p class="text-[11px] font-bold uppercase tracking-wide text-gray-500 mb-2">Moustiquaires de l'étude (Form 7)</p>
            <div class="space-y-2 mb-4">
                @foreach ([
                    ['Évaluées / distribuées (ménages suivis)', $an['assessed'], $a['netsExpectedDone'], '#64748B'],
                    ['Présentes', $an['present'], $an['assessed'], $c],
                    ['Suspendues (parmi présentes)', $an['hanging'], $an['present'], '#0EA5E9'],
                    ['Utilisées la nuit dernière', $an['usedLastNight'], $an['present'], '#16A34A'],
                    ['Utilisées chaque nuit (7/7)', $an['everyNight'], $an['present'], '#2563EB'],
                    ['Déjà lavées', $an['washed'], $an['present'], '#8B5CF6'],
                    ['Avec trous', $an['withHoles'], $an['present'], '#D97706'],
                ] as [$lbl, $v, $t, $col])
                <div>
                    <div class="flex justify-between text-xs mb-1">
                        <span class="text-gray-600">{{ $lbl }}</span>
                        <span class="font-semibold text-gray-800">{{ $v }} / {{ $t }} <span class="text-gray-400 font-normal">({{ $pct($v, $t) }}%)</span></span>
                    </div>
                    <div class="prog"><div class="prog-fill" style="width:{{ $pct($v, $t) }}%;background:{{ $col }}"></div></div>
                </div>
                @endforeach
            </div>

            <p class="text-[11px] font-bold uppercase tracking-wide text-gray-500 mb-2">
                Intégrité (pHI) <span class="font-normal normal-case text-gray-400">— {{ $an['phiAssessed'] }} moustiquaire(s) évaluée(s){{ $an['phiMedian'] !== null ? ' · médiane ' . $an['phiMedian'] : '' }}</span>
            </p>
            @if ($an['phiAssessed'] > 0)
            <div class="flex h-5 rounded overflow-hidden text-[10px] font-bold text-white">
                @foreach ([[$an['phiGood'], '#16A34A'], [$an['phiAcceptable'], '#F59E0B'], [$an['phiTorn'], '#DC2626']] as [$v, $col])
                    @if ($v > 0)
                    <div class="flex items-center justify-center" style="width:{{ $pct($v, $an['phiAssessed']) }}%;background:{{ $col }}">{{ $pct($v, $an['phiAssessed']) }}%</div>
                    @endif
                @endforeach
            </div>
            <div class="flex gap-4 mt-1.5 text-[11px] text-gray-500">
                <span><span class="inline-block w-2 h-2 rounded-sm bg-green-600"></span> Bon {{ $an['phiGood'] }}</span>
                <span><span class="inline-block w-2 h-2 rounded-sm bg-amber-500"></span> Acceptable {{ $an['phiAcceptable'] }}</span>
                <span><span class="inline-block w-2 h-2 rounded-sm bg-red-600"></span> Déchiré {{ $an['phiTorn'] }}</span>
            </div>
            @else
            <p class="text-xs text-gray-300 italic">Aucune donnée</p>
            @endif
        </div>
    </div>
    @endforeach
</section>

{{-- ── Visites par tablette et par jour (Form 1a : a_tablette_id × a_date_visite_id) ── --}}
@php
    $td = $d['tabletDaily'] ?? ['dates' => [], 'rows' => [], 'dayTotals' => [], 'total' => 0, 'max' => 0];
    $fmtDay = fn($day) => \Carbon\Carbon::parse($day)->locale('fr')->isoFormat('ddd D MMM');
    $tdChart = [
        'tablets' => collect($td['rows'])->map(fn($r) => strtoupper($r['tablet']))->values(),
        'totals'  => collect($td['rows'])->pluck('total')->values(),
        'active'  => collect($td['rows'])->pluck('days')->values(),
        'days'    => collect($td['dates'])->map(fn($day) => [
            'label' => $fmtDay($day),
            'total' => $td['dayTotals'][$day] ?? 0,
            'data'  => collect($td['rows'])->map(fn($r) => $r['counts'][$day] ?? 0)->values(),
        ])->values(),
    ];
    $nDays = count($td['dates']);
@endphp
@if (!empty($td['rows']))
<section class="card overflow-hidden">
    <div class="px-5 pt-4 pb-3 border-b border-gray-50">
        <p class="section-title mb-0.5">Visites par tablette et par jour</p>
        <p class="text-xs text-gray-500">Formulaires Visite Ménage saisis au suivi {{ $d['label'] }} : {{ $td['total'] }} visite(s), {{ count($td['rows']) }} tablette(s), {{ $nDays }} jour(s).</p>
    </div>
    <div class="px-5 pt-4 pb-4">
        <div class="flex flex-wrap items-center gap-1.5 mb-3" role="group" aria-label="Vue affichée" id="tdBtns-{{ $tk }}">
            <button type="button" data-mode="all" class="td-btn text-xs px-2.5 py-1 rounded-full border">Par jour</button>
            @foreach ($tdChart['days'] as $i => $day)
            <button type="button" data-mode="{{ $i }}" class="td-btn text-xs px-2.5 py-1 rounded-full border">{{ $day['label'] }}</button>
            @endforeach
            <button type="button" data-mode="total" class="td-btn text-xs px-2.5 py-1 rounded-full border">Total</button>
        </div>
        <p class="text-xs text-gray-500 mb-1" id="tdSub-{{ $tk }}"></p>
        <div style="position:relative;height:320px">
            <canvas id="tdChart-{{ $tk }}" role="img" aria-label="Nombre de visites par tablette et par jour"></canvas>
        </div>
        {{-- Vue tableau accessible (lecteurs d'écran) --}}
        <table class="sr-only">
            <caption>Visites par tablette et par jour</caption>
            <thead><tr><th>Tablette</th>@foreach ($tdChart['days'] as $day)<th>{{ $day['label'] }}</th>@endforeach<th>Total</th></tr></thead>
            <tbody>@foreach ($td['rows'] as $r)<tr><th>{{ strtoupper($r['tablet']) }}</th>@foreach ($r['counts'] as $v)<td>{{ $v }}</td>@endforeach<td>{{ $r['total'] }}</td></tr>@endforeach</tbody>
        </table>
    </div>
    <script>
    (function () {
        const cfg = @json($tdChart);
        const tk  = @json($tk);
        const el  = document.getElementById('tdChart-' + tk);
        if (!el || typeof Chart === 'undefined') return;
        const btns = document.querySelectorAll('#tdBtns-' + tk + ' .td-btn');
        const sub  = document.getElementById('tdSub-' + tk);
        const INK = '#374151', MUTED = '#6B7280', GRID = '#EEF0F3';
        const fmt = v => v.toFixed(1).replace('.', ',');

        // Jours = rampe bleue ordonnée (ancien → récent = clair → foncé)
        const RAMP = ['#84b9f3', '#6aabf1', '#519ced', '#338ced', '#257de0', '#2370cd', '#1b64be', '#1757ac', '#0f4a96', '#0e3d7e'];
        const nD = cfg.days.length;
        const dayColor = i => RAMP[nD <= 1 ? RAMP.length - 3 : Math.round(i / (nD - 1) * (RAMP.length - 1))];
        const STACK = nD > 7; // au-delà de 7 jours, barres empilées (sinon trop de barres)

        let mode = 'all';

        // Valeurs au-dessus des barres (vue jour unique / total) + ligne de moyenne
        const overlay = {
            id: 'tdOverlay',
            afterDatasetsDraw(chart) {
                if (mode === 'all' && !STACK && nD > 3) return; // trop dense pour étiqueter chaque barre
                const { ctx, chartArea: a, scales: { y } } = chart;
                ctx.save();
                ctx.font = '600 11px sans-serif'; ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'bottom';
                if (mode === 'all' && STACK) {
                    const last = chart.getDatasetMeta(chart.data.datasets.length - 1).data;
                    last.forEach((bar, i) => { if (cfg.totals[i]) ctx.fillText(cfg.totals[i], bar.x, y.getPixelForValue(cfg.totals[i]) - 3); });
                } else {
                    chart.data.datasets.forEach((ds, di) => chart.getDatasetMeta(di).data.forEach((bar, i) => {
                        if (ds.data[i] > 0) ctx.fillText(ds.data[i], bar.x, bar.y - 3);
                    }));
                }
                if (mode !== 'all') {
                    const vals = chart.data.datasets[0].data.filter(v => v > 0);
                    if (vals.length) {
                        const mean = vals.reduce((s, v) => s + v, 0) / vals.length;
                        const yy = y.getPixelForValue(mean);
                        ctx.strokeStyle = '#9CA3AF'; ctx.setLineDash([4, 4]); ctx.lineWidth = 1;
                        ctx.beginPath(); ctx.moveTo(a.left, yy); ctx.lineTo(a.right, yy); ctx.stroke();
                        ctx.setLineDash([]); ctx.font = '11px sans-serif'; ctx.fillStyle = MUTED; ctx.textAlign = 'right';
                        ctx.fillText('moyenne ' + fmt(mean), a.right, yy - 3);
                    }
                }
                ctx.restore();
            }
        };

        const chart = new Chart(el, {
            type: 'bar',
            data: { labels: cfg.tablets, datasets: [] },
            options: {
                responsive: true, maintainAspectRatio: false,
                layout: { padding: { top: 18 } },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, boxHeight: 12, color: MUTED, font: { size: 11 } } },
                    tooltip: { callbacks: {
                        label: it => ' ' + it.dataset.label + ' : ' + it.parsed.y + ' visite(s)',
                        footer: it => {
                            const i = it[0].dataIndex;
                            return 'Total : ' + cfg.totals[i] + ' · ' + cfg.active[i] + ' jour(s) travaillé(s) · moy. ' + fmt(cfg.totals[i] / Math.max(cfg.active[i], 1)) + ' / jour';
                        },
                    } },
                },
                scales: {
                    x: { stacked: false, grid: { display: false }, ticks: { color: MUTED, font: { size: 11 } } },
                    y: { stacked: false, beginAtZero: true, grid: { color: GRID }, border: { display: false },
                         ticks: { precision: 0, color: '#9CA3AF', font: { size: 11 } },
                         title: { display: true, text: 'Visites (Form 1a)', color: '#9CA3AF', font: { size: 11 } } },
                },
            },
            plugins: [overlay],
        });

        const bar = (label, data, color, extra = {}) => Object.assign({
            label, data, backgroundColor: color, borderColor: '#FFFFFF', borderWidth: 0,
            borderRadius: 4, borderSkipped: 'bottom', maxBarThickness: 36,
            categoryPercentage: 0.75, barPercentage: 0.9,
        }, extra);

        function show(m) {
            mode = m;
            let ds, text;
            if (m === 'all') {
                ds = cfg.days.map((d, i) => bar(d.label, d.data, dayColor(i),
                    STACK ? { borderRadius: 0, borderWidth: { top: 2 }, borderSkipped: false } : {}));
                const tot = cfg.totals.reduce((s, v) => s + v, 0);
                text = 'Tous les jours : ' + tot + ' visite(s) en ' + nD + ' jour(s).' + (STACK ? ' Barres empilées par jour (survoler pour le détail).' : '');
            } else if (m === 'total') {
                ds = [bar('Total', cfg.totals, '#1757ac')];
                text = 'Total par tablette sur ' + nD + ' jour(s).';
            } else {
                const d = cfg.days[m];
                ds = [bar(d.label, d.data, dayColor(+m))];
                text = d.label + ' : ' + d.total + ' visite(s) par ' + d.data.filter(v => v > 0).length + ' tablette(s) active(s).';
            }
            const stacked = m === 'all' && STACK;
            chart.options.scales.x.stacked = stacked;
            chart.options.scales.y.stacked = stacked;
            chart.options.plugins.legend.display = m === 'all';
            chart.data.datasets = ds;
            chart.update();
            sub.textContent = text;
            btns.forEach(b => {
                const on = b.dataset.mode === String(m);
                b.classList.toggle('bg-gray-800', on); b.classList.toggle('text-white', on); b.classList.toggle('border-gray-800', on);
                b.classList.toggle('bg-white', !on); b.classList.toggle('text-gray-600', !on); b.classList.toggle('border-gray-200', !on);
            });
        }
        btns.forEach(b => b.addEventListener('click', () => show(b.dataset.mode === 'all' || b.dataset.mode === 'total' ? b.dataset.mode : +b.dataset.mode)));
        show('all');
    })();
    </script>
</section>
@endif

{{-- ── Répartitions Form 7 — par moustiquaire de l'étude (bras) ─────── --}}
@php
    $barList = function (array $items, string $color, int $total) use ($pct) {
        if (empty($items)) return '<p class="text-xs text-gray-300 italic">Aucune donnée</p>';
        $h = '<div class="space-y-2">';
        foreach ($items as $lbl => $v) {
            $p = $pct($v, $total);
            $h .= '<div><div class="flex justify-between text-xs mb-1"><span class="text-gray-600">' . e($lbl) . '</span>'
                . '<span class="font-semibold text-gray-800">' . $v . ' <span class="text-gray-400 font-normal">(' . $p . '%)</span></span></div>'
                . '<div class="prog"><div class="prog-fill" style="width:' . $p . '%;background:' . $color . '"></div></div></div>';
        }
        return $h . '</div>';
    };
    $fmtNum = fn($v, $unit = '') => $v === null ? '—' : rtrim(rtrim(number_format($v, 1, ',', ' '), '0'), ',') . $unit;
    $arms = $d['byArm'];
    $armBadge = fn($bk, $a) => '<span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wide text-gray-700">'
        . '<span class="inline-block w-2.5 h-2.5 rounded-sm" style="background:' . ($armColor[$bk] ?? '#374151') . '"></span>'
        . e($a['label']) . '</span>';
    // Une carte = un indicateur, une colonne par moustiquaire de l'étude
    $armSplit = function (string $title, \Closure $sub, string $key, string $totKey, bool $nets = true) use ($arms, $armColor, $armBadge, $barList) {
        $h = '<p class="text-sm font-semibold text-gray-700 mb-3">' . e($title) . '</p><div class="grid grid-cols-2 gap-4">';
        foreach ($arms as $bk => $a) {
            $an = $nets ? $a['nets'] : $a;
            $h .= '<div class="min-w-0">' . $armBadge($bk, $a)
                . '<p class="text-[11px] text-gray-400 mt-0.5 mb-2">' . e($sub($an)) . '</p>'
                . $barList($an[$key], $armColor[$bk] ?? '#374151', (int) $an[$totKey]) . '</div>';
        }
        return $h . '</div>';
    };
@endphp
<section class="grid grid-cols-1 xl:grid-cols-3 gap-6">
    <div class="card p-5">{!! $armSplit('Attrition — sort des moustiquaires absentes', fn($an) => $an['absent'] . ' absente(s) sur ' . $an['assessed'] . ' évaluée(s)', 'absenceReasons', 'absent') !!}</div>
    <div class="card p-5">{!! $armSplit('Où la moustiquaire a été trouvée', fn($an) => $an['present'] . ' présente(s)', 'locations', 'present') !!}</div>
    <div class="card p-5">{!! $armSplit('Utilisation sur les 7 dernières nuits', fn($an) => $an['present'] . ' présente(s)', 'use7', 'present') !!}</div>
</section>

{{-- ── Form 7 — résultats détaillés, par moustiquaire de l'étude ─────── --}}
<section class="card overflow-hidden">
    <div class="px-5 pt-4 pb-3 border-b border-gray-50">
        <p class="section-title mb-0.5">Form 7 — résultats détaillés par moustiquaire de l'étude</p>
        <p class="text-xs text-gray-400">Devenir, suspension, utilisation, lavage, trous et modifications · {{ collect($arms)->pluck('label')->implode(' vs ') }} · suivi {{ $d['label'] }}</p>
    </div>

    <div class="overflow-x-auto border-b border-gray-50">
        <table class="w-full text-xs">
            <thead>
                <tr class="text-[11px] text-gray-400 uppercase tracking-wide">
                    <th class="py-2 px-4 text-left font-medium">Moustiquaire</th>
                    <th class="py-2 px-4 text-right font-medium">Ancienneté déclarée<br><span class="normal-case tracking-normal">Q6 · médiane, hors « ne sait pas »</span></th>
                    <th class="py-2 px-4 text-right font-medium">Dormeurs / moustiquaire<br><span class="normal-case tracking-normal">Q14 · moyenne</span></th>
                    <th class="py-2 px-4 text-right font-medium">Lavages sur 6 mois<br><span class="normal-case tracking-normal">Q17 · médiane / moyenne</span></th>
                    <th class="py-2 px-4 text-right font-medium">Lavées<br><span class="normal-case tracking-normal">parmi les présentes</span></th>
                    <th class="py-2 px-4 text-right font-medium">Modifiées<br><span class="normal-case tracking-normal">Q29 · parmi celles avec trous</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @foreach ($arms as $bk => $a)
                @php $an = $a['nets']; @endphp
                <tr>
                    <th scope="row" class="py-2.5 px-4 text-left">{!! $armBadge($bk, $a) !!}</th>
                    <td class="py-2.5 px-4 text-right text-base font-bold text-gray-800 tabular-nums">{{ $fmtNum($an['durationMedian'], ' mois') }}</td>
                    <td class="py-2.5 px-4 text-right text-base font-bold text-gray-800 tabular-nums">{{ $fmtNum($an['sleepersMean']) }}</td>
                    <td class="py-2.5 px-4 text-right text-base font-bold text-gray-800 tabular-nums">{{ $fmtNum($an['washCountMedian']) }} / {{ $fmtNum($an['washCountMean']) }}</td>
                    <td class="py-2.5 px-4 text-right text-base font-bold text-gray-800 tabular-nums">{{ $an['washed'] }} / {{ $an['present'] }} <span class="text-xs font-normal text-gray-400">({{ $pct($an['washed'], $an['present']) }}%)</span></td>
                    <td class="py-2.5 px-4 text-right text-base font-bold text-gray-800 tabular-nums">{{ $an['modified'] }} / {{ $an['holeAssessed'] }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-px bg-gray-100">
        @foreach ([
            ['Usage du matériau (Q8) · plusieurs réponses', fn($an) => $an['otherUse'] . ' utilisée(s) à d\'autres usages', 'materialUses', 'otherUse'],
            ['Pourquoi non suspendue (Q10)', fn($an) => $an['notHung'] . ' non suspendue(s) ou rangée(s)', 'notHangingReasons', 'notHung'],
            ['Type de couchage (Q11)', fn($an) => $an['present'] . ' présente(s)', 'sleepingPlaces', 'present'],
            ['Pourquoi personne n\'a dormi dessous (Q13)', fn($an) => $an['notUsed'] . ' non utilisée(s) la nuit dernière', 'notUsedReasons', 'notUsed'],
            ['Produit du dernier lavage (Q18)', fn($an) => $an['washed'] . ' déjà lavée(s)', 'washProducts', 'washed'],
            ['Lieu de séchage (Q19)', fn($an) => $an['washed'] . ' déjà lavée(s)', 'washDryLocations', 'washed'],
            ['Séchage ombre / soleil (Q20)', fn($an) => $an['washed'] . ' déjà lavée(s)', 'washDryExposure', 'washed'],
            ['Cause des trous (Q22) · plusieurs réponses', fn($an) => $an['holeAssessed'] . ' avec trous', 'holeCauses', 'holeAssessed'],
            ['Type de modification (Q30)', fn($an) => $an['modified'] . ' modifiée(s)', 'modificationTypes', 'modified'],
        ] as [$title, $sub, $key, $totKey])
        <div class="bg-white p-5">{!! $armSplit($title, $sub, $key, $totKey) !!}</div>
        @endforeach
    </div>

    @if (!empty($d['openAnswers']))
    <details class="border-t border-gray-100">
        <summary class="px-5 py-3 cursor-pointer text-sm font-semibold text-gray-700">
            Réponses ouvertes du Form 7 <span class="text-xs font-normal text-gray-400">({{ count($d['openAnswers']) }})</span>
        </summary>
        <div class="overflow-x-auto max-h-96 overflow-y-auto">
            <table class="w-full text-xs">
                <thead class="sticky top-0 bg-gray-50">
                    <tr class="text-gray-400 uppercase border-b">
                        <th class="py-2 px-3 text-left whitespace-nowrap">Question</th>
                        <th class="py-2 px-3 text-left">Réponse</th>
                        <th class="py-2 px-3 text-left whitespace-nowrap">Ménage</th>
                        <th class="py-2 px-3 text-left whitespace-nowrap">Moustiquaire</th>
                        <th class="py-2 px-3 text-left whitespace-nowrap">Bras</th>
                        <th class="py-2 px-3 text-left whitespace-nowrap">Date · Agent</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach ($d['openAnswers'] as $o)
                    <tr class="hov-row">
                        <td class="py-1.5 px-3 text-gray-500 whitespace-nowrap">{{ $o['question'] }}</td>
                        <td class="py-1.5 px-3 text-gray-800">{{ $o['text'] }}</td>
                        <td class="py-1.5 px-3 font-mono whitespace-nowrap">{{ $o['hh'] }}</td>
                        <td class="py-1.5 px-3 font-mono whitespace-nowrap">{{ $o['code'] }}</td>
                        <td class="py-1.5 px-3 whitespace-nowrap">{{ $o['bras'] }}</td>
                        <td class="py-1.5 px-3 whitespace-nowrap text-gray-500">{{ $o['date'] ?: '—' }} · {{ $o['agent'] ?: '—' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
    @endif
</section>

{{-- ══ Détails par bras : PermaNet Dual / Interceptor G2 ══════════════════ --}}
@php
    // Tableau compact « indicateur | bras 1 | bras 2 »
    $armTable = function (array $rows) use ($arms, $armBadge) {
        $h = '<table class="w-full text-xs mb-4"><thead><tr><th class="text-left font-normal text-gray-400 pb-1.5"></th>';
        foreach ($arms as $bk => $a) $h .= '<th class="text-right pb-1.5 pl-2">' . $armBadge($bk, $a) . '</th>';
        $h .= '</tr></thead><tbody class="divide-y divide-gray-50">';
        foreach ($rows as [$lbl, $fn]) {
            $h .= '<tr><td class="py-1.5 text-gray-500">' . e($lbl) . '</td>';
            foreach ($arms as $a) $h .= '<td class="py-1.5 pl-2 text-right font-semibold text-gray-800 tabular-nums">' . $fn($a) . '</td>';
            $h .= '</tr>';
        }
        return $h . '</tbody></table>';
    };
    $armOfHh   = collect($d['households'])->pluck('brasKey', 'id');
    $armHeader = fn($bk, $a, $extra = '') => '<div class="flex items-center gap-2 px-5 py-2 bg-gray-50 border-y border-gray-100">'
        . '<span class="inline-block w-1 h-4 rounded" style="background:' . ($armColor[$bk] ?? '#374151') . '"></span>'
        . '<span class="text-xs font-bold uppercase tracking-wide text-gray-700">Bras ' . $bk . ' · ' . e($a['label']) . '</span>'
        . '<span class="text-xs text-gray-400">' . $extra . '</span></div>';
@endphp

{{-- ── Avant suivi / Autres moustiquaires / Membres — par bras ───────── --}}
<section class="grid grid-cols-1 xl:grid-cols-3 gap-6">
    <div class="card p-5">
        <p class="section-title mb-3">Formulaire Avant Suivi</p>
        {!! $armTable([
            ['Ménages absents', fn($a) => $a['hhAbsent']],
            ['Ménages déménagés', fn($a) => $a['hhMoved']],
            ['Suivi non réalisé', fn($a) => $a['hhNotDone']],
            ['Ont acquis d\'autres moustiquaires', fn($a) => $a['hhNewNets'] . ' <span class="text-gray-400 font-normal">(' . $a['newNetsTotal'] . ')</span>'],
        ]) !!}
        @if (collect($arms)->contains(fn($a) => !empty($a['notDoneReasons'])))
            <div class="mb-4">{!! $armSplit('Raisons du non-suivi', fn($a) => $a['hhNotDone'] . ' ménage(s)', 'notDoneReasons', 'hhNotDone', false) !!}</div>
        @endif
        @if (collect($arms)->contains(fn($a) => !empty($a['newNetSources'])))
            {!! $armSplit('Sources des nouvelles moustiquaires', fn($a) => $a['hhNewNets'] . ' ménage(s)', 'newNetSources', 'hhNewNets', false) !!}
        @endif
    </div>
    <div class="card p-5">
        <p class="section-title mb-3">Autres moustiquaires (Q29/Q30 · Form 9)</p>
        {!! $armTable([
            ['Ménages déclarant des moustiquaires (Q29)', fn($a) => $a['hhOtherNets']],
            ['Nombre déclaré (Q30)', fn($a) => $a['otherNetsDeclared']],
            ['Décrites (Form 9)', fn($a) => $a['f9Count']],
            ['Utilisées la nuit dernière', fn($a) => $a['otherNetsUsed']],
        ]) !!}
        {!! $armSplit('Marques', fn($a) => $a['f9Count'] . ' décrite(s)', 'otherNetBrands', 'f9Count', false) !!}
    </div>
    <div class="card p-5">
        <p class="section-title mb-3">Membres du ménage</p>
        {!! $armTable([
            ['Membres enregistrés', fn($a) => $a['members']],
            ['Ménages avec liste saisie', fn($a) => $a['memberHh']],
            ['Membres par ménage (moy.)', fn($a) => $a['memberHh'] ? number_format($a['members'] / $a['memberHh'], 1, ',', ' ') : '—'],
            ['Vivent habituellement ici (Q05)', fn($a) => $a['memberLiveHere'] . ' <span class="text-gray-400 font-normal">(' . $pct($a['memberLiveHere'], $a['members']) . '%)</span>'],
            ['Ont dormi ici la nuit dernière (Q06)', fn($a) => $a['memberSlept'] . ' <span class="text-gray-400 font-normal">(' . $pct($a['memberSlept'], $a['members']) . '%)</span>'],
            ['Enfants de moins de 5 ans', fn($a) => $a['memberUnder5']],
            ['Femmes', fn($a) => $a['memberFemale'] . ' <span class="text-gray-400 font-normal">(' . $pct($a['memberFemale'], $a['members']) . '%)</span>'],
        ]) !!}
        <p class="text-[11px] text-gray-400">Tous les membres du ménage sont enregistrés à nouveau à chaque suivi.</p>
    </div>
</section>

{{-- ── Alertes de cohérence — par bras ──────────────────────────────── --}}
@if (count($d['alerts']))
@php
    $alertGroups = collect($d['alerts'])->groupBy(fn($al) => $armOfHh->get($al['hh'], ''));
@endphp
<section class="card overflow-hidden">
    <details>
        <summary class="px-5 py-3 cursor-pointer section-title flex items-center gap-2">
            Alertes de cohérence
            <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-red-50 text-red-700">{{ count($d['alerts']) }}</span>
            @foreach ($arms as $bk => $a)
                <span class="text-xs font-normal text-gray-400">{{ $a['label'] }} : {{ count($alertGroups->get($bk, [])) }}</span>
            @endforeach
        </summary>
        @foreach (array_merge(array_keys($arms), ['']) as $bk)
            @php $grp = $alertGroups->get($bk, collect()); @endphp
            @continue($grp->isEmpty())
            {!! $bk !== '' ? $armHeader($bk, $arms[$bk], $grp->count() . ' alerte(s)') : '<div class="px-5 py-2 bg-gray-50 border-y border-gray-100 text-xs font-bold uppercase tracking-wide text-gray-700">Hors Cohorte A <span class="font-normal normal-case text-gray-400">' . $grp->count() . ' alerte(s)</span></div>' !!}
            <ul class="divide-y divide-gray-50 text-sm">
                @foreach ($grp as $al)
                <li class="px-5 py-2 flex items-start gap-3">
                    <span class="mt-0.5 text-[10px] font-bold uppercase px-1.5 py-0.5 rounded {{ $al['type'] === 'critical' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700' }}">{{ $al['type'] === 'critical' ? 'Critique' : 'Attention' }}</span>
                    <span class="font-mono text-xs text-gray-700 whitespace-nowrap">{{ $al['hh'] }}</span>
                    <span class="text-xs text-gray-600">{{ $al['msg'] }}</span>
                </li>
                @endforeach
            </ul>
        @endforeach
    </details>
</section>
@endif

{{-- ── Avancement par village / grappe — par bras ───────────────────── --}}
<section class="card overflow-hidden">
    <details>
        <summary class="px-5 py-3 cursor-pointer section-title">
            Avancement par village / grappe
            <span class="text-xs font-normal text-gray-400">({{ $s['hhExpected'] - $s['hhVisited'] }} ménages restant à visiter)</span>
        </summary>
        @foreach ($arms as $bk => $a)
        @php $clusters = collect($d['byCluster'])->where('brasKey', $bk); @endphp
        {!! $armHeader($bk, $a, $a['hhVisited'] . ' / ' . $a['hhExpected'] . ' visités · ' . ($a['hhExpected'] - $a['hhVisited']) . ' restants') !!}
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead>
                    <tr class="text-gray-400 uppercase border-b">
                        <th class="py-2 px-3 text-left">Village</th>
                        <th class="py-2 px-3 text-left">Grappe</th>
                        <th class="py-2 px-3 text-center">Attendus</th>
                        <th class="py-2 px-3 text-center">Visités</th>
                        <th class="py-2 px-3 text-center">Réalisés</th>
                        <th class="py-2 px-3 text-center">Non réalisés</th>
                        <th class="py-2 px-3 text-center">Restants</th>
                        <th class="py-2 px-3 text-left w-48">Progression</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse ($clusters as $c)
                    <tr class="hov-row">
                        <td class="py-1.5 px-3">{{ $c['village'] }}</td>
                        <td class="py-1.5 px-3">{{ $c['cluster'] }}</td>
                        <td class="py-1.5 px-3 text-center">{{ $c['expected'] }}</td>
                        <td class="py-1.5 px-3 text-center">{{ $c['visited'] }}</td>
                        <td class="py-1.5 px-3 text-center text-green-700 font-semibold">{{ $c['done'] }}</td>
                        <td class="py-1.5 px-3 text-center text-red-600">{{ $c['notDone'] ?: '' }}</td>
                        <td class="py-1.5 px-3 text-center">{{ $c['expected'] - $c['visited'] }}</td>
                        <td class="py-1.5 px-3">
                            <div class="prog"><div class="prog-fill" style="width:{{ $pct($c['visited'], $c['expected']) }}%;background:#16A34A"></div></div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="py-2 px-3 text-gray-300 italic">Aucune grappe</td></tr>
                    @endforelse
                </tbody>
                @if ($clusters->count() > 1)
                <tfoot>
                    <tr class="font-semibold text-gray-700 border-t border-gray-200">
                        <td class="py-1.5 px-3" colspan="2">Total {{ $a['label'] }}</td>
                        <td class="py-1.5 px-3 text-center">{{ $clusters->sum('expected') }}</td>
                        <td class="py-1.5 px-3 text-center">{{ $clusters->sum('visited') }}</td>
                        <td class="py-1.5 px-3 text-center text-green-700">{{ $clusters->sum('done') }}</td>
                        <td class="py-1.5 px-3 text-center text-red-600">{{ $clusters->sum('notDone') ?: '' }}</td>
                        <td class="py-1.5 px-3 text-center">{{ $clusters->sum('expected') - $clusters->sum('visited') }}</td>
                        <td></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
        @endforeach
    </details>
</section>

{{-- ── Ménages visités — un tableau par bras ────────────────────────── --}}
@if (count($d['households']))
@foreach ($arms as $bk => $a)
@php
    $armHh = collect($d['households'])->where('brasKey', $bk);
    $tkb   = $tk . '_' . $bk;
@endphp
<section class="card overflow-hidden">
    <div class="h-1" style="background:{{ $armColor[$bk] ?? '#374151' }}"></div>
    <details {{ $loop->first ? 'open' : '' }}>
        <summary class="px-5 py-3 cursor-pointer section-title">
            Ménages — {{ $a['label'] }} · {{ $d['label'] }}
            <span class="text-xs font-normal text-gray-400">(<span id="fuaCount-{{ $tkb }}">{{ $armHh->count() }}</span> affichés)</span>
        </summary>
        <div class="px-5 pb-3 flex flex-wrap gap-2">
            <input id="fuaSearch-{{ $tkb }}" type="text" placeholder="Rechercher (ID, village, agent…)"
                   oninput="filterFuaTable('{{ $tkb }}')"
                   class="text-xs border border-gray-200 rounded-lg px-3 py-1.5 w-64">
            <select id="fuaStatus-{{ $tkb }}" onchange="filterFuaTable('{{ $tkb }}')" class="text-xs border border-gray-200 rounded-lg px-2 py-1.5">
                <option value="">Tous statuts</option>
                @foreach ($statusMeta as $sk => [$sl]) <option value="{{ $sk }}">{{ $sl }}</option> @endforeach
            </select>
            <span class="text-[11px] text-gray-400 self-center">Vis. = Visite · QB = Questionnaire Base · Mbr = Membres · AvS = Avant Suivi</span>
        </div>
        <div class="overflow-x-auto max-h-[600px] overflow-y-auto">
            <table id="fuaTable-{{ $tkb }}" class="w-full text-xs">
                <thead class="sticky top-0 bg-gray-50">
                    <tr class="text-gray-400 uppercase border-b">
                        <th class="py-2 px-3 text-left">Ménage</th>
                        <th class="py-2 px-3 text-left">Village / Grappe</th>
                        <th class="py-2 px-3 text-left">Statut</th>
                        <th class="py-2 px-3 text-left">Date</th>
                        <th class="py-2 px-3 text-left">Agent</th>
                        @foreach ($formCols as $fl) <th class="py-2 px-1.5 text-center">{{ $fl }}</th> @endforeach
                        <th class="py-2 px-3 text-center">Moustiq. présentes / distrib.</th>
                        <th class="py-2 px-3 text-left">Manquants</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach ($armHh as $h)
                    @php [$sl, $scls] = $statusMeta[$h['status']]; @endphp
                    <tr class="hov-row" data-status="{{ $h['status'] }}">
                        <td class="py-1.5 px-3 font-mono whitespace-nowrap">{{ $h['id'] }}</td>
                        <td class="py-1.5 px-3 whitespace-nowrap">{{ $h['village'] }} <span class="text-gray-400">· {{ $h['cluster'] }}</span></td>
                        <td class="py-1.5 px-3 whitespace-nowrap">
                            <span class="px-1.5 py-0.5 rounded border text-[10px] font-semibold {{ $scls }}">{{ $sl }}</span>
                            @if ($h['status'] === 'non_realise' && $h['notDoneReason'] !== '')
                                <span class="text-[10px] text-gray-400 block">{{ [ '1' => 'Absent', '2' => 'Refus', '3' => 'Malade', '99' => 'Autre'][$h['notDoneReason']] ?? '' }}</span>
                            @endif
                        </td>
                        <td class="py-1.5 px-3 whitespace-nowrap">{{ $h['date'] ?: '—' }}</td>
                        <td class="py-1.5 px-3">{{ $h['agent'] ?: '—' }}</td>
                        @foreach ($formCols as $fk => $fl)
                        <td class="py-1.5 px-1.5 text-center">
                            @if ($h['forms'][$fk])
                                <span class="text-green-600 font-bold">✓</span>
                                @if ($fk === 'f7')<span class="text-[10px] text-gray-400">{{ $h['f7Count'] }}</span>@endif
                                @if ($fk === 'f9')<span class="text-[10px] text-gray-400">{{ $h['f9Count'] }}</span>@endif
                                @if ($fk === 'membres')<span class="text-[10px] text-gray-400">{{ $h['memCount'] }}</span>@endif
                            @elseif ($fk === 'f9' && !$h['otherNetsYes'])
                                <span class="text-gray-300">n/a</span>
                            @else
                                <span class="text-gray-300">·</span>
                            @endif
                        </td>
                        @endforeach
                        <td class="py-1.5 px-3 text-center">{{ $h['f7Count'] ? $h['netsPresent'] : '—' }} / {{ $h['netsExpected'] }}</td>
                        <td class="py-1.5 px-3 text-red-600">{{ implode(', ', $h['missing']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</section>
@endforeach
@endif

{{-- ── Détail par moustiquaire (Form 7) — un tableau par bras ───────── --}}
@if (count($d['netRows']))
@php
    $yn = fn($v) => $v === '1' ? '<span class="text-green-600 font-semibold">Oui</span>' : ($v === '0' ? '<span class="text-red-600">Non</span>' : '<span class="text-gray-300">—</span>');
@endphp
@foreach ($arms as $bk => $a)
@php
    $armNets = collect($d['netRows'])->where('brasKey', $bk);
    $tkb     = $tk . '_' . $bk;
@endphp
<section class="card overflow-hidden">
    <div class="h-1" style="background:{{ $armColor[$bk] ?? '#374151' }}"></div>
    <details>
        <summary class="px-5 py-3 cursor-pointer section-title">
            Détail par moustiquaire — {{ $a['label'] }} (Form 7) <span class="text-xs font-normal text-gray-400">({{ $armNets->count() }})</span>
        </summary>
        <div class="px-5 pb-3">
            <input type="text" placeholder="Rechercher…" oninput="filterFuaNets(this, '{{ $tkb }}')"
                   class="text-xs border border-gray-200 rounded-lg px-3 py-1.5 w-64">
        </div>
        <div class="overflow-x-auto max-h-[500px] overflow-y-auto">
            <table id="fuaNets-{{ $tkb }}" class="w-full text-xs">
                <thead class="sticky top-0 bg-gray-50">
                    <tr class="text-gray-400 uppercase border-b">
                        <th class="py-2 px-3 text-left">Ménage</th>
                        <th class="py-2 px-3 text-left">Village</th>
                        <th class="py-2 px-3 text-center">N°</th>
                        <th class="py-2 px-3 text-left">Code</th>
                        <th class="py-2 px-3 text-left">Date</th>
                        <th class="py-2 px-3 text-center">Présente</th>
                        <th class="py-2 px-3 text-left">Sort / Emplacement</th>
                        <th class="py-2 px-3 text-center">Nuit dern.</th>
                        <th class="py-2 px-3 text-left">7 nuits</th>
                        <th class="py-2 px-3 text-center">Lavée</th>
                        <th class="py-2 px-3 text-center">pHI</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach ($armNets as $r)
                    @php
                        $phiCls = !empty($r['fullyTorn']) ? 'text-red-700' : ($r['phi'] === null ? 'text-gray-300' : ($r['phi'] <= 64 ? 'text-green-700' : ($r['phi'] <= 642 ? 'text-amber-600' : 'text-red-700')));
                    @endphp
                    <tr class="hov-row">
                        <td class="py-1.5 px-3 font-mono whitespace-nowrap">{{ $r['hh'] }}</td>
                        <td class="py-1.5 px-3 whitespace-nowrap">{{ $r['village'] }}</td>
                        <td class="py-1.5 px-3 text-center">{{ $r['num'] ?: '—' }}</td>
                        <td class="py-1.5 px-3 font-mono">{{ $r['code'] ?: '—' }}</td>
                        <td class="py-1.5 px-3 whitespace-nowrap">{{ $r['date'] ?: '—' }}</td>
                        <td class="py-1.5 px-3 text-center">{!! $yn($r['present']) !!}</td>
                        <td class="py-1.5 px-3">{{ $r['present'] === '0' ? $r['absence'] : $r['location'] }}</td>
                        <td class="py-1.5 px-3 text-center">{!! $yn($r['used']) !!}</td>
                        <td class="py-1.5 px-3">{{ $r['use7'] ?: '—' }}</td>
                        <td class="py-1.5 px-3 text-center">{!! $yn($r['washed']) !!}</td>
                        <td class="py-1.5 px-3 text-center font-semibold {{ $phiCls }}">{{ !empty($r['fullyTorn']) ? 'Déchirée (999)' : ($r['phi'] ?? '—') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</section>
@endforeach
@endif
