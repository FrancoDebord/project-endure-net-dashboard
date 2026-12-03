{{-- Analyse thématique des questions ouvertes — $themes : AccumulationThemes::analyse(), $compare : bras|cohorte, $seriesOrder, $pct --}}
@php
    $groupKey = $compare === 'bras' ? 'bras' : 'cohorte';
    $infoKey  = $compare === 'bras' ? 'infoBras' : 'infoCohorte';
@endphp
<section class="card p-5">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-2">
        <div>
            <h2 class="section-title">F. Analyse thématique des questions ouvertes</h2>
            <p class="text-xs text-gray-500 mt-2 max-w-4xl leading-relaxed">
                Les réponses sont codées automatiquement à l'aide d'une grille de thèmes construite à partir de la lecture des réponses.
                Une réponse peut relever de plusieurs thèmes : les pourcentages ne s'additionnent donc pas à 100 %.
                Ils sont calculés sur les <b>réponses informatives</b> ; les réponses vides (« RAS », « non », « rien ») sont exclues.
                Ce codage sert de première lecture : l'analyse de référence reste le codage manuel des verbatims.
            </p>
        </div>
        <a href="{{ route('accumulation.verbatims') }}" class="btn btn-primary" title="Une feuille par question, codage automatique, colonnes vides pour le codage manuel, grille de codage">⬇ Télécharger les verbatims (Excel)</a>
    </div>

    <div class="space-y-6 mt-4">
    @foreach ($themes['coded'] as $q)
        @php $byGroup = collect($q['themes'])->groupBy('group'); @endphp
        <div class="border border-gray-200 rounded-xl p-4">
            <p class="text-[11px] uppercase tracking-wider text-gray-400">{{ $q['section'] }} · {{ $q['name'] }}</p>
            <p class="text-sm font-bold text-gray-800 leading-snug">{{ $q['label'] }}</p>
            <p class="text-[11px] text-gray-500 mt-1 mb-3">
                {{ $q['n'] }} réponse(s) · <b>{{ $q['nInfo'] }} informative(s)</b>
                @if ($q['nonInfo']) · {{ $q['nonInfo'] }} sans contenu (RAS, non, rien…) @endif
                @if ($q['nInfo']) · {{ $q['unclassified'] }} non classée(s) ({{ $pct($q['unclassified'], $q['nInfo']) }} %) @endif
                @foreach ($seriesOrder as $name => $_c) · {{ $name }} : {{ $q[$infoKey][$name] ?? 0 }} @endforeach
            </p>

            @if ($q['nInfo'] === 0)
                <p class="text-xs text-gray-400 italic">Aucune réponse informative.</p>
            @else
            @foreach ($byGroup as $group => $list)
                @if ($group !== '')<p class="text-[11px] font-bold uppercase tracking-wider mt-3 mb-1 {{ $group === 'Avantages' ? 'text-green-700' : 'text-red-700' }}">{{ $group }}</p>@endif
                <table class="w-full text-xs">
                @foreach ($list as $t)
                    @continue($t['count'] === 0)
                    <tr class="align-top border-t border-gray-100">
                        <td class="py-1.5 pr-3 w-2/5">
                            <span class="text-gray-800 font-medium">{{ $t['label'] }}</span>
                            <span class="text-gray-400">· {{ $pct($t['count'], $q['nInfo']) }} % ({{ $t['count'] }})</span>
                            @if ($t['examples'])
                            <details class="mt-1">
                                <summary class="cursor-pointer text-[11px] text-blue-700">Verbatims ({{ count($t['examples']) }})</summary>
                                <ul class="mt-1 space-y-1">
                                    @foreach ($t['examples'] as $ex)
                                        <li class="border-l-2 border-gray-300 pl-2 text-[11px] text-gray-700">« {{ mb_strtolower($ex['text']) }} »
                                            <span class="text-gray-400 font-mono">{{ $ex['hh'] }}</span></li>
                                    @endforeach
                                </ul>
                            </details>
                            @endif
                        </td>
                        <td class="py-1.5">
                            @foreach ($seriesOrder as $name => $col)
                                @php $c = $t[$groupKey][$name] ?? 0; $base = $q[$infoKey][$name] ?? 0; $p = $pct($c, $base); @endphp
                                <div class="bar-row flex items-center gap-2" title="{{ $name }} — {{ $t['label'] }} : {{ $c }} / {{ $base }} ({{ $p }} %)">
                                    <div class="bar-track flex-1"><div class="bar-fill" style="width:{{ $p }}%;background:{{ $col }}"></div></div>
                                    <span class="w-20 text-right tabular-nums text-gray-600">{{ $p }} % <span class="text-gray-400">({{ $c }})</span></span>
                                </div>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
                </table>
            @endforeach
            @endif
        </div>
    @endforeach

    @if (count($themes['others']))
        <details class="border border-gray-200 rounded-xl p-4">
            <summary class="cursor-pointer text-sm font-bold text-gray-800">Précisions « Autre » ({{ collect($themes['others'])->sum('n') }} réponses, {{ count($themes['others']) }} questions)</summary>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mt-3">
                @foreach ($themes['others'] as $o)
                    <div>
                        <p class="text-xs font-semibold text-gray-700">{{ $o['label'] }} <span class="text-gray-400 font-normal">({{ $o['n'] }})</span></p>
                        <ul class="mt-1 space-y-0.5">
                            @foreach ($o['groups'] as $g)
                                <li class="text-[11px] text-gray-600">« {{ mb_strtolower($g['text']) }} »@if ($g['count'] > 1) <b>×{{ $g['count'] }}</b>@endif</li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </details>
    @endif
    </div>
</section>
