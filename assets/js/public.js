// ── Contexte de typage ──────────────────────────────────────────────────────
// window.currentSeriesType et window.seriesTypes sont posés par index.php.
function publicSeriesType() {
    return window.currentSeriesType || 'manga';
}

// Badge coloré signalant la collection d'où provient une suggestion.
function appendPublicTypeBadges(container, types) {
    if (!Array.isArray(types)) return;
    types.forEach(type => {
        const def = (window.seriesTypes && window.seriesTypes[type]) || null;
        if (!def) return;
        const badge = document.createElement('span');
        badge.className = 'suggestion-type-badge';
        badge.textContent = def.label;
        badge.style.setProperty('--type-color', def.color);
        container.appendChild(badge);
    });
}

// scripts/public.js

// Construit le texte de la pop-up (data-title) d'un tome, façon admin.
// Formate les dates au format JJ/MM/AAAA si présentes.
function buildVolumeTooltip(volume, isAnime) {
    const lines = [];
    const fmt = (d) => {
        if (!d) return '';
        const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d);
        return m ? `${m[3]}/${m[2]}/${m[1]}` : d;
    };
    // Un épisode ne s'achète pas : ni date d'ajout à la collection, ni collector.
    const added = fmt(volume.added_at);
    if (added && !isAnime) lines.push(`Date d'ajout à la collection : ${added}`);
    if (volume.status === 'terminé') {
        const done = fmt(volume.read_at);
        if (done) lines.push(`Date de ${isAnime ? 'visionnage' : 'lecture'} : ${done}`);
    }
    if (volume.collector && !isAnime) lines.push('Tome collector !');
    if (volume.last) lines.push(`Dernier ${isAnime ? 'épisode' : 'tome'} de la série !`);
    return lines.join('\n');
}

// ─────────────────────────────────────────────────────────────────────────────
// Rendu partagé des séries (cartes et modale de détails)
//
// Ces fonctions étaient auparavant recopiées à l'identique à trois endroits —
// affichage initial, pagination infinie et relance après recherche. Le typage
// des séries en aurait fait trois copies à maintenir en phase : elles sont donc
// factorisées ici, une bonne fois.
// ─────────────────────────────────────────────────────────────────────────────

function publicIsAnime(series) {
    return series && series.type === 'anime';
}

