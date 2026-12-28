<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $pages[$tab]['label'] }} · {{ $projectInfo['project_title'] ?? 'ENDURE-Net Dashboard' }}</title>

    {{-- PWA --}}
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#C41230">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="ENDURE-Net">
    <link rel="apple-touch-icon" href="/icons/icon.svg">

    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    <style>
        :root {
            --red:      #C41230;
            --red-dark: #8B0D21;
            --red-lite: #FDECED;
            --dark:     #1A1A1A;
        }
        body { background: #F1F5F9; }

        /* Tabs */
        .tab-btn {
            padding: .65rem 1.5rem;
            font-size: .78rem;
            font-weight: 700;
            letter-spacing: .05em;
            text-transform: uppercase;
            border-bottom: 3px solid transparent;
            color: #64748B;
            cursor: pointer;
            transition: color .15s, border-color .15s;
            white-space: nowrap;
        }
        .tab-btn:hover  { color: var(--red); }
        .tab-btn.active { color: var(--red); border-color: var(--red); }
        .tab-panel      { display: none; }
        .tab-panel.active { display: block; }

        /* Cards */
        .card { background: #fff; border-radius: 1rem; box-shadow: 0 2px 12px rgba(0,0,0,.09); }
        .kpi-card { transition: transform .15s, box-shadow .15s; }
        .kpi-card:hover { transform: translateY(-3px); box-shadow: 0 12px 32px rgba(0,0,0,.14); }

        /* Section title */
        .section-title {
            font-size: .80rem;
            font-weight: 800;
            letter-spacing: .07em;
            text-transform: uppercase;
            color: var(--dark);
            border-left: 4px solid var(--red);
            padding-left: .65rem;
            margin-bottom: .9rem;
        }

        /* Progress */
        .prog      { background: #E2E8F0; border-radius: 9999px; height: .55rem; }
        .prog-fill { border-radius: 9999px; height: .55rem; transition: width .5s ease; }

        /* Map */
        #map { height: 380px; border-radius: 1rem; z-index: 0; }
        #map:-webkit-full-screen { height: 100vh !important; border-radius: 0 !important; }
        #map:fullscreen           { height: 100vh !important; border-radius: 0 !important; }

        /* Badges */
        .badge-ok   { background: #DCFCE7; color: #15803D; font-weight: 600; }
        .badge-no   { background: #FEE2E2; color: #991B1B; font-weight: 600; }
        .badge-red  { background: var(--red-lite); color: var(--red); font-weight: 600; }
        .badge-gray { background: #E2E8F0; color: #1E293B; font-weight: 600; }
        .badge-amb  { background: #FEF3C7; color: #92400E; font-weight: 600; }
        .badge-slt  { background: #EEF2FF; color: #3730A3; font-weight: 600; }

        /* Details/summary collapsible */
        details summary { cursor: pointer; user-select: none; list-style: none; }
        details summary::-webkit-details-marker { display: none; }
        details summary .chevron { transition: transform .2s; }
        details[open] summary .chevron { transform: rotate(180deg); }

        /* Table hover */
        .hov-row:hover { background: #FDF4F5; }

        /* Scrollbar */
        ::-webkit-scrollbar { width: 5px; height: 5px; }
        ::-webkit-scrollbar-track { background: #F1F5F9; }
        ::-webkit-scrollbar-thumb { background: #CBD5E1; border-radius: 3px; }

        /* Inner timepoint tabs */
        .suivi-tp-btn {
            padding: .55rem 1.3rem; font-size: .78rem; font-weight: 700;
            letter-spacing: .04em; text-transform: uppercase;
            border-bottom: 2px solid transparent;
            color: #6B7280; cursor: pointer;
            transition: color .15s, border-color .15s;
            white-space: nowrap; background: none;
        }
        .suivi-tp-btn:hover  { color: var(--red); }
        .suivi-tp-btn.active { color: var(--red); border-bottom-color: var(--red); }
        .suivi-tp-panel      { display: none; }
        .suivi-tp-panel.active { display: block; }

        /* Skeleton shimmer */
        @keyframes shimmer {
            0%   { background-position: -800px 0; }
            100% { background-position:  800px 0; }
        }
        .skeleton {
            background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
            background-size: 800px 100%;
            animation: shimmer 1.5s infinite linear;
            border-radius: .5rem;
        }
        /* ── Menu latéral ── */
        .side {
            width: 15rem; flex-shrink: 0; background: #fff; border-right: 1px solid #E2E8F0;
            position: sticky; top: 57px; height: calc(100vh - 57px); overflow-y: auto;
        }
        .side-group { font-size: .66rem; font-weight: 800; letter-spacing: .09em; text-transform: uppercase;
                      color: #94A3B8; padding: 1.1rem 1.25rem .4rem; }
        .side-link {
            display: flex; align-items: center; gap: .6rem; margin: 1px .6rem; padding: .5rem .7rem;
            border-radius: .55rem; font-size: .84rem; font-weight: 600; color: #475569;
            transition: background .12s, color .12s;
        }
        .side-link:hover  { background: #F8FAFC; color: var(--red); }
        .side-link.active { background: var(--red-lite); color: var(--red); box-shadow: inset 3px 0 0 var(--red); }
        .side-link .ico   { width: 1.25rem; text-align: center; flex-shrink: 0; }
        @media (max-width: 1023px) {
            .side { position: fixed; left: 0; z-index: 45; transform: translateX(-100%); transition: transform .2s;
                    box-shadow: 4px 0 24px rgba(0,0,0,.12); }
            body.side-open .side { transform: none; }
            body.side-open .side-backdrop { display: block; }
        }
        .side-backdrop { display: none; position: fixed; inset: 57px 0 0 0; background: rgba(15,23,42,.35); z-index: 44; }
    </style>
    @include('partials.responsive')
</head>
<body class="min-h-screen">

{{-- ══════════════════ HEADER ══════════════════ --}}
<header style="background:linear-gradient(135deg,#8B0D21 0%,#C41230 60%,#D91B35 100%)"
        class="header-fixed text-white shadow-lg sticky top-0 z-50">
    <div class="px-4 lg:px-6 py-3 flex items-center justify-between gap-4" style="min-height:57px">
        <div class="flex items-center gap-3 min-w-0">
            <button type="button" class="lg:hidden p-1.5 rounded-lg hover:bg-white/15" aria-label="Menu"
                    onclick="document.body.classList.toggle('side-open')">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="bg-white rounded-lg p-1.5 flex-shrink-0">
                <img src="/icons/icon.svg" alt="AIRID" class="w-7 h-7">
            </div>
            <div class="min-w-0">
                <h1 class="text-base font-extrabold leading-tight tracking-wide">
                    {{ $projectInfo['project_title'] ?? 'ENDURE-Net Dashboard' }}
                </h1>
                <p class="text-red-200 text-xs mt-0.5">
                    AIRID · REDCap #{{ config('redcap.project_id') }} · District de Dassa-Zoumè
                </p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <span class="hidden md:block text-red-200 text-xs">Actualisé le {{ now()->format('d/m/Y à H:i') }}</span>
            <form method="POST" action="{{ route('cache.clear') }}">
                @csrf
                <button type="submit"
                        class="flex items-center gap-1.5 text-xs bg-white/15 hover:bg-white/25 px-3 py-1.5 rounded-lg border border-white/30 transition font-medium">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    <span class="hidden sm:inline">Actualiser</span>
                </button>
            </form>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                        class="flex items-center gap-1.5 text-xs bg-white/10 hover:bg-white/20 px-3 py-1.5 rounded-lg border border-white/20 transition font-medium">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                    </svg>
                    <span class="hidden sm:inline">Déconnexion</span>
                </button>
            </form>
        </div>
    </div>
</header>

<div class="flex">

{{-- ══════════════════ MENU LATÉRAL ══════════════════ --}}
<aside class="side" aria-label="Navigation">
    <div class="side-group">Tableau de bord</div>
    @foreach ($pages as $key => $p)
        <a href="{{ \App\Http\Controllers\DashboardController::pageUrl($key) }}"
           class="side-link {{ $key === $tab ? 'active' : '' }}" @if ($key === $tab) aria-current="page" @endif>
            <span class="ico">{{ $p['icon'] }}</span>{{ $p['label'] }}
        </a>
    @endforeach

    <div class="side-group">Outils</div>
    @foreach ([
        ['queries',             '📝', 'Queries'],
        ['acceptabilite.index', '👍', 'Acceptabilité'],
        ['ae.selection.index',  '👥', 'Sélection AE'],
        ['cb.selection.index',  '🎲', 'Sélection Cohorte B'],
        ['accumulation.index',  '📦', 'Accumulation MII'],
        ['gps.export',          '📍', 'Export GPS'],
        ['dashboard.flow',      '🔀', 'Diagramme de flux'],
        ['docs',                '📖', 'Documentation'],
    ] as [$route, $icon, $label])
        <a href="{{ route($route) }}" class="side-link"><span class="ico">{{ $icon }}</span>{{ $label }}</a>
    @endforeach
    <div class="h-6"></div>
</aside>
<div class="side-backdrop" onclick="document.body.classList.remove('side-open')"></div>

{{-- ══════════════════ CONTENU : seule la section de la page ══════════════════ --}}
<main class="flex-1 min-w-0">
<div class="max-w-screen-2xl mx-auto px-4 lg:px-6 py-6 lg:py-8">

    @if (session('success'))
        <div class="bg-green-50 border border-green-300 text-green-700 px-4 py-3 rounded-xl text-sm font-medium mb-6">
            ✓ {{ session('success') }}
        </div>
    @endif

    <div id="tab-{{ $tab }}" class="tab-panel active space-y-6">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-5">
            @for ($i = 0; $i < 4; $i++)
            <div class="card p-5 space-y-2">
                <div class="skeleton h-3 w-3/4"></div>
                <div class="skeleton h-10 w-1/2"></div>
            </div>
            @endfor
        </div>
        <div class="card p-6 space-y-4">
            <div class="skeleton h-4 w-1/4"></div>
            <div class="skeleton h-48 w-full"></div>
        </div>
        <div class="card p-6 space-y-4">
            <div class="skeleton h-4 w-1/4"></div>
            <div class="skeleton h-64 w-full"></div>
        </div>
    </div>

</div>

<footer class="text-center text-xs text-gray-400 py-6 mt-2">
    AIRID · ENDURE-Net · REDCap #{{ config('redcap.project_id') }} · Dassa-Zoumè, Bénin
</footer>
</main>
</div>

<script>
const RED  = '#C41230';
const GRAY = '#374151';

// ── Utilitaires partagés par les onglets (tableaux rendus côté navigateur) ──────────────
window.escHtml = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

/** Lit un bloc <script type="application/json" id="…"> (données compactes d'un tableau) */
window.readJsonData = id => { try { return JSON.parse(document.getElementById(id).textContent); } catch (e) { return []; } };

/**
 * Tableau paginé : seules les lignes de la page courante existent dans le DOM.
 * cfg = { table: élément|id, data: [...], row: (r, i) => '<tr>…</tr>', colspan, size, sizes,
 *         countId, unit, compact }
 * Renvoie { filter(pred), rows() } — rows() = lignes filtrées (pour l'export CSV).
 */
window.makePagedTable = function (cfg) {
    const table = typeof cfg.table === 'string' ? document.getElementById(cfg.table) : cfg.table;
    if (!table) return null;
    const tbody = table.querySelector('tbody');
    const sizes = cfg.sizes || [25, 50, 100, 250];
    const st = { page: 1, size: cfg.size || 50, rows: cfg.data };
    const ctrl = document.createElement('div');
    ctrl.className = 'flex items-center justify-between mt-2 px-1 text-xs text-gray-500 flex-wrap gap-2'
        + (cfg.compact ? ' pb-2 px-3' : '');
    ctrl.innerHTML =
        '<label class="flex items-center gap-1.5"><span class="text-gray-400">Lignes&nbsp;:</span>' +
        '<select class="border border-gray-200 rounded px-1.5 py-0.5 text-xs">' +
        sizes.map(s => '<option' + (s === st.size ? ' selected' : '') + '>' + s + '</option>').join('') +
        '</select></label>' +
        '<span class="flex items-center gap-1.5"><span class="pginfo tabular-nums text-gray-400"></span>' +
        '<button type="button" class="pgfirst px-2 py-0.5 border border-gray-200 rounded hover:bg-gray-50" title="Première page">«</button>' +
        '<button type="button" class="pgprev px-2 py-0.5 border border-gray-200 rounded hover:bg-gray-50">‹</button>' +
        '<span class="pgnum tabular-nums text-gray-500"></span>' +
        '<button type="button" class="pgnext px-2 py-0.5 border border-gray-200 rounded hover:bg-gray-50">›</button>' +
        '<button type="button" class="pglast px-2 py-0.5 border border-gray-200 rounded hover:bg-gray-50" title="Dernière page">»</button></span>';
    (table.closest('.overflow-x-auto') || table).insertAdjacentElement('afterend', ctrl);
    const $ = s => ctrl.querySelector(s);
    const maxPage = () => Math.max(1, Math.ceil(st.rows.length / st.size));
    const render = () => {
        const total = st.rows.length, max = maxPage();
        st.page = Math.min(Math.max(1, st.page), max);
        const start = (st.page - 1) * st.size;
        const slice = st.rows.slice(start, start + st.size);
        tbody.innerHTML = slice.length
            ? slice.map((r, i) => cfg.row(r, start + i)).join('')
            : '<tr><td colspan="' + (cfg.colspan || 13) + '" class="py-10 text-center text-gray-400 italic">Aucune donnée</td></tr>';
        $('.pginfo').textContent = total ? (start + 1) + '–' + Math.min(start + st.size, total) + ' / ' + total : '0 / 0';
        $('.pgnum').textContent = st.page + ' / ' + max;
        $('.pgprev').disabled = $('.pgfirst').disabled = st.page <= 1;
        $('.pgnext').disabled = $('.pglast').disabled = st.page >= max;
        // Pas de contrôles si tout tient sur une page
        ctrl.style.display = total <= sizes[0] ? 'none' : '';
        const c = cfg.countId && document.getElementById(cfg.countId);
        if (c) c.textContent = total + ' ' + (cfg.unit || '');
    };
    $('select').onchange = e => { st.size = +e.target.value; st.page = 1; render(); };
    $('.pgfirst').onclick = () => { st.page = 1; render(); };
    $('.pgprev').onclick  = () => { st.page--; render(); };
    $('.pgnext').onclick  = () => { st.page++; render(); };
    $('.pglast').onclick  = () => { st.page = maxPage(); render(); };
    render();
    return {
        filter: pred => { st.rows = cfg.data.filter(pred); st.page = 1; render(); },
        rows: () => st.rows,
    };
};

/** Export CSV (séparateur « ; » et BOM UTF-8 : ouverture directe dans Excel) */
window.downloadCsv = function (filename, header, rows) {
    const cell = v => { const s = String(v ?? ''); return /[";\n\r]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; };
    const csv = [header, ...rows].map(r => r.map(cell).join(';')).join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
    a.download = filename;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
};

// Déplace les nœuds d'un onglet reçu (déjà analysés par DOMParser) sans repasser par innerHTML,
// puis recrée les <script> (ceux issus de DOMParser ne s'exécutent pas).
function injectNodes(dest, src) {
    dest.replaceChildren(...src.childNodes);
    dest.querySelectorAll('script').forEach(old => {
        const s = document.createElement('script');
        [...old.attributes].forEach(a => s.setAttribute(a.name, a.value));
        s.textContent = old.textContent;
        old.replaceWith(s);
    });
}

// ── Chargement de la seule section de cette page ──
const TAB = @json($tab);

// Anciens liens « /#ua », « /#distribution »… → page dédiée
@php $pageUrls = collect($pages)->keys()->mapWithKeys(fn($k) => [$k => \App\Http\Controllers\DashboardController::pageUrl($k)]); @endphp
(function () {
    const urls = @json($pageUrls);
    const h = location.hash.slice(1);
    if (h && urls[h] && h !== TAB) location.replace(urls[h]);
})();

fetch(`/dashboard/section/${TAB}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
    .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
    .then(html => {
        const src  = new DOMParser().parseFromString(html, 'text/html').getElementById('tab-' + TAB);
        const dest = document.getElementById('tab-' + TAB);
        if (src && dest) injectNodes(dest, src);
    })
    .catch(err => {
        document.getElementById('tab-' + TAB).innerHTML =
            '<div class="card p-6 text-sm text-red-700">Impossible de charger cette page (' + escHtml(err.message)
            + '). <a href="" class="underline">Recharger</a></div>';
    });

// PWA
if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(()=>{});
</script>
</body>
</html>
