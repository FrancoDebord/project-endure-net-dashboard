{{--
    Page « Graphiques par question » des suivis A et B : barres verticales (modalités en bas),
    tableau des données sous chaque graphique, copie de l'image et du tableau pour PowerPoint.
    À inclure une fois ; chaque formulaire appelle ensuite QuestionCharts.mount(idConteneur, configuration).
--}}
<script>
window.QuestionCharts = (function () {
    const INK = '#1F2937', MUTED = '#6B7280', GRID = '#E5E7EB', POOLED = '#1757AC';
    const nf  = v => v.toLocaleString('fr-FR');
    const pf  = v => v.toLocaleString('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    const pct = (a, b) => b > 0 ? a / b * 100 : 0;
    const sum = a => a.reduce((s, v) => s + v, 0);

    // Séries d'une vue : clé de bras, « both » (côte à côte) ou « pooled » (deux bras cumulés)
    function series(cfg, q, view) {
        const one = (label, color, counts, n) => ({ label, color, counts, n });
        if (view === 'pooled') {
            const ks = Object.keys(cfg.arms);
            return [one('Deux bras cumulés', POOLED, q.labels.map((_, i) => sum(ks.map(k => q.counts[k][i]))), sum(ks.map(k => q.n[k])))];
        }
        return (view === 'both' ? Object.keys(cfg.arms) : [view])
            .map(k => one(cfg.arms[k].label, cfg.arms[k].color, q.counts[k], q.n[k]));
    }

    // Même échelle pour toutes les vues d'une question : les graphiques restent comparables
    function axisMax(cfg, q) {
        const top = Math.max(0, ...Object.keys(cfg.arms).flatMap(k => q.counts[k].map(c => pct(c, q.n[k]))));
        const step = top <= 20 ? 5 : top <= 50 ? 10 : 20;
        return { step, max: Math.min(100, Math.max(step * 2, Math.ceil(top / step) * step)) };
    }

    function wrap(text, max) {
        const out = [''];
        text.split(' ').forEach(w => {
            const cur = out[out.length - 1];
            if (cur && (cur + ' ' + w).length > max) out.push(w); else out[out.length - 1] = cur ? cur + ' ' + w : w;
        });
        return out;
    }

    const FONT = '"Segoe UI", system-ui, sans-serif';
    const ruler = document.createElement('canvas').getContext('2d');
    const width = (t, f, w = '') => { ruler.font = w + ' ' + f + 'px ' + FONT; return ruler.measureText(t).width; };

    // Pourcentage et effectif au-dessus de chaque barre (à la verticale si la barre est trop étroite)
    const valueLabels = {
        id: 'qcValues',
        afterDatasetsDraw(chart, _, o) {
            const { ctx } = chart, f = o.size;
            ctx.save();
            ctx.fillStyle = INK;
            chart.data.datasets.forEach((ds, di) => chart.getDatasetMeta(di).data.forEach((bar, i) => {
                const p = pf(ds.data[i]) + ' %', n = nf(ds.counts[i]);
                if (o.upright) {
                    ctx.textAlign = 'center'; ctx.textBaseline = 'bottom';
                    ctx.font = f + 'px ' + FONT; ctx.fillText('n = ' + n, bar.x, bar.y - f * .3);
                    ctx.font = '600 ' + f + 'px ' + FONT; ctx.fillText(p, bar.x, bar.y - f * 1.55);
                } else {
                    ctx.save(); ctx.translate(bar.x, bar.y - f * .4); ctx.rotate(-Math.PI / 2);
                    ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
                    ctx.font = '600 ' + f + 'px ' + FONT; ctx.fillText(n + ' (' + p + ')', 0, 0);
                    ctx.restore();
                }
            }));
            ctx.restore();
        }
    };

    /* Disposition pour une largeur donnée : libellés des modalités sur plusieurs lignes,
       à l'horizontale si chaque mot tient sous sa barre, sinon à la verticale. */
    function layout(q, nSeries, w, f) {
        const slot = (w - f * 4) / q.labels.length, room = slot - f * .3;
        const split = (l, max) => {
            const out = [''];
            l.split(' ').forEach(t => {
                const cur = out[out.length - 1], next = cur ? cur + ' ' + t : t;
                if (cur && width(next, f) > max) out.push(t); else out[out.length - 1] = next;
            });
            return out;
        };
        const flat = q.labels.every(l => l.split(' ').every(t => width(t, f) <= room));
        let max = room, lines = q.labels.map(l => split(l, max));
        if (!flat) {
            const allowed = Math.max(1, Math.floor(slot / (f * 1.25)));
            for (max = f * 9; max < f * 40; max += f) {
                lines = q.labels.map(l => split(l, max));
                if (lines.every(x => x.length <= allowed)) break;
            }
        }
        const labelH = flat ? Math.max(...lines.map(x => x.length)) * f * 1.2 : Math.max(...lines.flat().map(t => width(t, f)));
        const upright = slot * .8 / nSeries >= width('100,0 %', f, '600') * 1.05;
        return { flat, lines, labelH, upright, head: upright ? f * 3 : f * 7.5 };
    }

    // k = facteur de taille (1 à l'écran, plus à l'export) ; w = largeur disponible
    function chartConfig(cfg, q, view, k, w) {
        const ss = series(cfg, q, view), f = 11 * k, ax = axisMax(cfg, q), lay = layout(q, ss.length, w, f);
        const font = size => ({ size, family: FONT });
        return {
            type: 'bar',
            data: {
                labels: lay.lines,
                datasets: ss.map(s => ({
                    label: s.label, counts: s.counts, data: s.counts.map(c => pct(c, s.n)), backgroundColor: s.color,
                    borderRadius: 4 * k, borderSkipped: 'start', maxBarThickness: 64 * k,
                    categoryPercentage: .8, barPercentage: ss.length > 1 ? .94 : .8,
                })),
            },
            options: {
                responsive: k === 1, maintainAspectRatio: false, animation: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    qcValues: { size: f, upright: lay.upright },
                    // Bande vide au-dessus du tracé : place des valeurs quand une barre atteint le haut
                    subtitle: { display: true, text: ' ', weight: 500, padding: 0, font: { size: lay.head / 1.2, lineHeight: 1.2 } },
                    legend: { display: ss.length > 1, position: 'top', align: 'start',
                              labels: { boxWidth: f, boxHeight: f, padding: f, color: INK, font: font(f) } },
                    tooltip: { callbacks: {
                        title: it => q.labels[it[0].dataIndex],
                        label: it => ' ' + it.dataset.label + ' : ' + nf(it.dataset.counts[it.dataIndex]) + ' / ' + nf(ss[it.datasetIndex].n) + ' (' + pf(it.parsed.y) + ' %)',
                    } },
                },
                scales: {
                    y: { beginAtZero: true, max: ax.max, grid: { color: GRID, lineWidth: k }, border: { display: false },
                         ticks: { color: MUTED, font: font(f * .9), stepSize: ax.step, callback: v => v + ' %' } },
                    x: { grid: { display: false }, border: { color: '#9CA3AF', width: k },
                         ticks: { color: INK, font: font(f), autoSkip: false, minRotation: lay.flat ? 0 : 90, maxRotation: lay.flat ? 0 : 90 } },
                },
            },
            plugins: [valueLabels],
        };
    }

    const viewName = (cfg, view) => view === 'both' ? Object.values(cfg.arms).map(a => a.label).join(' et ')
        : view === 'pooled' ? 'Deux bras cumulés' : cfg.arms[view].label;
    const nText = (cfg, q, view) => view === 'both'
        ? Object.keys(cfg.arms).map(k => cfg.arms[k].label + ' : n = ' + nf(q.n[k])).join(' · ')
        : 'n = ' + nf(series(cfg, q, view)[0].n);
    const note = q => q.base.charAt(0).toUpperCase() + q.base.slice(1) + (q.multi ? ' · plusieurs réponses possibles' : '');

    // Image 16:9 (1920 × 1080), fond blanc, titre et effectifs inclus : prête pour une diapositive
    function exportCanvas(cfg, q, view) {
        const W = 1920, H = 1080, P = 70, out = document.createElement('canvas');
        out.width = W; out.height = H;
        const c = out.getContext('2d');
        c.fillStyle = '#fff'; c.fillRect(0, 0, W, H);
        c.textBaseline = 'top'; c.fillStyle = INK; c.font = '700 44px "Segoe UI", system-ui, sans-serif';
        let y = 48;
        wrap((q.q ? q.q + ' — ' : '') + q.title, 78).forEach(l => { c.fillText(l, P, y); y += 54; });
        c.fillStyle = MUTED; c.font = '28px "Segoe UI", system-ui, sans-serif'; y += 6;
        c.fillText((view === 'both' ? '' : viewName(cfg, view) + ' · ') + 'Suivi ' + cfg.label + ' · ' + nText(cfg, q, view), P, y); y += 56;
        const h = H - y - 80, cv = document.createElement('canvas'), w = W - 2 * P, nS = view === 'both' ? 2 : 1;
        cv.width = w; cv.height = h;
        // Plus grande taille de texte qui garde les libellés à l'horizontale et au plus le tiers de la hauteur
        const k = [2.4, 2.2, 2, 1.8, 1.6].find(k => { const l = layout(q, nS, w, 11 * k); return l.flat && l.upright && l.labelH < h / 3; }) ?? 1.7;
        const conf = chartConfig(cfg, q, view, k, w);
        conf.options.devicePixelRatio = 1;
        const chart = new Chart(cv, conf);
        c.drawImage(cv, P, y);
        chart.destroy();
        c.fillStyle = MUTED; c.font = '22px "Segoe UI", system-ui, sans-serif';
        c.fillText('ENDURE-Net · ' + cfg.source + ' · ' + note(q), P, H - 56);
        return out;
    }
    const toBlob = cv => new Promise((ok, ko) => cv.toBlob(b => b ? ok(b) : ko(new Error('image')), 'image/png'));

    function flash(btn, text) {
        btn.dataset.txt ??= btn.textContent;
        btn.textContent = text;
        clearTimeout(btn._t);
        btn._t = setTimeout(() => { btn.textContent = btn.dataset.txt; }, 2500);
    }
    async function download(cfg, q, view) {
        const a = document.createElement('a');
        a.href = URL.createObjectURL(await toBlob(exportCanvas(cfg, q, view)));
        a.download = [cfg.source, q.q || q.key, view === 'both' ? 'deux-bras' : view === 'pooled' ? 'cumul' : cfg.arms[view].label, cfg.label]
            .join('_').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^\w.-]+/g, '-') + '.png';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 2000);
    }
    async function copy(cfg, q, view, btn) {
        try {
            if (!navigator.clipboard || !window.ClipboardItem) throw new Error('indisponible');
            // Promesse passée telle quelle : exigé par Safari pour rester dans le geste de l'utilisateur
            await navigator.clipboard.write([new ClipboardItem({ 'image/png': toBlob(exportCanvas(cfg, q, view)) })]);
            flash(btn, '✓ Copié');
        } catch (e) {
            await download(cfg, q, view);
            flash(btn, 'Copie refusée : PNG téléchargé');
        }
    }

    // Données du graphique affiché : en-têtes, lignes et total
    function tableData(cfg, q, view) {
        const ss = series(cfg, q, view), many = ss.length > 1;
        return {
            head: ['Modalité', ...ss.flatMap(s => many ? [s.label + ' (n)', s.label + ' (%)'] : ['n', '%'])],
            rows: q.labels.map((l, i) => [l, ...ss.flatMap(s => [nf(s.counts[i]), pf(pct(s.counts[i], s.n))])]),
            // Plusieurs réponses possibles : la somme des modalités dépasse l'effectif interrogé
            foot: [q.multi ? 'Effectif interrogé' : 'Total', ...ss.flatMap(s => [nf(s.n), q.multi ? '—' : s.n ? pf(100) : '—'])],
        };
    }
    function drawTable(host, cfg, q, view) {
        const d = tableData(cfg, q, view), t = el('table', 'w-full text-xs');
        const row = (cells, tag, cls) => {
            const tr = el('tr', cls);
            cells.forEach((c, i) => {
                const e = el(i ? tag : 'th', 'py-1.5 px-2 ' + (i ? 'text-right tabular-nums' : 'text-left') + (tag === 'td' && !i ? ' font-normal' : ''), c);
                if (e.tagName === 'TH') e.scope = i || tag === 'th' && cls.includes('bg-gray-50') ? 'col' : 'row';
                tr.append(e);
            });
            return tr;
        };
        const h = el('thead'), b = el('tbody', 'divide-y divide-gray-100'), f = el('tfoot');
        const ss = series(cfg, q, view), many = ss.length > 1;
        if (many) {   // Un en-tête par bras, au-dessus de n et %
            const top = el('tr', 'bg-gray-50 text-gray-600');
            top.append(el('td'), ...ss.map(s => { const c = el('th', 'pt-1.5 px-2 text-right', s.label); c.colSpan = 2; c.scope = 'colgroup'; return c; }));
            h.append(top);
        }
        h.append(row(many ? [d.head[0], ...ss.flatMap(() => ['n', '%'])] : d.head, 'th', 'bg-gray-50 text-gray-600 border-b border-gray-200'));
        d.rows.forEach(r => b.append(row(r, 'td', 'text-gray-700')));
        f.append(row(d.foot, 'td', 'font-semibold text-gray-900 border-t border-gray-300'));
        f.querySelector('th').classList.replace('font-normal', 'font-semibold');
        t.append(h, b, f); host.replaceChildren(t);
    }
    // Tableau modifiable une fois collé dans PowerPoint, Word ou Excel
    async function copyTable(cfg, q, view, btn) {
        const d = tableData(cfg, q, view), all = [d.head, ...d.rows, d.foot], x = el('span');
        const esc = v => { x.textContent = v; return x.innerHTML; };
        const html = '<table style="border-collapse:collapse;font-family:Segoe UI,sans-serif;font-size:12pt">' + all.map((r, ri) => {
            const bold = ri === 0 || ri === all.length - 1;
            return '<tr>' + r.map((c, i) => '<td style="border:1px solid #D1D5DB;padding:4px 8px;text-align:' + (i ? 'right' : 'left')
                + (bold ? ';font-weight:bold' : '') + (ri === 0 ? ';background:#F3F4F6' : '') + '">' + esc(c) + '</td>').join('') + '</tr>';
        }).join('') + '</table>';
        const text = all.map(r => r.join('\t')).join('\n');
        try {
            await navigator.clipboard.write([new ClipboardItem({
                'text/html': new Blob([html], { type: 'text/html' }), 'text/plain': new Blob([text], { type: 'text/plain' }) })]);
            flash(btn, '✓ Copié');
        } catch (e) { flash(btn, 'Copie refusée par le navigateur'); }
    }

    const name = q => (q.q ? q.q + ' · ' : '') + q.title;
    const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };

    function panel(cfg, q, views) {
        let view = views[0], chart = null;
        const box = el('div', 'min-w-0 p-4 bg-white'), head = el('div', 'flex flex-wrap items-center gap-x-2 gap-y-1.5 mb-1');
        const armName = el('span', 'text-xs font-bold text-gray-700'), sub = el('p', 'text-[11px] text-gray-500 mb-2');
        const btn = t => { const b = el('button', 'text-[11px] font-semibold px-2 py-1 rounded-md border border-gray-200 text-gray-600 hover:bg-gray-50', t); b.type = 'button'; return b; };
        const plot = el('div'), cv = el('canvas'), table = el('div', 'mt-3 overflow-x-auto');
        plot.style.position = 'relative'; cv.setAttribute('role', 'img'); plot.append(cv);

        head.append(armName);
        if (views.length > 1) {
            const sw = el('span', 'inline-flex rounded-md border border-gray-200 overflow-hidden');
            views.forEach(v => {
                const b = el('button', 'text-[11px] font-semibold px-2 py-1', v === 'both' ? 'Côte à côte' : 'Cumulés');
                b.type = 'button'; b.dataset.view = v; b.onclick = () => { view = v; draw(); };
                sw.append(b);
            });
            head.append(sw); box._sw = sw;
        }
        const tools = el('span', 'ml-auto inline-flex flex-wrap gap-1.5'), bCopy = btn('Copier le graphique'), bPng = btn('PNG'), bTab = btn('Copier le tableau');
        bCopy.title = 'Copier l\'image, puis Ctrl+V dans PowerPoint'; bCopy.setAttribute('aria-live', 'polite');
        bPng.title = 'Télécharger l\'image';
        bTab.title = 'Copier le tableau, puis Ctrl+V dans PowerPoint, Word ou Excel'; bTab.setAttribute('aria-live', 'polite');
        bTab.onclick = () => copyTable(cfg, q, view, bTab);
        bCopy.onclick = () => copy(cfg, q, view, bCopy);
        bPng.onclick = () => download(cfg, q, view);
        tools.append(bCopy, bPng, bTab); head.append(tools);
        box.append(head, sub, plot, table);

        function draw() {
            const ss = series(cfg, q, view), empty = sum(ss.map(s => s.n)) === 0;
            armName.textContent = views.length > 1 ? 'Deux bras' : viewName(cfg, view);
            sub.textContent = nText(cfg, q, view);
            box._sw?.querySelectorAll('button').forEach(b => {
                const on = b.dataset.view === view;
                b.setAttribute('aria-pressed', on);
                b.classList.toggle('bg-gray-800', on); b.classList.toggle('text-white', on); b.classList.toggle('text-gray-600', !on);
            });
            chart?.destroy(); chart = null;
            if (empty) { plot.replaceChildren(el('p', 'text-xs text-gray-400 italic', 'Aucune réponse')); tools.hidden = true; tools.style.display = 'none'; return; }
            const w = box._w = plot.clientWidth, lay = layout(q, ss.length, w, 11);
            plot.style.height = Math.round(Math.max(210 + lay.head + lay.labelH, lay.labelH * 2.2) + (ss.length > 1 ? 34 : 0)) + 'px';
            cv.setAttribute('aria-label', q.title + ' — ' + ss.map(s => s.label + ' : ' + q.labels.map((l, i) => l + ' ' + s.counts[i]).join(', ')).join(' ; '));
            chart = new Chart(cv, chartConfig(cfg, q, view, 1, w));
            drawTable(table, cfg, q, view);
        }
        box._draw = draw;
        return box;
    }

    function mount(id, cfg) {
        const root = document.getElementById(id);
        if (!root || typeof Chart === 'undefined') return;
        const nav = root.querySelector('[data-qc-nav]'), list = root.querySelector('[data-qc-list]');
        const paint = art => {
            if (art._done) return;
            art._done = true; io.unobserve(art);
            art.querySelectorAll('[data-qc-panel]').forEach(p => p._draw());
            art.style.minHeight = '';
        };
        // Dessin à l'approche de l'écran : plus de 60 graphiques par suivi
        const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) paint(e.target); }), { rootMargin: '400px' });

        cfg.questions.forEach(q => {
            const art = el('article', 'border-t border-gray-200'), h = el('div', 'px-5 pt-4 pb-1');
            art.id = id + '-' + q.key; art.style.scrollMarginTop = '80px'; art.style.minHeight = '900px';
            h.append(el('h3', 'text-sm font-semibold text-gray-800', name(q)));
            const miss = sum(Object.values(q.missing));
            h.append(el('p', 'text-[11px] text-gray-500', note(q) + (miss ? ' · ' + nf(miss) + (q.key === 'phi' ? ' non évaluable(s)' : ' sans réponse') : '')));
            const g = el('div', 'grid grid-cols-1 lg:grid-cols-2');
            Object.keys(cfg.arms).map(k => [k]).concat([['both', 'pooled']]).forEach((v, i) => {
                const p = panel(cfg, q, v); p.dataset.qcPanel = '';
                if (i === 2) p.classList.add('lg:col-span-2');
                g.append(p);
            });
            art.append(h, g); list.append(art); io.observe(art);
            nav.append(new Option(name(q), art.id));
        });
        // Dessiner d'abord ce qui précède : la question choisie arrive bien en haut de l'écran
        nav.onchange = () => {
            const target = document.getElementById(nav.value);
            for (const a of list.children) { paint(a); if (a === target) break; }
            target?.scrollIntoView();
        };
        // La disposition des libellés dépend de la largeur
        let t;
        addEventListener('resize', () => { clearTimeout(t); t = setTimeout(() => {
            list.querySelectorAll('[data-qc-panel]').forEach(p => { if (p._w && p._w !== p.clientWidth - 32) p._draw(); });
        }, 200); });
    }
    return { mount, exportCanvas };
})();
</script>
