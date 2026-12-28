{{-- Rapprochement fiches Form 7 / moustiquaires distribuées. Variables : $d, $s, $arms, $armBadge --}}
@php
    $R    = \App\Services\Form7NetReconciler::class;
    $cols = collect($arms)->map(fn($a) => $a)->put('total', $s);
    $line = fn(\Closure $f) => $cols->map($f);
    $rows = [
        ['Fiches Form 7 saisies', $line(fn($a) => $a['f7Forms']), 'start'],
    ];
    foreach ([$R::HH_NOT_DONE, $R::HH_IN_PROGRESS, $R::NOT_LISTED, $R::DUPLICATE, $R::EMPTY_FORM] as $reason) {
        $v = $line(fn($a) => $a['f7ByReason'][$reason] ?? 0);
        if ($v['total'] > 0) $rows[] = [$R::LABELS[$reason], $v, 'minus'];
    }
    $rows[] = ['Moustiquaires évaluées', $line(fn($a) => $a['nets']['assessed']), 'total'];
    $rows[] = ['Moustiquaires distribuées à ces ménages', $line(fn($a) => $a['netsExpectedDone']), 'plain'];
    $rows[] = ['Restent à évaluer', $line(fn($a) => $a['netsExpectedDone'] - $a['nets']['assessed']), 'plain'];
    $toFix  = collect($d['netRows'])->whereIn('reason', [$R::NOT_LISTED, $R::DUPLICATE, $R::EMPTY_FORM]);
@endphp
@if ($s['f7Forms'] > 0)
<section class="card overflow-hidden">
    <div class="px-5 pt-4 pb-2">
        <p class="section-title mb-0.5">Moustiquaires évaluées et distribuées</p>
        <p class="text-xs text-gray-500">Ménages dont le suivi est réalisé. Chaque moustiquaire distribuée à la baseline est comptée une seule fois.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="text-xs text-gray-500 border-b bg-gray-50">
                <th class="py-2 px-5 text-left font-medium"></th>
                @foreach ($arms as $bk => $a)<th class="py-2 px-4 text-right">{!! $armBadge($bk, $a) !!}</th>@endforeach
                <th class="py-2 px-5 text-right font-semibold">Total</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-50">
                @foreach ($rows as [$label, $vals, $kind])
                <tr class="{{ $kind === 'total' ? 'bg-gray-50 font-bold text-gray-900' : 'text-gray-700' }}">
                    <td class="py-2 px-5 {{ $kind === 'minus' ? 'pl-9 text-gray-500' : '' }}">{{ $label }}</td>
                    @foreach ($vals as $k => $v)
                    <td class="py-2 {{ $k === 'total' ? 'px-5' : 'px-4' }} text-right tabular-nums">{{ $kind === 'minus' && $v ? '− ' : '' }}{{ number_format($v, 0, ',', ' ') }}</td>
                    @endforeach
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($toFix->isNotEmpty())
    <details class="border-t border-gray-100">
        <summary class="px-5 py-3 cursor-pointer text-sm font-semibold text-gray-700">Fiches à corriger dans REDCap ({{ $toFix->count() }})</summary>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead><tr class="text-gray-500 border-b bg-gray-50">
                    <th class="py-2 px-5 text-left">Ménage</th><th class="py-2 px-3 text-left">Bras</th><th class="py-2 px-3 text-center">Instance</th>
                    <th class="py-2 px-3 text-left">Code saisi (Q4)</th><th class="py-2 px-3 text-left">Date</th><th class="py-2 px-5 text-left">Problème</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach ($toFix as $r)
                    <tr><td class="py-1.5 px-5 font-mono whitespace-nowrap">{{ $r['hh'] }}</td><td class="py-1.5 px-3 whitespace-nowrap">{{ $r['bras'] }}</td>
                        <td class="py-1.5 px-3 text-center">{{ $r['instance'] }}</td><td class="py-1.5 px-3 font-mono whitespace-nowrap">{{ $r['code'] ?: '—' }}</td>
                        <td class="py-1.5 px-3 whitespace-nowrap">{{ $r['date'] ?: '—' }}</td><td class="py-1.5 px-5">{{ $R::LABELS[$r['reason']] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
    @endif
</section>
@endif