function publicEscape(str) {
    return String(str == null ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// Vignette déjà arbitrée côté serveur (perso → Anilist → défaut).
function publicThumbnail(series) {
    return series.thumbnail || series.image || 'assets/img/logo.png';
}

// Statut de publication (manga) ou de diffusion (animé).
function publicStatusBadge(series) {
    let status = 'en cours';
    if (series.volumes && series.volumes.some(v => v.last)) {
        status = 'terminée';
    } else if (series.status) {
        status = series.status;
    }
    const word = publicIsAnime(series) ? 'diffusion' : 'publication';
    switch (status) {
        case 'terminée':   return { icon: `✅ ${word} terminée`,   cls: 'status-completed' };
        case 'en pause':   return { icon: `⏳ ${word} en pause`,   cls: 'status-paused' };
        case 'abandonnée': return { icon: `⛔ ${word} abandonnée`, cls: 'status-abandoned' };
        default:           return { icon: `▶️ ${word} en cours`,   cls: 'status-in-progress' };
    }
}

// Décompte affiché sous la carte et dans la modale.
function publicSeriesCount(series) {
    const total = series.volumes ? series.volumes.length : 0;
    const done  = series.volumes ? series.volumes.filter(v => v.status === 'terminé').length : 0;
    const p     = (n) => (n > 1 ? 's' : '');

    if (publicIsAnime(series)) {
        return `${total} épisode${p(total)} (${done} vu${p(done)})`;
    }
    if (series.read_elsewhere) {
        return `${done} tome${p(done)} lu${p(done)}`;
    }
    return `${total} tome${p(total)} possédé${p(total)} (${done} lu${p(done)})`;
}

// Badge « éditions physiques » (animés) : commentaires au survol.
function publicEditionsBadgeHtml(series) {
    const editions = series.editions || [];
    if (!editions.length) return '';
    const tip = editions.map(e => '• ' + e).join('\n');
    return `<span class="editions-badge" data-title="${publicEscape(tip)}" aria-label="Éditions physiques">` +
           `<img src="assets/img/physique.png" alt="Éditions physiques" class="editions-logo"></span>`;
}

// Lien vers la fiche Anilist, sur le modèle des badges MangaUpdates et Manga News.
function publicAnilistBadgeHtml(series) {
    if (!series.anilist_url) return '';
    return `<a class="anilist-badge" href="${publicEscape(series.anilist_url)}" target="_blank" rel="noopener" title="Voir la fiche sur Anilist">` +
           `<img src="assets/img/anilogo.png" alt="Anilist" class="anilist-logo"></a>`;
}

function publicSeriesCardClass(series) {
    return 'series-card'
        + (publicIsAnime(series) ? ' series-card--anime' : '')
        + (series.mature ? ' mature' : '')
        + (series.favorite ? ' favorite' : '');
}

// Noms des contributeurs d'un rôle donné, joints par virgule (carte série) —
// équivalent front de series_contributors_names_text() (includes/helpers.php).
function publicContributorsNames(series, role) {
    return (series.contributors || [])
        .filter(c => c && c.role === role && c.name && c.name.trim() !== '')
        .map(c => c.name)
        .join(', ');
}

// Libellé affichable d'un rôle de contributeur — même registre que côté admin
// (assets/js/admin/pagination.js, contributorRoleLabel()), dupliqué ici car
// les deux fronts (public et admin) ne partagent pas de script commun.
function publicContributorRoleLabel(role, roleCustom) {
    if (role === 'autre') return (roleCustom && roleCustom.trim() !== '') ? roleCustom : 'Autre';
    if (!role) return 'rôle non précisé';
    return (window.contributorRoles && window.contributorRoles[role]) || role;
}

// Liste HTML des contributeurs d'une série, groupés en "Nom (Rôle1, Rôle2)",
// chaque nom étant cliquable pour ouvrir sa fiche personnalité EN MODALE, sur
// la page courante — jamais une navigation vers personnalites.php (voir
// openPersonalityModalByName() ci-dessous), pour ne pas interrompre la
// consultation en cours (recherche, filtre, position de scroll…) sur
// index.php/historique.php. Une même personne ayant plusieurs rôles SUR
// CETTE SÉRIE (hors auteur/éditeur, déjà affichés sur leurs propres lignes)
// n'apparaît qu'une seule fois, avec tous ses rôles réunis entre parenthèses
// — jamais une ligne par rôle.
function publicContributorsListHtml(series, excludeRoles = []) {
    const list = (series.contributors || []).filter(c =>
        c && c.name && c.name.trim() !== '' && !excludeRoles.includes(c.role || '')
    );
    if (!list.length) return 'aucun';

    const byName = new Map();
    list.forEach(c => {
        const label = publicContributorRoleLabel(c.role, c.role_custom);
        if (!byName.has(c.name)) byName.set(c.name, []);
        if (!byName.get(c.name).includes(label)) byName.get(c.name).push(label);
    });

    return [...byName.entries()].map(([name, labels]) => {
        return `<a href="#" class="personality-link" data-personality-name="${publicEscape(name)}">${publicEscape(name)}</a> (${publicEscape(labels.join(', '))})`;
    }).join(', ');
}

// ── Fiche « Personnalité » à la volée, sur N'IMPORTE QUELLE page publique ──
//
// Contrairement à personnalites.php (qui reçoit son annuaire complet déjà
// calculé côté serveur, window.personalitiesData), les autres pages
// publiques (index.php, historique.php) n'ont que window.allSeriesData —
// largement suffisant : il contient déjà `contributors` pour chaque série
// manga visible. On y recalcule donc le même agrégat que
// collection_personalities() (includes/helpers.php), mais côté client,
// uniquement pour LE nom demandé (pas toute la collection) : nettement
// moins de travail qu'un annuaire complet, et surtout AUCUNE navigation.
//
// Renvoie null si le nom ne correspond à aucun contributeur actuellement
// visible (série supprimée entre-temps, collection privée, etc.).
function buildPersonalityFromSeriesData(name) {
    const pool = Array.isArray(window.allSeriesData) ? window.allSeriesData : [];
    const roleLabels = [];
    const roleKeys = [];
    const series = [];

    pool.forEach(s => {
        if (s.type === 'anime') return; // périmètre Mangathèque uniquement
        const matches = (s.contributors || []).filter(c => c && c.name === name);
        if (!matches.length) return;

        const labelsForThisSeries = [];
        matches.forEach(c => {
            const label = publicContributorRoleLabel(c.role, c.role_custom);
            const key = c.role || '__none__';
            if (!roleLabels.includes(label)) { roleLabels.push(label); roleKeys.push(key); }
            if (!labelsForThisSeries.includes(label)) labelsForThisSeries.push(label);
        });

        series.push({
            id: s.id,
            name: s.name,
            thumbnail: s.thumbnail,
            volumesCount: (s.volumes || []).length,
            roles: labelsForThisSeries,
        });
    });

    if (!series.length) return null;

    // Vignette représentative : série avec le plus de tomes ; à égalité, la
    // première rencontrée (window.allSeriesData suit le même ordre que
    // load_data() côté serveur, donc la plus ancienne) — même règle que
    // personality_thumbnail() (includes/helpers.php).
    let thumb = series[0];
    series.forEach(s => { if (s.volumesCount > thumb.volumesCount) thumb = s; });

    series.sort((a, b) => a.name.localeCompare(b.name, 'fr', { sensitivity: 'base' }));

    return {
        name,
        thumbnail: thumb.thumbnail,
        role_labels: roleLabels,
        series_count: series.length,
        series: series.map(s => ({ id: s.id, name: s.name, thumbnail: s.thumbnail, roles: s.roles })),
    };
}

// Ouvre la fiche d'un contributeur en modale (#personality-detail-modal) sur
// la page courante, à partir de son seul nom — utilisé par tous les liens
// "Nom (Rôle)" du site (modale de détail série, annuaire personnalites.php).
// Ne fait AUCUNE navigation : reste sur index.php/historique.php/
// personnalites.php, quelle que soit la page d'où le clic est parti.
function openPersonalityModalByName(name) {
    const modal = document.getElementById('personality-detail-modal');
    if (!modal) return; // page sans cette modale dans son HTML (ne devrait pas arriver, voir chaque page publique)

    const p = buildPersonalityFromSeriesData(name);
    if (!p) return; // plus aucune série visible pour ce nom (supprimée, collection privée…)

    document.getElementById('personality-modal-thumb').src = p.thumbnail;
    document.getElementById('personality-modal-name').textContent = p.name;
    document.getElementById('personality-modal-roles').innerHTML = p.role_labels
        .map(label => `<span class="personality-role-badge">${publicEscape(label)}</span>`)
        .join('');
    document.getElementById('personality-modal-count').textContent =
        `${p.series_count} série${p.series_count > 1 ? 's' : ''}`;

    const seriesList = document.getElementById('personality-modal-series');
    seriesList.innerHTML = '';
    p.series.forEach(s => {
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'personality-series-card';
        card.dataset.seriesId = s.id;
        card.innerHTML = `
            <img src="${publicEscape(s.thumbnail)}" alt="" loading="lazy">
            <div>
                <strong>${publicEscape(s.name)}</strong>
                <p>(${publicEscape(s.roles.join(', '))})</p>
            </div>
        `;
        card.addEventListener('click', () => {
            const pool = Array.isArray(window.allSeriesData) ? window.allSeriesData : [];
            const series = pool.find(x => x.id === s.id);
            if (!series || typeof window.fillSeriesDetailModal !== 'function') return;
            window.fillSeriesDetailModal(series);
            window.openModal('series-detail-modal');
        });
        seriesList.appendChild(card);
    });

    window.openModal('personality-detail-modal');
}

// Délégation d'événement globale : tout lien ".personality-link" (modale de
// détail série, cartes de l'annuaire personnalites.php) ouvre la fiche
// contributeur en modale plutôt que de naviguer — un seul écouteur pour
// toute la page, y compris les liens injectés dynamiquement après coup
// (fillSeriesDetailModal() régénère ce HTML à chaque ouverture).
document.addEventListener('click', function (e) {
    const link = e.target.closest('.personality-link');
    if (!link) return;
    e.preventDefault();
    openPersonalityModalByName(link.dataset.personalityName);
});

// Contenu d'une carte. Un animé montre ses studios et son format là où un manga
// montre ses contributeurs (auteur, éditeur en priorité) : ni l'un ni l'autre
// n'a de champ vide.
function publicSeriesCardHtml(series) {
    const identity = publicIsAnime(series)
        ? `<p><strong>Studios :</strong> ${series.studios_text ? publicEscape(series.studios_text) : '<em>inconnus</em>'}</p>
           <p><strong>Catégorie :</strong> ${publicEscape(series.format_label || '')}</p>`
        : `<p><strong>Auteur :</strong> ${publicEscape(publicContributorsNames(series, 'auteur'))}</p>
           <p><strong>Éditeur :</strong> ${publicEscape(publicContributorsNames(series, 'editeur'))}</p>`;

    return `
        <img class="series-image" src="${publicEscape(publicThumbnail(series))}" alt="${publicEscape(series.name)}" loading="lazy">
        <div class="series-info">
            <h2>${publicEscape(series.name)}</h2>
            ${identity}
            <div class="series-stats">${publicSeriesCount(series)}</div>
        </div>
    `;
}

// Remplit la modale de détails d'une série, quel que soit son type.
function fillSeriesDetailModal(series) {
    const isAnime = publicIsAnime(series);
    const show = (id, visible) => {
        const el = document.getElementById(id);
        if (el) el.style.display = visible ? '' : 'none';
    };
    const setText = (id, value) => {
        const el = document.getElementById(id);
        if (el) el.textContent = value;
    };

    document.getElementById('modal-series-title').textContent = series.name;
    document.getElementById('modal-series-image').src = publicThumbnail(series);

    // Lignes propres à chaque collection.
    show('modal-row-author', !isAnime);
    show('modal-row-publisher', !isAnime);
    show('modal-row-contributors', !isAnime);
    show('modal-row-studios', isAnime);

    if (!isAnime) {
        const modalAuthor = document.getElementById('modal-series-author');
        if (modalAuthor) {
            const names = (series.contributors || []).filter(c => c && c.role === 'auteur' && c.name);
            modalAuthor.innerHTML = names.length
                ? names.map(c => `<a href="#" class="personality-link" data-personality-name="${publicEscape(c.name)}">${publicEscape(c.name)}</a>`).join(', ')
                : 'aucun';
        }
        const modalPublisher = document.getElementById('modal-series-publisher');
        if (modalPublisher) {
            const names = (series.contributors || []).filter(c => c && c.role === 'editeur' && c.name);
            modalPublisher.innerHTML = names.length
                ? names.map(c => `<a href="#" class="personality-link" data-personality-name="${publicEscape(c.name)}">${publicEscape(c.name)}</a>`).join(', ')
                : 'aucun';
        }
        const modalOthers = document.getElementById('modal-series-other-contributors');
        if (modalOthers) {
            modalOthers.innerHTML = publicContributorsListHtml(series, ['auteur', 'editeur']);
        }
    }
    setText('modal-series-studios', series.studios_text || 'inconnus');

    // La catégorie d'un animé, c'est son format : le libellé passe au singulier.
    setText('modal-label-categories', isAnime ? 'Catégorie :' : 'Catégories :');
    setText('modal-series-categories', (series.categories || []).filter(c => c && c.trim() !== '').join(', '));

    const genres = (series.genres || []).filter(i => i && i.trim() !== '');
    setText('modal-series-genres', genres.length ? genres.join(', ') : 'aucun');

    document.getElementById('modal-series-stats').innerHTML = publicSeriesCount(series);

    const badge = publicStatusBadge(series);
    // Scission « Liens » (MangaUpdates / Manga News / Anilist / éditions
    // physiques) / « Tags » (statut, mature, notation, revisionnages…),
    // deux rangées successives — cf. .series-badges--links/--tags (_series.css).
    const linksHtml =
        (isAnime ? publicEditionsBadgeHtml(series) : '') +
        (isAnime ? publicAnilistBadgeHtml(series) : '') +
        `${(!isAnime && series.mangaupdates_url) ? `<a class="mu-badge" href="${publicEscape(safeHttpUrl(series.mangaupdates_url))}" target="_blank" rel="noopener" title="Voir sur MangaUpdates"><img src="assets/img/mulogo.png" alt="MangaUpdates" class="mu-logo"></a>` : ''}` +
        `${(!isAnime && series.manganews_url) ? `<a class="manganews-badge" href="${publicEscape(safeHttpUrl(series.manganews_url))}" target="_blank" rel="noopener" title="Voir sur Manga News"><img src="assets/img/mnlogo.png" alt="Manga News" class="manganews-logo"></a>` : ''}`;
    const tagsHtml =
        `${series.mature ? '<span class="mature-badge">🔞 mature</span>' : ''}` +
        `${(!isAnime && series.read_elsewhere) ? '<span class="read-elsewhere-badge">📖 lue ailleurs</span>' : ''}` +
        `<span class="series-status-badge ${badge.cls}">${badge.icon}</span>` +
        ratingBadgeHtml(series) +
        rewatchBadgeHtml(series) +
        reviewBadgeHtml(series);
    document.getElementById('modal-series-badges').innerHTML =
        `<div class="series-badges series-badges--links">${linksHtml}</div>` +
        `<div class="series-badges series-badges--tags">${tagsHtml}</div>`;

    const volumesTitle = document.getElementById('modal-volumes-title');
    if (volumesTitle) volumesTitle.textContent = isAnime ? 'Liste des épisodes :' : 'Liste des tomes :';

    const volumesList = document.getElementById('modal-volumes-list');
    volumesList.innerHTML = '';
    const sorted = series.volumes ? [...series.volumes].sort((a, b) => a.number - b.number) : [];
    sorted.forEach(volume => {
        const li = document.createElement('li');
        li.className = `status-${volume.status.replace(' ', '-')} ${(!isAnime && volume.collector) ? 'volume-collector' : ''} ${volume.last ? 'volume-last' : ''}`;
        li.textContent = volume.number;
        const tip = buildVolumeTooltip(volume, isAnime);
        if (tip) li.setAttribute('data-title', tip);
        volumesList.appendChild(li);
    });

    const modalContent = document.querySelector('#series-detail-modal .modal-content');
    modalContent.classList.toggle('favorite', !!series.favorite);
    // Marque la collection d'origine : le titre suit la couleur de son type,
    // comme sur la carte. La classe est portée par la modale et non par le titre
    // lui-même, pour rester disponible si d'autres éléments doivent en dépendre.
    modalContent.classList.toggle('modal-content--anime', isAnime);

    window.__currentReviewSeries = series;
    setModalReviewBtn(series);
    setModalLicenseBtn(series);
}

let currentSearchTerm = '';
let currentSortBy = 'name';
let currentSortOrder = 'asc';
let currentStatusFilter = '';
let currentStatusMode = 'and';

// Lit l'état du widget de filtre de statuts (cases + mode OU/ET).
function readStatusFilter() {
    const root = document.getElementById('status-filter');
    if (root && typeof root.__sfRead === 'function') {
        return root.__sfRead();
    }
    return { filter: currentStatusFilter || '', mode: currentStatusMode || 'and' };
}

// Construit le fragment d'URL pour le filtre de statuts.
function statusFilterQuery() {
    const st = readStatusFilter();
    currentStatusFilter = st.filter;
    currentStatusMode = st.mode;
    return `&status_filter=${encodeURIComponent(st.filter)}&status_mode=${encodeURIComponent(st.mode)}`;
}

// Lit l'état du widget « Affiner » (catégories + genres, mode OU/ET).
function readRefineFilter() {
    const root = document.getElementById('refine-filter');
    if (root && typeof root.__sfReadRefine === 'function') {
        return root.__sfReadRefine();
    }
    return { categories: '', genres: '', mode: 'and' };
}

// Construit le fragment d'URL pour le filtre « Affiner ».
function refineFilterQuery() {
    const rf = readRefineFilter();
    return `&refine_categories=${encodeURIComponent(rf.categories)}` +
           `&refine_genres=${encodeURIComponent(rf.genres)}` +
           `&refine_mode=${encodeURIComponent(rf.mode)}`;
}

// Met à jour le compteur « Séries visibles : N » à partir de la réponse d'un
// endpoint de pagination (champ `total`, déjà filtré/recherché/trié).
function updateSeriesCount(total) {
    const el = document.getElementById('series-count-value');
    const wrap = document.getElementById('series-count');
    if (!el) return;
    el.textContent = (typeof total === 'number') ? total.toLocaleString('fr-FR') : '—';
    if (wrap && typeof total === 'number') wrap.dataset.count = String(total);
}

// Fonction pour normaliser une chaîne de caractères
function normalizeString(str) {
    return str
        .toLowerCase()
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .replace(/[^a-z0-9\s\-]/g, '');
}

// Fermer toutes les modales actives
function closeAllModals() {
    document.querySelectorAll('.modal.modal-active').forEach(modal => {
        modal.classList.remove('modal-active');
        modal.style.display = 'none';
    });
}

// Ouvrir une modale spécifique
function openModal(modalId) {
    closeAllModals();
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('modal-active');
        modal.style.display = 'flex';
    }
}


// Écouteurs pour les boutons d'ouverture de modale
document.addEventListener('DOMContentLoaded', function() {
    // Bouton Légende (dans le logout-container)
    const openLegendModalButton = document.getElementById('open-legend-modal');
    if (openLegendModalButton) {
        openLegendModalButton.addEventListener('click', function(e) {
            e.preventDefault();
            openModal('legend-modal');
        });
    }

    // Bouton « Qui suis-je ? » (profil de l'administrateur)
    const openProfilModalButton = document.getElementById('open-profil-modal');
    if (openProfilModalButton) {
        openProfilModalButton.addEventListener('click', function(e) {
            e.preventDefault();
            openModal('profil-modal');
        });
    }

    // Boutons de fermeture de modale
    document.querySelectorAll('.close-modal').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            closeAllModals();
        });
    });

    // Fermeture des modales en cliquant à l'extérieur
    window.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal')) {
            closeAllModals();
        }
    });
});

