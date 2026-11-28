{{-- Tableau d'activité par binôme Kobo (Accumulation MII) : $rows, $showDays --}}
@php
    $z = fn($v) => $v ? $v : '<span class="zero">0</span>';
    $rows = collect($rows);
@endphp
<table class="t">
    <thead>
        <tr>
            <th style="width:30%" class="gk">Binôme (Accumulation MII)</th>
            <th class="gk">Visites</th><th class="gk">Entretiens réalisés</th><th class="gk">Refus</th>
            <th class="gk">Absents</th><th class="gk">Introuvables</th>
            @if ($showDays)<th class="gk">Jours</th>@endif
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $r)
        <tr>
            <td class="l"><b>{{ $r['binome'] }}</b></td>
            <td>{!! $z($r['visits']) !!}</td><td>{!! $z($r['realise']) !!}</td><td>{!! $z($r['refus']) !!}</td>
            <td>{!! $z($r['absent']) !!}</td><td>{!! $z($r['introuvable']) !!}</td>
            @if ($showDays)<td>{{ $r['days'] }}</td>@endif
        </tr>
        @empty
        <tr><td colspan="{{ $showDays ? 7 : 6 }}" class="small" style="padding:6px">Aucune soumission Kobo sur la période.</td></tr>
        @endforelse
        @if ($rows->count() > 1)
        <tr class="tot">
            <td class="l">Total</td>
            <td>{{ $rows->sum('visits') }}</td><td>{{ $rows->sum('realise') }}</td><td>{{ $rows->sum('refus') }}</td>
            <td>{{ $rows->sum('absent') }}</td><td>{{ $rows->sum('introuvable') }}</td>
            @if ($showDays)<td></td>@endif
        </tr>
        @endif
    </tbody>
</table>
