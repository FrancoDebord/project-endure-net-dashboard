{{-- Règles responsive communes à toutes les pages écran (à inclure en fin de <head>).
     Principe : la page ne défile jamais horizontalement ; seuls les tableaux larges
     défilent, à l'intérieur de leur propre conteneur. --}}
<style>
    /* Toutes largeurs : une colonne de grille peut devenir plus étroite que son contenu */
    .grid > * { min-width: 0; }
    canvas, img, select, input, textarea { max-width: 100%; }
    form { max-width: 100%; }
    label:has(> select, > input) { max-width: 100%; }

    /* Tablette et petit écran d'ordinateur : l'en-tête passe à la ligne */
    @media screen and (max-width: 1279px) {
        body > header > div { flex-wrap: wrap; row-gap: .6rem; }
        body > header > div > div { min-width: 0; }
        body > header > div > div:last-child:not(:first-child) { flex-wrap: wrap; gap: .5rem; }
    }

    @media screen and (max-width: 767px) {
        /* En-têtes multi-lignes : ne pas occuper l'écran en permanence */
        body > header:not(.header-fixed) { position: static; }
        body > header > div, main.px-6, body > div.px-6 { padding-left: 1rem; padding-right: 1rem; }

        /* Barre compacte du tableau de bord (hauteur fixe, menu latéral calé dessous) */
        body > header.header-fixed > div { flex-wrap: nowrap; }
        body > header.header-fixed > div > div:last-child { flex-wrap: nowrap; flex-shrink: 0; }
        body > header.header-fixed h1, body > header.header-fixed p {
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }

        /* Rangées de boutons et onglets : retour à la ligne plutôt que coupure */
        .flex:has(> .btn), .flex:has(> form > .btn) { flex-wrap: wrap; }
        nav.card:has(> .tp-tab), .flex:has(> .suivi-tp-btn) { flex-wrap: wrap; overflow-x: visible; }
        .tp-tab { padding: .55rem .6rem; font-size: .75rem; white-space: nowrap; }
        .suivi-tp-btn { padding: .55rem .6rem; font-size: .72rem; }
        .btn { white-space: normal; }

        /* Défilement tactile fluide des tableaux, sans entraîner la page */
        .overflow-x-auto { -webkit-overflow-scrolling: touch; overscroll-behavior-x: contain; }
    }
</style>