// Gestion des cartes cliquables et autres fonctionnalités existantes
document.querySelectorAll('.series-card').forEach(card => {
    card.addEventListener('click', function() {
        const seriesIndex = this.dataset.seriesIndex;
        const series = seriesData[seriesIndex];

        fillSeriesDetailModal(series);
        openModal('series-detail-modal');
    });
});

// Variables globales pour la pagination
// Le rendu initial (index.php) affiche déjà les $per_page_public premières
// séries côté serveur. Le scroll infini doit reprendre juste après ce lot,
// avec le MÊME per_page — sinon (ancien bug) il repartait de la page 2 avec
// per_page=12, soit les séries 13 à 24, qui étaient déjà affichées : toute la
// collection se retrouvait dupliquée dès qu'elle dépassait 12 séries.
// window.initialPublicPerPage est posé par index.php (valeur de
// $per_page_public) : lire cette valeur plutôt que la dupliquer en dur ici
// évite toute désynchronisation si l'une des deux est modifiée sans l'autre.
const INITIAL_PUBLIC_PER_PAGE = window.initialPublicPerPage || 120;
let currentPage = 1;
let isLoading = false;
// S'il y avait déjà moins de séries que le lot initial au chargement, il n'y a
// rien de plus à charger.
let hasMoreSeries = document.querySelectorAll('#series-list .series-card').length >= INITIAL_PUBLIC_PER_PAGE;

