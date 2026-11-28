{{-- Tableau d'activité par agent (rapport agents suivi 6 mois) : $rows, $totals (nullable), $showDays --}}
@php $z = fn($v) => $v ? $v : '<span class="zero">0</span>'; @endphp
<table class="t">
    <thead>
        <tr>
            <th rowspan="2" style="width:13%">Agent</th>
            <th rowspan="2">Tablette</th>
            <th colspan="5" class="ga">Cohorte A — ménages</th>
            <th colspan="3" class="gb">Cohorte B</th>
            <th rowspan="2">Total ménages</th>
            @if ($showDays)<th rowspan="2">Jours</th><th rowspan="2">Moy. / jour</th>@endif
        </tr>
        <tr>
            <th class="ga">Visités</th><th class="ga">Réalisés</th><th class="ga">Non réal.</th><th class="ga">En cours</th><th class="ga">Moustiq. F7</th>
            <th class="gb">Ménages</th><th class="gb">Moustiq. prélevées</th><th class="gb">Remplacées</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $r)
        <tr>
            <td class="l"><b>{{ $r['agent'] }}</b></td>
            <td class="small">{{ $r['tablets'] ?: '—' }}</td>
            <td>{!! $z($r['aVisited']) !!}</td>
            <td>{!! $z($r['aDone']) !!}</td>
            <td>{!! $z($r['aNotDone']) !!}</td>
            <td>{!! $z($r['aPartial']) !!}</td>
            <td>{!! $z($r['aF7']) !!}</td>
            <td>{!! $z($r['bHh']) !!}</td>
            <td>{!! $z($r['bNets']) !!}</td>
            <td>{!! $z($r['bReplaced']) !!}</td>
            <td><b>{{ $r['hhTotal'] }}</b></td>
            @if ($showDays)<td>{{ $r['days'] }}</td><td>{{ number_format($r['perDay'], 1, ',', ' ') }}</td>@endif
        </tr>
        @empty
        <tr><td colspan="{{ $showDays ? 13 : 11 }}" class="small" style="padding:6px">Aucune saisie REDCap sur la période.</td></tr>
        @endforelse
        @if ($totals && count($rows) > 1)
        <tr class="tot">
            <td class="l">Total</td><td></td>
            <td>{{ $totals['aVisited'] }}</td><td>{{ $totals['aDone'] }}</td><td>{{ $totals['aNotDone'] }}</td>
            <td>{{ $totals['aPartial'] }}</td><td>{{ $totals['aF7'] }}</td>
            <td>{{ $totals['bHh'] }}</td><td>{{ $totals['bNets'] }}</td><td>{{ $totals['bReplaced'] }}</td>
            <td>{{ $totals['hhTotal'] }}</td>
            @if ($showDays)<td></td><td></td>@endif
        </tr>
        @endif
    </tbody>
</table>
