{{-- Contenu d'une question ouverte, chargé à la demande — $oa (réponses déjà filtrées), $total (réponses avant filtre) --}}
@php
    $sentence = fn(string $t) => mb_strtoupper(mb_substr($t = mb_strtolower(trim($t)), 0, 1)) . mb_substr($t, 1);
    $armCol   = fn(string $b) => $b === 'PermaNet Dual' ? 'var(--series-1)' : 'var(--series-2)';
    $n        = count($oa['answers']);
@endphp
<p class="text-[11px] text-gray-400 mb-2">{{ $oa['section'] }}@if ($oa['isOther']) · {{ $oa['label'] }}@endif
    @if ($n !== $total) · <b class="text-gray-600">{{ $n }} réponse(s) correspondante(s) sur {{ $total }}</b>@endif</p>

@if ($n === 0)
    <p class="text-xs text-gray-400 italic">Aucune réponse ne correspond aux filtres.</p>
@elseif ($oa['isOther'])
    {{-- « Autre » : réponses identiques regroupées (sans accents, ponctuation ni espaces superflus) --}}
    @php
        $groups = collect($oa['answers'])
            ->groupBy(fn($a) => trim(preg_replace('/[^a-z0-9]+/', ' ', \App\Services\AccumulationThemes::normalize($a['text']))))
            ->map(fn($g) => ['text' => $g->first()['text'], 'answers' => $g->values()])
            ->sortByDesc(fn($g) => $g['answers']->count())->values();
    @endphp
    <table class="w-full text-xs">
        @foreach ($groups as $g)
            @php $c = $g['answers']->count(); @endphp
            <tr class="align-top border-t border-gray-100">
                <td class="py-2 pr-3">
                    <p class="text-gray-800">« {{ $sentence($g['text']) }} »</p>
                    <details class="mt-1">
                        <summary class="cursor-pointer text-[11px] text-blue-700">{{ $c }} ménage(s)</summary>
                        <ul class="mt-1 space-y-0.5">
                            @foreach ($g['answers'] as $a)
                                <li class="text-[11px] text-gray-500 border-l-4 pl-2" style="border-color:{{ $armCol($a['bras']) }}">
                                    <span class="font-mono text-gray-700">{{ $a['hh'] }}</span> · {{ $a['village'] ?? '' }} · {{ $a['bras'] }} · {{ $a['cohorte'] }} · {{ $a['date'] }} · {{ $a['binome'] }}
                                </li>
                            @endforeach
                        </ul>
                    </details>
                </td>
                <td class="py-2 w-40"><div class="bar-track"><div class="bar-fill" style="width:{{ round($c / $n * 100) }}%;background:#64748B"></div></div></td>
                <td class="py-2 pl-2 w-12 text-right tabular-nums font-bold text-gray-700">{{ $c }}</td>
            </tr>
        @endforeach
    </table>
@else
    <div class="space-y-2">
        @foreach ($oa['answers'] as $a)
            <div class="border-l-4 pl-3 py-1" style="border-color:{{ $armCol($a['bras']) }}">
                <p class="text-sm text-gray-800 whitespace-pre-line">{{ $sentence($a['text']) }}</p>
                <p class="text-[11px] text-gray-400"><span class="font-mono">{{ $a['hh'] }}</span> · {{ $a['village'] ?? '' }} · {{ $a['bras'] }} · {{ $a['cohorte'] }} · {{ $a['date'] }} · {{ $a['binome'] }}</p>
            </div>
        @endforeach
    </div>
@endif