// Écouteurs pour les liens de recherche depuis stats.php
document.addEventListener('DOMContentLoaded', function() {
    const resultLinks = document.querySelectorAll('.result-link');
    resultLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            const searchTerm = this.getAttribute('href').split('search=')[1];
            window.location.href = `index.php?search=${searchTerm}`;
        });
    });
});

// Fonction pour charger les séries paginées via AJAX
function loadMoreSeries() {
    if (isLoading || !hasMoreSeries) return;

    isLoading = true;
    document.getElementById('loading-spinner').classList.add('active');

    // Récupérer les paramètres de recherche actuels
    const urlParams = new URLSearchParams(window.location.search);
    const searchTerm = currentSearchTerm || urlParams.get('search') || '';
    const sortBy = currentSortBy || urlParams.get('sort_by') || 'name';
    const sortOrder = currentSortOrder || urlParams.get('sort_order') || 'asc';

    fetch(`index.php?get_paginated_series=true&page=${currentPage + 1}&per_page=${INITIAL_PUBLIC_PER_PAGE}&type=${encodeURIComponent(publicSeriesType())}&search=${encodeURIComponent(searchTerm)}&sort_by=${sortBy}&sort_order=${sortOrder}` + statusFilterQuery() + refineFilterQuery())
        .then(response => response.json())
        .then(data => {
            if (data.success) updateSeriesCount(data.total);
            if (data.success && data.series && data.series.length > 0) {
                const seriesList = document.getElementById('series-list');
                data.series.forEach((series) => {
                    seriesData.push(series);
                    const seriesIndex = seriesData.length - 1;

                    const seriesCard = document.createElement('div');
                    seriesCard.className = publicSeriesCardClass(series);
                    seriesCard.dataset.seriesIndex = seriesIndex;

                    seriesCard.innerHTML = publicSeriesCardHtml(series);

                    // Écouteur pour la nouvelle carte
                    seriesCard.addEventListener('click', function() {
                        const series = seriesData[this.dataset.seriesIndex];
                        fillSeriesDetailModal(series);
                        openModal('series-detail-modal');
                    });

                    seriesList.appendChild(seriesCard);
                });

                currentPage++;
                hasMoreSeries = data.has_more;
            } else {
                hasMoreSeries = false;
            }
        })
        .catch(error => {
            console.error('Erreur:', error);
        })
        .finally(() => {
            isLoading = false;
            document.getElementById('loading-spinner').classList.remove('active');
        });
}

// Écouteur de scroll pour déclencher le chargement
window.addEventListener('scroll', () => {
    const { scrollTop, scrollHeight, clientHeight } = document.documentElement;
    if (scrollTop + clientHeight >= scrollHeight - 200 && !isLoading && hasMoreSeries) {
        loadMoreSeries();
    }
});

// Réinitialiser la pagination lors d'une nouvelle recherche
document.querySelector('.filters form')?.addEventListener('submit', function(e) {
    e.preventDefault(); // Empêche le rechargement de la page
    currentPage = 1;
    hasMoreSeries = true;
    seriesData = []; // Réinitialise seriesData comme tableau vide

    // Met à jour les paramètres de recherche
    const formData = new FormData(this);
    currentSearchTerm = formData.get('search') || '';
    currentSortBy = formData.get('sort_by') || 'name';
    currentSortOrder = formData.get('sort_order') || 'asc';

    document.getElementById('series-list').innerHTML = '<p>Chargement des résultats...</p>';

    // Charge les résultats via AJAX
    fetch(`index.php?get_paginated_series=true&page=1&per_page=${INITIAL_PUBLIC_PER_PAGE}&type=${encodeURIComponent(publicSeriesType())}&search=${encodeURIComponent(currentSearchTerm)}&sort_by=${currentSortBy}&sort_order=${currentSortOrder}` + statusFilterQuery() + refineFilterQuery())
        .then(response => response.json())
        .then(data => {
            const seriesList = document.getElementById('series-list');
            seriesList.innerHTML = ''; // Vide la liste
            if (data.success) updateSeriesCount(data.total);

            if (data.success && data.series && data.series.length > 0) {
                data.series.forEach((series, index) => {
                    seriesData.push(series);
                    const seriesIndex = seriesData.length - 1;

                    const seriesCard = document.createElement('div');
                    seriesCard.className = publicSeriesCardClass(series);
                    seriesCard.dataset.seriesIndex = seriesIndex;

                    seriesCard.innerHTML = publicSeriesCardHtml(series);

                    // Écouteur pour la nouvelle carte
                    seriesCard.addEventListener('click', function() {
                        const series = seriesData[this.dataset.seriesIndex];
                        fillSeriesDetailModal(series);
                        openModal('series-detail-modal');
                    });

                    seriesList.appendChild(seriesCard);
                });

                currentPage = 1;
                hasMoreSeries = data.has_more;
            } else {
                seriesList.innerHTML = '<p>Aucune série trouvée.</p>';
                hasMoreSeries = false;
            }
        })
        .catch(error => {
            console.error('Erreur:', error);
            document.getElementById('series-list').innerHTML = '<p>Erreur lors du chargement des séries.</p>';
        });
});


