{{-- Galerie des photos (observation directe) avec visionneuse — $photos : AccumulationMiiService::photos() --}}
@php
    $avail = collect($photos)->where('available', true)->values();
    $types = collect($photos)->pluck('label')->unique()->values();
@endphp
<section class="card p-5" id="photos">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <div>
            <h2 class="section-title">Photos reçues</h2>
            <p class="text-xs text-gray-500 mt-2">{{ $avail->count() }} photo(s) disponible(s) sur {{ count($photos) }} déclarée(s) prise(s).
                Cliquez sur une photo pour l'agrandir ; ← → pour naviguer, Échap pour fermer.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <select id="phType" class="sel" onchange="phFilter()">
                <option value="">Tous les types</option>
                @foreach ($types as $t)<option>{{ $t }}</option>@endforeach
            </select>
            <select id="phBras" class="sel" onchange="phFilter()">
                <option value="">Tous les bras</option><option>PermaNet Dual</option><option>Interceptor G2</option>
            </select>
            <input id="phSearch" type="search" placeholder="ID ménage…" class="sel w-40" oninput="phFilter()">
        </div>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8 gap-3" id="phGrid">
        @foreach ($photos as $ph)
            <div class="ph-card border rounded-lg overflow-hidden text-[11px] bg-white"
                 data-type="{{ $ph['label'] }}" data-bras="{{ $ph['bras'] }}" data-hh="{{ mb_strtolower($ph['hh']) }}">
                @if ($ph['available'])
                    <button type="button" class="block w-full" onclick="phOpen(this)"
                            data-full="{{ route('accumulation.photo', [$ph['subId'], $ph['field']]) }}"
                            data-caption="{{ $ph['hh'] }} · {{ $ph['label'] }} · {{ $ph['bras'] }} · {{ $ph['date'] }}">
                        <img src="{{ route('accumulation.photo', [$ph['subId'], $ph['field'], 'size' => 'small']) }}" loading="lazy"
                             alt="{{ $ph['label'] }} — {{ $ph['hh'] }}" class="w-full h-32 object-cover bg-gray-100 hover:opacity-90">
                    </button>
                @else
                    <div class="h-32 flex items-center justify-center bg-gray-50 text-gray-400 text-center px-2">Fichier non reçu</div>
                @endif
                <div class="p-1.5"><b class="font-mono">{{ $ph['hh'] }}</b><br><span class="text-gray-500">{{ $ph['label'] }} · {{ $ph['date'] }}</span></div>
            </div>
        @endforeach
    </div>
</section>

{{-- Visionneuse --}}
<div id="phViewer" class="fixed inset-0 z-50 hidden" style="background:rgba(15,23,42,.92)" onclick="if (event.target === this) phClose()">
    <div class="absolute top-0 inset-x-0 flex items-center justify-between px-4 py-3 text-white text-sm">
        <span id="phCaption" class="font-semibold"></span>
        <div class="flex items-center gap-3">
            <span id="phCounter" class="text-white/60 text-xs"></span>
            <a id="phOrig" href="#" target="_blank" class="btn bg-white/15 hover:bg-white/25 border border-white/30">Ouvrir l'original</a>
            <button type="button" onclick="phZoom()" class="btn bg-white/15 hover:bg-white/25 border border-white/30" title="Taille réelle / ajuster">⤢ Zoom</button>
            <button type="button" onclick="phClose()" class="btn bg-white/15 hover:bg-white/25 border border-white/30" title="Fermer (Échap)">✕</button>
        </div>
    </div>
    <button type="button" onclick="phStep(-1)" class="absolute left-3 top-1/2 -translate-y-1/2 text-white text-4xl px-3 py-6 hover:bg-white/10 rounded" title="Précédente (←)">‹</button>
    <button type="button" onclick="phStep(1)" class="absolute right-3 top-1/2 -translate-y-1/2 text-white text-4xl px-3 py-6 hover:bg-white/10 rounded" title="Suivante (→)">›</button>
    <div id="phStage" class="absolute inset-x-16 top-14 bottom-4 flex items-center justify-center overflow-auto">
        <p id="phLoading" class="text-white/60 text-sm absolute">Chargement…</p>
        <img id="phImg" src="" alt="" class="max-w-full max-h-full object-contain shadow-2xl" onload="document.getElementById('phLoading').style.display='none'">
    </div>
</div>

<script>
    (function () {
        let list = [], idx = 0, zoomed = false;
        const viewer = document.getElementById('phViewer'), img = document.getElementById('phImg');

        // Photos visibles (selon les filtres), dans l'ordre de la grille
        const visible = () => [...document.querySelectorAll('#phGrid .ph-card')]
            .filter(c => c.style.display !== 'none').map(c => c.querySelector('button[data-full]')).filter(Boolean);

        function show() {
            const b = list[idx];
            if (!b) return;
            document.getElementById('phLoading').style.display = '';
            img.src = b.dataset.full;
            img.alt = b.dataset.caption;
            document.getElementById('phCaption').textContent = b.dataset.caption;
            document.getElementById('phCounter').textContent = (idx + 1) + ' / ' + list.length;
            document.getElementById('phOrig').href = b.dataset.full;
            setZoom(false);
            // Précharger la suivante
            if (list[idx + 1]) (new Image()).src = list[idx + 1].dataset.full;
        }
        function setZoom(z) {
            zoomed = z;
            img.classList.toggle('max-w-full', !z);
            img.classList.toggle('max-h-full', !z);
            img.style.cursor = z ? 'zoom-out' : 'zoom-in';
        }

        window.phOpen = function (btn) {
            list = visible(); idx = Math.max(0, list.indexOf(btn));
            viewer.classList.remove('hidden'); document.body.style.overflow = 'hidden';
            show();
        };
        window.phClose = function () { viewer.classList.add('hidden'); document.body.style.overflow = ''; img.src = ''; };
        window.phStep  = function (d) { if (!list.length) return; idx = (idx + d + list.length) % list.length; show(); };
        window.phZoom  = function () { setZoom(!zoomed); };
        img.addEventListener('click', () => setZoom(!zoomed));

        document.addEventListener('keydown', e => {
            if (viewer.classList.contains('hidden')) return;
            if (e.key === 'Escape') phClose();
            else if (e.key === 'ArrowLeft') phStep(-1);
            else if (e.key === 'ArrowRight') phStep(1);
        });

        window.phFilter = function () {
            const t = document.getElementById('phType').value, b = document.getElementById('phBras').value,
                  q = document.getElementById('phSearch').value.trim().toLowerCase();
            document.querySelectorAll('#phGrid .ph-card').forEach(c => {
                const ok = (!t || c.dataset.type === t) && (!b || c.dataset.bras === b) && (!q || c.dataset.hh.includes(q));
                c.style.display = ok ? '' : 'none';
            });
        };
    })();
</script>
