{{-- Onglet « Réponses ouvertes » : en-têtes seulement ; le contenu de chaque question est chargé quand on la déplie
     (route accumulation.open-question). La recherche est faite côté serveur (accumulation.open-search). --}}
@php
    $others = collect($openAnswers)->where('isOther', true)->values();
    $mains  = collect($openAnswers)->where('isOther', false)->values();
    $armCol = fn(string $b) => $b === 'PermaNet Dual' ? 'var(--series-1)' : 'var(--series-2)';
    $distinct = fn(array $answers) => collect($answers)
        ->map(fn($a) => trim(preg_replace('/[^a-z0-9]+/', ' ', \App\Services\AccumulationThemes::normalize($a['text']))))->unique()->count();
@endphp
<style>
    details.oa > summary { list-style:none; cursor:pointer; }
    details.oa > summary::-webkit-details-marker { display:none; }
    details.oa > summary .chev { transition:transform .15s; display:inline-block; }
    details.oa[open] > summary .chev { transform:rotate(90deg); }
    .chip { border-radius:9999px; padding:.05rem .5rem; font-size:.65rem; font-weight:700; white-space:nowrap; }
</style>

<section class="card p-4 flex flex-wrap items-center gap-3">
    <input type="search" id="openFilter" placeholder="Rechercher dans les réponses ou un ID ménage…" class="sel w-80" oninput="filterOpen()">
    <select id="openBras" class="sel" onchange="filterOpen()">
        <option value="">Tous les bras</option><option>PermaNet Dual</option><option>Interceptor G2</option>
    </select>
    <select id="openCoh" class="sel" onchange="filterOpen()">
        <option value="">Toutes les cohortes</option><option>Cohorte A</option><option>Cohorte B</option>
    </select>
    <button type="button" class="btn btn-secondary" onclick="toggleAll(true)">Tout déplier</button>
    <button type="button" class="btn btn-secondary" onclick="toggleAll(false)">Tout replier</button>
    <span id="openCount" class="text-xs text-gray-500"></span>
    <a href="{{ route('accumulation.verbatims') }}" class="btn btn-primary ml-auto">⬇ Verbatims (Excel)</a>
</section>

@foreach ([
    ['list' => $others, 'title' => 'Précisions « Autre »',
     'intro' => $others->sum(fn($o) => count($o['answers'])) . ' précision(s) sur ' . $others->count() . ' question(s). Dépliez une question pour voir les réponses (identiques regroupées), puis « ménages » pour voir qui a répondu. Les réponses sans contenu (« RAS », « rien », « non ») sont ignorées.'],
    ['list' => $mains, 'title' => 'Questions ouvertes',
     'intro' => 'Toutes les réponses, question par question : dépliez une question pour charger ses réponses. L\'analyse thématique est présentée dans l\'onglet Résultats.'],
] as $sec)
    @continue($sec['list']->isEmpty())
    <section class="card p-5">
        <h2 class="section-title">{{ $sec['title'] }}</h2>
        <p class="text-xs text-gray-500 mt-2 mb-4">{{ $sec['intro'] }}</p>
        <div class="space-y-2">
        @foreach ($sec['list'] as $oa)
            @php $byArm = collect($oa['answers'])->countBy('bras'); $n = count($oa['answers']); @endphp
            <details class="oa open-block border border-gray-200 rounded-xl" data-name="{{ $oa['name'] }}" data-total="{{ $n }}">
                <summary class="px-4 py-3 flex flex-wrap items-center gap-x-3 gap-y-1 hover:bg-gray-50 rounded-xl">
                    <span class="chev text-gray-400">▶</span>
                    <span class="font-mono text-[11px] text-gray-400">{{ $oa['name'] }}</span>
                    <span class="text-sm font-semibold text-gray-800 flex-1 min-w-[16rem]">{{ $oa['isOther'] ? ($oa['parent'] ?: $oa['label']) : $oa['label'] }}</span>
                    <span class="chip bg-gray-100 text-gray-700"><span class="oa-shown">{{ $n }}</span> réponse(s)</span>
                    @if ($oa['isOther'])<span class="chip bg-gray-100 text-gray-500">{{ $distinct($oa['answers']) }} distincte(s)</span>@endif
                    @foreach (['PermaNet Dual', 'Interceptor G2'] as $arm)
                        @if ($byArm[$arm] ?? 0)<span class="chip text-white" style="background:{{ $armCol($arm) }}">{{ $arm }} {{ $byArm[$arm] }}</span>@endif
                    @endforeach
                </summary>
                <div class="oa-body px-4 pb-4"><p class="text-xs text-gray-400 italic">Chargement…</p></div>
            </details>
        @endforeach
        </div>
    </section>