// Gestion du menu mobile
document.addEventListener('DOMContentLoaded', function() {
    const mobileMenuButton = document.getElementById('mobile-menu-button');
    const publicMenu = document.getElementById('public-menu');

    if (mobileMenuButton && publicMenu) {
        mobileMenuButton.addEventListener('click', function() {
            publicMenu.classList.toggle('active');
        });

        publicMenu.addEventListener('click', function(e) {
            if (e.target === publicMenu) {
                publicMenu.classList.remove('active');
            }
        });
    }

    // Synchronise l'état JS avec les contrôles / l'URL au chargement.
    (function initPublicFilterState() {
        const urlParams = new URLSearchParams(window.location.search);
        currentSearchTerm = urlParams.get('search') || document.getElementById('search-index')?.value || '';
        currentSortBy = document.getElementById('sort-by')?.value || urlParams.get('sort_by') || 'name';
        currentSortOrder = document.getElementById('sort-order')?.value || urlParams.get('sort_order') || 'asc';
    })();

    // Relance la requête (page 1) via le gestionnaire de soumission du formulaire,
    // qui gère déjà le rendu des cartes.
    function triggerPublicReload() {
        const form = document.querySelector('.filters form');
        if (form) form.dispatchEvent(new Event('submit', { cancelable: true }));
    }

    // Tri et ascendance : application en direct (sans bouton Appliquer).
    document.getElementById('sort-by')?.addEventListener('change', triggerPublicReload);
    document.getElementById('sort-order')?.addEventListener('change', triggerPublicReload);

    // Filtre de statuts / Affiner : application en direct à chaque changement.
    document.getElementById('status-filter')?.addEventListener('statusfilter:change', triggerPublicReload);
    document.getElementById('refine-filter')?.addEventListener('refinefilter:change', triggerPublicReload);
});

// ── Autocomplétion de la barre de recherche publique ──────────────────────
(function setupPublicSearchAutocomplete() {
    const input = document.getElementById('search-index');
    if (!input) return;

    // Créer le conteneur et la liste de suggestions
    const wrapper = document.createElement('div');
    wrapper.className = 'autocomplete-container';
    input.parentNode.insertBefore(wrapper, input);
    wrapper.appendChild(input);

    const suggestionsList = document.createElement('div');
    suggestionsList.className = 'autocomplete-suggestions';
    suggestionsList.style.display = 'none';
    wrapper.appendChild(suggestionsList);

    // Studios et titres alternatifs (animés), contributeurs (mangas — auteur,
    // éditeur et tous les autres rôles réunis) : la barre traverse les deux
    // collections, elle doit pouvoir retrouver un animé par son studio ou par
    // un titre autre que celui affiché sur sa carte, tout comme un manga se
    // retrouve déjà par n'importe lequel de ses contributeurs.
    const fields = ['name', 'contributors', 'categories', 'genres', 'studios', 'alt_titles'];

    // with_types=1 : la barre de recherche traverse les collections et chaque
    // suggestion indique celles où elle apparaît.
    async function fetchSuggestions(term) {
        const normalized = normalizeString(term);
        const promises = fields.map(field =>
            fetch(`index.php?get_suggestions=true&with_types=1&field=${field}&term=${encodeURIComponent(normalized)}`)
                .then(r => r.ok ? r.json() : [])
                .catch(() => [])
        );
        const results = await Promise.all(promises);

        // Une même valeur peut remonter de plusieurs champs pour un même type
        // (ex. "Overlord" trouvé via "name" et "alt_titles" pour l'animé) : on
        // déduplique par (valeur, type). On NE fusionne PAS les types entre eux :
        // "Overlord" manga et "Overlord" animé restent deux entrées distinctes,
        // chacune avec son propre badge, pour qu'on sache précisément laquelle
        // on sélectionne.
        const merged = new Map();
        results.flat().forEach(item => {
            if (!item || typeof item.value !== 'string') return;
            const itemTypes = (item.types && item.types.length) ? item.types : [null];
            itemTypes.forEach(type => {
                const key = item.value + '\u0001' + (type || '');
                if (!merged.has(key)) {
                    merged.set(key, { value: item.value, types: type ? [type] : [] });
                }
            });
        });
        return [...merged.values()];
    }

    // Si la suggestion n'existe que dans l'autre collection, on y bascule ;
    // sinon, recherche classique dans celle qui est affichée.
    function selectSuggestion(item) {
        input.value = item.value;
        suggestionsList.style.display = 'none';
        suggestionsList.querySelectorAll('div').forEach(d => d.classList.remove('autocomplete-active'));

        const types = Array.isArray(item.types) ? item.types : [];
        if (types.length > 0 && !types.includes(publicSeriesType())) {
            const params = new URLSearchParams(window.location.search);
            params.set('type', types[0]);
            params.set('search', item.value);
            params.delete('page');
            window.location.search = params.toString();
            return;
        }

        const form = input.closest('form');
        if (form) form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    }

    input.addEventListener('input', async function() {
        const term = this.value.trim();
        if (term.length < 2) {
            suggestionsList.style.display = 'none';
            return;
        }
        try {
            const suggestions = await fetchSuggestions(term);
            const normalizedTerm = normalizeString(term);
            const filtered = suggestions.filter(item => normalizeString(item.value).includes(normalizedTerm));
            suggestionsList.innerHTML = '';
            if (filtered.length > 0) {
                filtered.forEach(item => {
                    const div = document.createElement('div');
                    div.className = 'autocomplete-suggestion';

                    const label = document.createElement('span');
                    label.className = 'suggestion-label';
                    label.textContent = item.value;
                    div.appendChild(label);

                    appendPublicTypeBadges(div, item.types);

                    div.__suggestion = item;
                    div.addEventListener('click', () => selectSuggestion(item));
                    suggestionsList.appendChild(div);
                });
                suggestionsList.style.display = 'block';
            } else {
                suggestionsList.style.display = 'none';
            }
        } catch (e) {
            console.error('Autocomplete error:', e);
        }
    });

    // Navigation clavier
    input.addEventListener('keydown', function(e) {
        if (suggestionsList.style.display === 'none') return;
        const items = [...suggestionsList.children];
        if (!items.length) return;
        const activeIdx = items.findIndex(d => d.classList.contains('autocomplete-active'));

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            const next = activeIdx < items.length - 1 ? activeIdx + 1 : 0;
            items.forEach(d => d.classList.remove('autocomplete-active'));
            items[next].classList.add('autocomplete-active');
            items[next].scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            const prev = activeIdx > 0 ? activeIdx - 1 : items.length - 1;
            items.forEach(d => d.classList.remove('autocomplete-active'));
            items[prev].classList.add('autocomplete-active');
            items[prev].scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter' && activeIdx >= 0) {
            e.preventDefault();
            selectSuggestion(items[activeIdx].__suggestion || { value: items[activeIdx].textContent, types: [] });
        } else if (e.key === 'Escape') {
            suggestionsList.style.display = 'none';
            items.forEach(d => d.classList.remove('autocomplete-active'));
        }
    });

    // Fermeture au clic extérieur
    document.addEventListener('click', e => {
        if (!wrapper.contains(e.target)) {
            suggestionsList.style.display = 'none';
            suggestionsList.querySelectorAll('div').forEach(d => d.classList.remove('autocomplete-active'));
        }
    });
})();


// ══════════════════════════════════════════════════════════════════════════
// Critiques (côté public)
// Badge "✏️ Critique" dans la modale de détail → ouvre la modale critique.
// Le HTML de la critique est rendu et sanitizé côté serveur (endpoint
// index.php?get_review=…), jamais construit à partir de contenu brut ici.
// ══════════════════════════════════════════════════════════════════════════
function reviewBadgeHtml(series) {
    if (!window.reviewsPublic) return '';
    if (!series || !series.has_review) return '';
    return '<button type="button" class="review-badge" id="open-review-badge">✏️ Critique</button>';
}

// Bouton "Lire la critique" affiché sous la vignette dans la modale de détail.
function setModalReviewBtn(series) {
    const container = document.getElementById('modal-series-review-btn');
    if (!container) return;
    if (window.reviewsPublic && series && series.has_review) {
        container.innerHTML = '<button type="button" class="review-card-btn">✏️ Lire la critique</button>';
    } else {
        container.innerHTML = '';
    }
}

// Bouton "Licence" affiché sous le bouton Critique, dans la modale de détail.
// Visible uniquement si la série appartient à une licence.
function setModalLicenseBtn(series) {
    const container = document.getElementById('modal-series-license-btn');
    if (!container) return;
    if (window.licensesPublic && series && series.has_license) {
        container.innerHTML = '<button type="button" class="license-card-btn">📚 Licence</button>';
    } else {
        container.innerHTML = '';
    }
}