@endforeach

@if ($others->isEmpty() && $mains->isEmpty())
    <div class="card p-8 text-center text-gray-400">Aucune réponse ouverte pour le moment.</div>
@endif

<script>
(function () {
    const bodyUrl   = @json(route('accumulation.open-question'));
    const searchUrl = @json(route('accumulation.open-search'));
    const blocks    = [...document.querySelectorAll('details.oa')];
    let searchSeq = 0, timer = null;

    const filters = () => ({
        q:    document.getElementById('openFilter').value.trim(),
        bras: document.getElementById('openBras').value,
        coh:  document.getElementById('openCoh').value,
    });
    const filterKey = f => [f.q.toLowerCase(), f.bras, f.coh].join('|');

    // Charge le contenu d'une question (avec les filtres courants) si ce n'est pas déjà fait
    async function load(block, force) {
        const f = filters(), key = filterKey(f);
        if (!force && block.dataset.loaded === key) return;
        block.dataset.loaded = key;
        const body = block.querySelector('.oa-body');
        body.innerHTML = '<p class="text-xs text-gray-400 italic">Chargement…</p>';
        try {
            const res = await fetch(bodyUrl + '?' + new URLSearchParams({name: block.dataset.name, ...f}), {headers: {'X-Requested-With': 'XMLHttpRequest'}});
            if (!res.ok) throw new Error(res.status);
            if (block.dataset.loaded === key) body.innerHTML = await res.text();
        } catch (e) {
            delete block.dataset.loaded;
            body.innerHTML = '<p class="text-xs text-red-600">Erreur de chargement (' + e.message + '). Refermez et rouvrez la question pour réessayer.</p>';
        }
    }

    blocks.forEach(b => b.addEventListener('toggle', () => { if (b.open) load(b); }));

    window.toggleAll = function (open) {
        blocks.forEach(b => { if (b.style.display !== 'none') b.open = open; });
    };

    // Filtres : comptage côté serveur sur toutes les réponses, puis rechargement des questions ouvertes
    window.filterOpen = function () {
        clearTimeout(timer);
        timer = setTimeout(applyFilters, 300);
    };
    async function applyFilters() {
        const f = filters(), filtering = f.q || f.bras || f.coh, seq = ++searchSeq;
        let counts = null;
        if (filtering) {
            try {
                const res = await fetch(searchUrl + '?' + new URLSearchParams(f), {headers: {'Accept': 'application/json'}});
                counts = await res.json();
            } catch (e) { return; }
            if (seq !== searchSeq) return;   // une recherche plus récente est en cours
        }
        let total = 0;
        blocks.forEach(b => {
            const n = counts ? (counts[b.dataset.name] || 0) : +b.dataset.total;
            total += n;
            b.style.display = n ? '' : 'none';
            b.querySelector('.oa-shown').textContent = counts ? n + ' / ' + b.dataset.total : b.dataset.total;
            if (f.q && n) b.open = true;       // recherche texte : déplier les questions qui contiennent un résultat
            if (b.open && n) load(b);           // recharge avec les nouveaux filtres
        });
        document.getElementById('openCount').textContent = filtering ? total + ' réponse(s) correspondante(s)' : '';
    }
})();
</script>