(function () {
    'use strict';

    const reviewModal = document.getElementById('review-detail-modal');
    if (!reviewModal) return;

    function htmlEscape(str) {
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // ── Partage d'une critique ───────────────────────────────────────────────
    // Bouton créé ici plutôt que dans chaque page : la modale critique existe à
    // l'identique sur index, stats, historique et personnalités.
    let sharedSeries = null;
    let shareResetTimer = null;
    const SHARE_LABEL = '🔗 Partager';

    const shareBtn = document.createElement('button');
    shareBtn.type = 'button';
    shareBtn.className = 'button button-ext review-share-btn';
    shareBtn.textContent = SHARE_LABEL;
    shareBtn.setAttribute('aria-live', 'polite');
    reviewModal.querySelector('.review-modal-actions')?.appendChild(shareBtn);

    // Copie dans le presse-papiers. navigator.clipboard n'existe qu'en HTTPS :
    // sans lui, repli sur l'ancienne méthode, puis sur une saisie à copier.
    async function copyLink(url) {
        try {
            await navigator.clipboard.writeText(url);
            return true;
        } catch (err) { /* repli ci-dessous */ }

        const field = document.createElement('textarea');
        field.value = url;
        field.style.position = 'fixed';
        field.style.opacity = '0';
        document.body.appendChild(field);
        field.select();
        let ok = false;
        try { ok = document.execCommand('copy'); } catch (err) { /* ignoré */ }
        field.remove();
        return ok;
    }

    shareBtn.addEventListener('click', async function () {
        if (!sharedSeries) return;
        // Toujours vers l'accueil, seul point d'entrée qui rouvre la critique.
        // Le type est dans le lien : la bonne collection s'affiche dès l'URL.
        const url = new URL('index.php?type=' + encodeURIComponent(sharedSeries.type || 'manga')
            + '&critique=' + encodeURIComponent(sharedSeries.id), window.location.href).href;

        // Sur mobile/tablette, on passe par le menu de partage du système.
        if (navigator.share && window.matchMedia('(pointer: coarse)').matches) {
            try {
                await navigator.share({ title: 'Critique : ' + sharedSeries.name, url: url });
                return;
            } catch (err) {
                if (err.name === 'AbortError') return; // partage annulé
            }
        }

        if (await copyLink(url)) {
            shareBtn.textContent = '✓ Lien copié';
            clearTimeout(shareResetTimer);
            shareResetTimer = setTimeout(() => { shareBtn.textContent = SHARE_LABEL; }, 2000);
        } else {
            window.prompt('Copiez le lien de la critique :', url);
        }
    });

    async function openReviewModal(series) {
        if (!series) return;
        sharedSeries = series;
        clearTimeout(shareResetTimer);
        shareBtn.textContent = SHARE_LABEL;
        // Pré-remplit l'en-tête (titre, vignette). Le sous-titre dépend du type :
        // auteur/éditeur pour un manga, studios pour un animé — même rôle
        // d'affichage, source différente (le champ `author`/`publisher` reste
        // vide côté serveur pour un animé, `studios_text` le remplace).
        document.getElementById('review-modal-title').textContent = series.name || '';
        document.getElementById('review-modal-thumb').src = publicThumbnail(series);
        // Titre rose pour un manga, bleu pour un animé (voir _anime.css).
        reviewModal.querySelector('.modal-content').classList.toggle('modal-content--anime', series.type === 'anime');
        const authorEl    = document.getElementById('review-modal-author');
        const publisherEl = document.getElementById('review-modal-publisher');
        if (series.type === 'anime') {
            authorEl.textContent = series.studios_text ? ('Studios : ' + series.studios_text) : '';
            publisherEl.textContent = '';
        } else {
            const authorNames    = publicContributorsNames(series, 'auteur');
            const publisherNames = publicContributorsNames(series, 'editeur');
            authorEl.textContent = authorNames ? ('Auteur : ' + authorNames) : '';
            publisherEl.textContent = publisherNames ? ('Éditeur : ' + publisherNames) : '';
        }
        const cats = (series.categories && series.categories.length) ? series.categories.join(', ') : '';
        document.getElementById('review-modal-categories').textContent = cats ? ('Catégories : ' + cats) : '';
        const creditReset = document.getElementById('review-modal-credit');
        creditReset.textContent = '';
        creditReset.style.display = 'none';
        const body = document.getElementById('review-modal-body');
        body.innerHTML = '<p class="review-preview-placeholder">Chargement…</p>';

        // Ferme la modale de détail, ouvre la modale critique.
        openModal('review-detail-modal');

        try {
            const res = await fetch('index.php?get_review=1&series_id=' + encodeURIComponent(series.id));
            const data = await res.json();
            if (data.success) {
                body.innerHTML = data.html || '';
                const creditEl = document.getElementById('review-modal-credit');
                if (data.author && data.author.trim() !== '') {
                    creditEl.innerHTML = 'Rédigé par <span class="review-credit-name">' + htmlEscape(data.author) + '</span>';
                    creditEl.style.display = '';
                } else {
                    creditEl.textContent = '';
                    creditEl.style.display = 'none';
                }
            } else {
                body.innerHTML = '<p class="review-preview-placeholder">Critique indisponible.</p>';
            }
        } catch (err) {
            body.innerHTML = '<p class="review-preview-placeholder">Erreur de chargement.</p>';
        }
    }

    // Exposé pour les boutons "Lire la critique" placés sur les cartes.
    window.openSeriesReview = openReviewModal;

    // Arrivée par un lien partagé (index.php?critique=ID) : ouvre directement
    // la critique. La fiche de la série est remplie au passage, pour que
    // « Retour à la série » fonctionne.
    document.addEventListener('DOMContentLoaded', function () {
        const sharedId = new URLSearchParams(window.location.search).get('critique');
        if (!sharedId || !Array.isArray(window.allSeriesData)) return;
        const series = window.allSeriesData.find(s => s.id === sharedId);
        if (!series || !series.has_review) return;
        // Lien sans le bon type (copié avant son ajout) : on recharge sur la
        // bonne collection.
        const type = series.type || 'manga';
        if (window.currentSeriesType && window.currentSeriesType !== type) {
            const url = new URL(window.location.href);
            url.searchParams.set('type', type);
            window.location.replace(url.href);
            return;
        }
        fillSeriesDetailModal(series);
        openReviewModal(series);
    });

    // Clic sur le badge "Critique" (délégué : le badge est recréé à chaque ouverture).
    document.addEventListener('click', function (e) {
        if (e.target.closest('#open-review-badge')) {
            openReviewModal(window.__currentReviewSeries);
        }
    });

    // Clic sur le bouton "Lire la critique" sous la vignette de la modale de détail.
    document.addEventListener('click', function (e) {
        if (e.target.closest('#modal-series-review-btn .review-card-btn')) {
            openReviewModal(window.__currentReviewSeries);
        }
    });

    // Bouton "Retour à la série" : rouvre la modale de détail.
    document.getElementById('review-modal-back')?.addEventListener('click', function () {
        const series = window.__currentReviewSeries;
        if (!series) { closeAllModals(); return; }
        // Ré-ouvre la modale de détail (déjà peuplée juste avant l'ouverture critique).
        openModal('series-detail-modal');
    });

    // Croix de fermeture de la modale critique.
    document.getElementById('close-review-detail-modal')?.addEventListener('click', closeAllModals);

    // Clic à l'extérieur ferme la modale critique.
    window.addEventListener('click', function (e) {
        if (e.target === reviewModal) closeAllModals();
    });
})();


// ══════════════════════════════════════════════════════════════════════════
// Licences (côté public)
// Bouton "📚 Licence" dans la modale de détail → ouvre la modale listant
// toutes les séries de la même licence, dans l'ordre choisi par l'admin.
// Cliquer sur une entrée ferme cette modale et rouvre la modale de détail de
// la série choisie (déjà chargée dans seriesData, aucune requête nécessaire).
// ══════════════════════════════════════════════════════════════════════════
(function () {
    'use strict';

    const licenseModal = document.getElementById('license-detail-public-modal');
    if (!licenseModal) return;

    function htmlEscape(str) {
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    async function openLicenseModal(series) {
        if (!series || !series.license_id) return;

        document.getElementById('license-public-title').textContent = series.license_name || 'Licence';
        const listEl = document.getElementById('license-public-list');
        listEl.innerHTML = '<p class="reviews-empty">Chargement…</p>';

        // Ferme la modale de détail, ouvre la modale licence.
        openModal('license-detail-public-modal');

        try {
            const res = await fetch('index.php?get_license=1&license_id=' + encodeURIComponent(series.license_id));
            const data = await res.json();
            if (!data.success || !data.series || !data.series.length) {
                listEl.innerHTML = '<p class="reviews-empty">Aucune série disponible.</p>';
                return;
            }
            listEl.innerHTML = '';
            data.series.forEach(s => {
                const typeDef = (window.seriesTypes && window.seriesTypes[s.type || 'manga']) || null;
                const typeBadge = typeDef
                    ? `<span class="suggestion-type-badge license-public-row-type-badge" style="--type-color:${typeDef.color}">${htmlEscape(typeDef.label)}</span>`
                    : '';
                const meta = [s.author, s.category].filter(v => v && String(v).trim() !== '').join(' · ');
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'license-public-row';
                btn.dataset.seriesId = s.id;
                btn.innerHTML = `
                    <img class="license-public-row-thumb" src="${htmlEscape(s.image || 'assets/img/logo.png')}" alt="" loading="lazy">
                    <div class="license-public-row-info">
                        <p class="license-public-row-name" style="${typeDef ? `color:${typeDef.color}` : ''}">${htmlEscape(s.name)}${typeBadge}</p>
                        <p class="license-public-row-meta">${htmlEscape(meta)}</p>
                    </div>
                `;
                btn.addEventListener('click', () => openSeriesFromLicense(s.id));
                listEl.appendChild(btn);
            });
        } catch (err) {
            listEl.innerHTML = '<p class="reviews-empty">Erreur de chargement.</p>';
        }
    }

    // Rouvre la modale de détail pour une série de la licence, retrouvée dans
    // seriesData (déjà en mémoire, chargée par index.php).
    function openSeriesFromLicense(seriesId) {
        // window.allSeriesData couvre les deux collections (une licence peut
        // mélanger manga et animé) ; window.seriesData ne couvre que celle
        // actuellement affichée. On préfère la première quand disponible.
        const pool = Array.isArray(window.allSeriesData) ? window.allSeriesData
                   : (Array.isArray(window.seriesData) ? window.seriesData : null);
        if (!pool) return;
        const series = pool.find(s => s.id === seriesId);
        if (!series) return;
        fillSeriesDetailModal(series);
        openModal('series-detail-modal');
    }

    // Clic sur le bouton "Licence" sous la vignette de la modale de détail.
    document.addEventListener('click', function (e) {
        if (e.target.closest('#modal-series-license-btn .license-card-btn')) {
            openLicenseModal(window.__currentReviewSeries);
        }
    });

    // Clic sur une carte « Mise en lumière » (modale profil « Qui suis-je ? ») :
    // ferme la modale profil, ouvre directement la fiche de la série visée.
    // Réutilise le même pool que le retour de licence (window.allSeriesData),
    // qui couvre déjà les deux collections et respecte la même visibilité
    // (privé/mature) que celle appliquée côté serveur pour construire le bloc.
    document.addEventListener('click', function (e) {
        const card = e.target.closest('.profil-highlight-card');
        if (!card) return;
        openSeriesFromLicense(card.dataset.seriesId);
    });

    // Croix de fermeture de la modale licence.
    document.getElementById('close-license-detail-public-modal')?.addEventListener('click', closeAllModals);

    // Clic à l'extérieur ferme la modale licence.
    window.addEventListener('click', function (e) {
        if (e.target === licenseModal) closeAllModals();
    });
})();


// ─────────────────────────────────────────────────────────────────────────────
// Widget générique de filtre à cases à cocher regroupées (bascule OU/ET,
// tout cocher/décocher, panneau dépliant). Partagé par « Statuts » et
// « Affiner ». Comportement par défaut : aucune case cochée, mode ET.
// ─────────────────────────────────────────────────────────────────────────────
function initCheckboxFilterWidget(rootId, baseLabel, eventName, installReader) {
    const root = document.getElementById(rootId);
    if (!root || root.__sfInit) return;
    root.__sfInit = true;

    const panel   = root.querySelector('.status-filter-panel');
    const toggle  = root.querySelector('.status-filter-toggle');
    const modeSel = root.querySelector('.status-filter-mode');
    const toggleAllBtn = root.querySelector('.status-filter-toggle-all');
    const checkboxes = () => Array.from(root.querySelectorAll('.status-filter-cb'));
    const groups = () => Array.from(root.querySelectorAll('.status-filter-group'));

    function mode() { return modeSel && modeSel.value === 'or' ? 'or' : 'and'; }
    root.__sfMode = mode;

    // En mode ET, on interdit plusieurs cases dans une même catégorie multi :
    // dès qu'une case est cochée dans le groupe, les autres sont grisées.
    function applyAndConstraints() {
        const isAnd = mode() === 'and';
        groups().forEach(group => {
            const multi = group.dataset.multi === '1';
            const cbs = Array.from(group.querySelectorAll('.status-filter-cb'));
            const anyChecked = cbs.some(cb => cb.checked);
            cbs.forEach(cb => {
                const disable = isAnd && multi && anyChecked && !cb.checked;
                cb.disabled = disable;
                cb.closest('.status-filter-option')?.classList.toggle('disabled', disable);
            });
        });
    }

    // Le libellé du bouton reflète l'état (nombre de cases cochées).
    function refreshLabel() {
        const label = root.querySelector('.status-filter-label');
        if (!label) return;
        const cbs = checkboxes();
        const checked = cbs.filter(cb => cb.checked).length;
        label.textContent = checked === 0 ? baseLabel : (baseLabel + ' (' + checked + ')');
    }

    // Le bouton "Tout cocher/décocher" reflète l'état courant.
    function refreshToggleAllLabel() {
        if (!toggleAllBtn) return;
        const anyChecked = checkboxes().some(cb => cb.checked);
        toggleAllBtn.textContent = anyChecked ? 'Tout décocher' : 'Tout cocher';
        toggleAllBtn.dataset.state = anyChecked ? 'uncheck' : 'check';
    }

    installReader(root, checkboxes);

    function emitChange() {
        applyAndConstraints();
        refreshLabel();
        refreshToggleAllLabel();
        root.dispatchEvent(new CustomEvent(eventName, { bubbles: true }));
    }

    // Ouverture / fermeture du panneau.
    toggle?.addEventListener('click', function (e) {
        e.stopPropagation();
        const open = panel.hasAttribute('hidden');
        if (open) { panel.removeAttribute('hidden'); toggle.setAttribute('aria-expanded', 'true'); }
        else      { panel.setAttribute('hidden', '');  toggle.setAttribute('aria-expanded', 'false'); }
    });
    document.addEventListener('click', function (e) {
        if (!root.contains(e.target)) {
            panel.setAttribute('hidden', '');
            toggle?.setAttribute('aria-expanded', 'false');
        }
    });
    panel?.addEventListener('click', e => e.stopPropagation());

    // Cases à cocher.
    checkboxes().forEach(cb => cb.addEventListener('change', emitChange));

    // Bascule OU/ET : en repassant en ET, on garde au plus une case par
    // catégorie multi (on décoche les surplus pour éviter un état incohérent).
    modeSel?.addEventListener('change', function () {
        root.dataset.statusMode = mode();
        if (mode() === 'and') {
            groups().forEach(group => {
                if (group.dataset.multi !== '1') return;
                let seen = false;
                Array.from(group.querySelectorAll('.status-filter-cb')).forEach(cb => {
                    if (cb.checked) {
                        if (seen) cb.checked = false;
                        else seen = true;
                    }
                });
            });
        }
        emitChange();
    });

    // Tout cocher / tout décocher.
    toggleAllBtn?.addEventListener('click', function () {
        const cbs = checkboxes();
        const shouldCheck = cbs.some(cb => !cb.checked); // s'il en reste des décochées -> tout cocher
        if (shouldCheck && mode() === 'and') {
            // En mode ET, "tout cocher" n'a pas de sens (une seule par catégorie).
            // On repasse en OU pour cocher réellement tout.
            if (modeSel) { modeSel.value = 'or'; root.dataset.statusMode = 'or'; }
        }
        cbs.forEach(cb => { cb.checked = shouldCheck; cb.disabled = false; cb.closest('.status-filter-option')?.classList.remove('disabled'); });
        emitChange();
    });

    // État initial.
    applyAndConstraints();
    refreshLabel();
    refreshToggleAllLabel();
}

document.addEventListener('DOMContentLoaded', function () {
    // Fournit root.__sfRead() => { filter: "a,b,c", mode: "or"|"and" }
    // et déclenche un événement 'statusfilter:change' quand la sélection change.
    initCheckboxFilterWidget('status-filter', 'Statuts', 'statusfilter:change', function (root, checkboxes) {
        root.__sfRead = function () {
            const cbs = checkboxes();
            const checkedVals = cbs.filter(cb => cb.checked).map(cb => cb.value);
            return { filter: checkedVals.join(','), mode: root.__sfMode() };
        };
    });

    // ── Widget « Affiner » (Catégories / Genres), même mécanique que « Statuts »,
    // se combine toujours en ET avec lui.
    initCheckboxFilterWidget('refine-filter', 'Affiner', 'refinefilter:change', function (root, checkboxes) {
        root.__sfReadRefine = function () {
            const cbs = checkboxes();
            const cats = cbs.filter(cb => cb.checked && cb.dataset.refineField === 'categories').map(cb => cb.value);
            const genres = cbs.filter(cb => cb.checked && cb.dataset.refineField === 'genres').map(cb => cb.value);
            return { categories: cats.join(','), genres: genres.join(','), mode: root.__sfMode() };
        };
    });
});

// N'accepte que des liens http(s) : une URL stockée venue de l'extérieur
// (« javascript:… ») ne doit jamais devenir un lien cliquable exécutable.
function safeHttpUrl(url) {
    const value = String(url ?? '').trim();
    return /^https?:\/\//i.test(value) ? value : '#';
}
