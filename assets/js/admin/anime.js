// ─────────────────────────────────────────────────────────────────────────────
// assets/js/admin/anime.js — Séries animées (admin)
//
// Deux modales et le rendu des cartes de l'Animethèque.
//
// Principe : ce fichier n'invente aucune donnée. Il affiche ce que le serveur
// lui donne et ne renvoie que ce que l'utilisateur a le droit de changer —
// titre choisi, coches, note, vignette, éditions physiques. Tout le reste vient
// d'Anilist et n'est présenté qu'en lecture seule.
// ─────────────────────────────────────────────────────────────────────────────

// Échappement HTML : les titres Anilist contiennent des guillemets, des
// esperluettes et parfois des chevrons. Ils passent tous par ici.
function animeEscape(str) {
    return String(str == null ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// ── Badges communs aux cartes et aux modales ────────────────────────────────

// Statut de DIFFUSION (et non de publication) : mêmes tags que les mangas,
// vocabulaire de l'Animethèque.
function animeStatusBadge(status) {
    switch (status) {
        case 'terminée':   return { icon: '✅ diffusion terminée',   cls: 'status-completed' };
        case 'en pause':   return { icon: '⏳ diffusion en pause',   cls: 'status-paused' };
        case 'abandonnée': return { icon: '⛔ diffusion abandonnée', cls: 'status-abandoned' };
        default:           return { icon: '▶️ diffusion en cours',   cls: 'status-in-progress' };
    }
}

// Badge « éditions physiques » : le détail des commentaires apparaît au survol.
function animeEditionsBadgeHtml(series) {
    const editions = series.editions || [];
    if (!editions.length) return '';
    // editions_detail : mêmes éditions, avec l'emprunteur éventuel.
    const detail = series.editions_detail || editions.map(e => ({ comment: e, borrower: '' }));
    const tip = detail.map(e => '• ' + e.comment + (e.borrower ? ` (🤝 prêtée à ${e.borrower})` : '')).join('\n');
    const loaned = detail.some(e => e.borrower);
    return `<span class="editions-badge" data-title="${animeEscape(tip)}" aria-label="Éditions physiques">` +
           `<img src="assets/img/physique.png" alt="Éditions physiques" class="editions-logo">` +
           (loaned ? '<span class="volume-loan-badge" aria-label="En prêt">🤝</span>' : '') +
           `</span>`;
}

// Lien vers la fiche Anilist, sur le modèle des badges MangaUpdates et Manga News.
function animeAnilistBadgeHtml(series) {
    if (!series.anilist_url) return '';
    return `<a class="anilist-badge" href="${animeEscape(series.anilist_url)}" target="_blank" rel="noopener" title="Voir la fiche sur Anilist">` +
           `<img src="assets/img/anilogo.png" alt="Anilist" class="anilist-logo"></a>`;
}

// ── Carte de série animée (admin) ───────────────────────────────────────────
// Reprend le gabarit des mangas ; les champs sans objet (auteur, éditeur,
// MangaUpdates, Manga News, lue ailleurs, collector) sont simplement absents.
function createAnimeSeriesCard(series) {
    const card = document.createElement('div');
    card.className = 'series-card series-card--anime' + (series.favorite ? ' favorite' : '');
    card.dataset.seriesId = series.id;

    const imageSrc = series.image && series.image !== '' ? series.image : 'assets/img/logo.png';
    const badge = animeStatusBadge(series.status);

    card.innerHTML = `
        <img class="series-image" src="${animeEscape(imageSrc)}" alt="${animeEscape(series.name)}" loading="lazy">
        <div class="series-actions">
            <button class="edit-series-btn" data-series-id="${series.id}">Modifier</button>
            <button class="review-series-btn" data-series-id="${series.id}">${series.has_review ? 'Éditer la critique' : 'Ajouter une critique'}</button>
            <button class="license-series-btn" data-series-id="${series.id}">Licence</button>
            <button class="delete-series-btn" data-series-id="${series.id}">Supprimer</button>
        </div>
        <div class="series-info">
            <h2>${animeEscape(series.name)}</h2>
            <p><strong>Studios :</strong> ${series.studios_text ? animeEscape(series.studios_text) : '<em>inconnus</em>'}</p>
            <p><strong>Catégorie :</strong> ${animeEscape(series.format_label || '')}</p>
            <p><strong>Genres :</strong> ${formatListCollapsed(series.genres)}</p>
            <div class="series-badges series-badges--links">
                ${animeEditionsBadgeHtml(series)}
                ${animeAnilistBadgeHtml(series)}
            </div>
            <div class="series-badges series-badges--tags">
                ${series.mature ? '<span class="mature-badge">🔞 mature</span>' : ''}
                ${series.watching_abandoned ? '<span class="watching-abandoned-badge">📕 visionnage abandonné</span>' : ''}
                <span class="series-status-badge ${badge.cls}" data-anime-status-badge>${badge.icon}</span>
                ${ratingBadgeHtml(series)}
                ${rewatchBadgeHtml(series)}
                ${series.has_review ? '<span class="review-badge">✏️ Critique</span>' : ''}
                <span class="anime-sync-badge" data-anime-sync-badge hidden></span>
            </div>
            <div class="volumes-container" data-series-id="${series.id}" data-loaded="true">${series.volumes_html || ''}</div>
        </div>
    `;
    return card;
}

// ─────────────────────────────────────────────────────────────────────────────
// Synchronisation automatique
//
// Déclenchée une seule fois par visite, via l'endpoint dédié
// get_anime_sync_due_ids (pages/admin.php) qui renvoie la liste des IDs de
// séries dues — indépendamment de ce qui est effectivement chargé/visible
// dans le DOM à cet instant. Ancienne approche : scanner les cartes déjà
// présentes dans #series-list ; problème, sur une collection triée par nom,
// une série due mais loin dans l'alphabet n'était jamais traitée tant que
// l'utilisateur n'avait pas scrollé manuellement jusqu'à elle (le défilement
// infini ne charge les pages suivantes qu'à la demande). L'approche par ID
// traite toutes les séries dues dès le chargement de la page, que leur carte
// soit déjà affichée ou non — si elle apparaît plus tard (scroll), elle sera
// simplement déjà à jour, `sync_due` recalculé côté serveur bloquant alors
// toute re-synchronisation inutile.
//
// La page reste utilisable pendant l'appel : seul un petit badge discret
// apparaît sur la carte concernée SI ELLE EST DÉJÀ AFFICHÉE, remplacé par le
// résultat une fois la réponse reçue. Aucune alerte bloquante, aucun
// rechargement de page.
// ─────────────────────────────────────────────────────────────────────────────

// Délai entre deux appels de synchronisation (file séquentielle ci-dessous) :
// par respect pour l'API Anilist, même si son quota (90 req/min, voir
// includes/anilist.php) laisserait largement la place à des appels en
// parallèle. 1 à 2 secondes aléatoires, pour éviter un rythme parfaitement
// régulier.
function animeSyncDelayMs() {
    return 1000 + Math.floor(Math.random() * 1000);
}

// File d'attente séquentielle : les IDs dus sont empilés ici plutôt que
// synchronisés tous en même temps. animeSyncProcessQueue() les traite un par
// un, avec une pause entre chaque, tant que la file n'est pas vide.
const animeSyncQueue = [];
let animeSyncQueueRunning = false;
let animeSyncStarted = false; // garde-fou : un seul lancement par visite

async function animeSyncProcessQueue() {
    if (animeSyncQueueRunning) return; // déjà en cours, une seule boucle à la fois
    animeSyncQueueRunning = true;

    while (animeSyncQueue.length > 0) {
        const seriesId = animeSyncQueue.shift();
        await animeSyncSeries(seriesId);
        if (animeSyncQueue.length > 0) {
            await new Promise(resolve => setTimeout(resolve, animeSyncDelayMs()));
        }
    }

    animeSyncQueueRunning = false;
}

// ── Bandeau global de progression ───────────────────────────────────────────
// Complète les badges par carte (ci-dessous) d'un état d'ensemble, visible dès
// l'arrivée sur la page sans avoir à repérer une carte en particulier.
// data-due-initial (posé par admin.php) donne le nombre de séries dues au
// chargement ; animeSyncBannerSettled compte les tentatives réellement
// abouties (synced/unchanged/error/skipped).
let animeSyncBannerSettled = 0;
let animeSyncBannerErrors = 0;

function animeSyncBannerEl() {
    return document.getElementById('anime-sync-banner');
}

// Appelée une fois par tentative de synchro effectivement terminée. Met à
// jour le compteur et, une fois le total initial atteint, bascule le
// bandeau en état « terminé » puis l'estompe après quelques secondes — sauf
// s'il reste des échecs à signaler.
function animeSyncBannerNotifySettled(hadError) {
    const banner = animeSyncBannerEl();
    if (!banner) return;

    const total = parseInt(banner.dataset.dueInitial || '0', 10);
    if (!total) return; // bandeau en état "idle" dès le départ : rien à faire

    animeSyncBannerSettled++;
    if (hadError) animeSyncBannerErrors++;

    const countEl = document.getElementById('anime-sync-banner-count');
    if (countEl) countEl.textContent = String(Math.min(animeSyncBannerSettled, total));

    if (animeSyncBannerSettled >= total) {
        const textEl = document.getElementById('anime-sync-banner-text');
        const spinner = document.getElementById('anime-sync-banner-spinner');
        if (spinner) spinner.hidden = true;

        if (animeSyncBannerErrors > 0) {
            banner.className = 'anime-sync-banner anime-sync-banner--error';
            if (textEl) {
                textEl.textContent = animeSyncBannerErrors === 1
                    ? "Actualisation des épisodes terminée — 1 série n'a pas pu être synchronisée."
                    : `Actualisation des épisodes terminée — ${animeSyncBannerErrors} séries n'ont pas pu être synchronisées.`;
            }
            // Un échec reste affiché : pas d'estompage automatique, comme le
            // badge par carte (.anime-sync-badge.is-error) qui reste visible
            // jusqu'à ce que l'utilisateur comprenne qu'il y a un souci.
        } else {
            banner.className = 'anime-sync-banner anime-sync-banner--done';
            if (textEl) textEl.textContent = 'Épisodes à jour — actualisation terminée.';
            setTimeout(() => { banner.hidden = true; }, 5000);
        }
    }
}

function animeSyncBadgeEl(card) {
    return card.querySelector('[data-anime-sync-badge]');
}

function animeSyncSetBadge(card, html, cls) {
    const el = animeSyncBadgeEl(card);
    if (!el) return;
    el.className = 'anime-sync-badge' + (cls ? ' ' + cls : '');
    el.innerHTML = html;
    el.hidden = !html;
}

// Carte actuellement affichée d'une série, ou null. Toujours recherchée au
// moment de s'en servir, jamais conservée d'un bout à l'autre d'un appel
// réseau : entre-temps, la carte a pu apparaître (fin du chargement de la
// liste, défilement) ou être remplacée (tri, filtre, édition).
function animeSyncCard(seriesId) {
    return document.querySelector(`.series-card--anime[data-series-id="${CSS.escape(seriesId)}"]`);
}

// Dernier état connu de chaque série vérifiée pendant cette visite. Une page
// de la liste peut avoir été générée par le serveur AVANT une synchro et
// n'arriver qu'APRÈS : animeSyncFreshest() permet alors à loadMoreSeries()
// (pagination.js) de ne pas afficher cette version périmée.
const animeSyncResults = new Map();

function animeSyncFreshest(series) {
    const known = series ? animeSyncResults.get(series.id) : null;
    return (known && known.anilist_synced_at > (series.anilist_synced_at || 0)) ? known : series;
}

// Applique l'état renvoyé par le serveur : window.seriesData (lu par les
// modales et par les cartes créées ensuite), puis la carte affichée si son
// contenu a changé.
function animeSyncApply(series) {
    animeSyncResults.set(series.id, series);

    if (Array.isArray(window.seriesData)) {
        const idx = window.seriesData.findIndex(s => s && s.id === series.id);
        if (idx !== -1) window.seriesData[idx] = Object.assign({}, window.seriesData[idx], series);
    }

    const card = animeSyncCard(series.id);
    if (!card) return;
    const fresh = createAnimeSeriesCard(series);
    const content = c => c.querySelector('.volumes-container').innerHTML
                       + c.querySelector('[data-anime-status-badge]').textContent;
    if (content(card) !== content(fresh)) card.replaceWith(fresh);
}

async function animeSyncSeries(seriesId) {
    let card = animeSyncCard(seriesId);
    if (card) {
        animeSyncSetBadge(card, '<span class="spinner"></span> Synchronisation…', 'is-loading');
    }

    const banner = animeSyncBannerEl();
    const bannerSpinner = document.getElementById('anime-sync-banner-spinner');
    if (banner && bannerSpinner) bannerSpinner.hidden = false;

    try {
        const response = await fetch('admin.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'sync_anime_series=1&series_id=' + encodeURIComponent(seriesId)
        });
        const result = await response.json();

        // Quel que soit le statut : « inchangée » ou « ignorée » peut aussi
        // vouloir dire « déjà mise à jour depuis un autre onglet ».
        if (result.series) animeSyncApply(result.series);
        card = animeSyncCard(seriesId);

        if (result.status === 'synced') {
            if (card) {
                animeSyncSetBadge(card, '✓ Synchronisée', 'is-done');
                setTimeout(() => {
                    const current = animeSyncCard(seriesId);
                    if (current) animeSyncSetBadge(current, '', '');
                }, 4000);
            }
            animeSyncBannerNotifySettled(false);
        } else if (result.status === 'unchanged') {
            if (card) animeSyncSetBadge(card, '', '');
            animeSyncBannerNotifySettled(false);
        } else if (result.status === 'error') {
            if (card) {
                animeSyncSetBadge(card, '⚠️ Échec de la synchronisation', 'is-error');
                card.querySelector('[data-anime-sync-badge]')?.setAttribute(
                    'data-title', result.message || "Erreur inconnue."
                );
            }
            animeSyncBannerNotifySettled(true);
        } else {
            // 'skipped' : verrou non écoulé, ou série devenue inéligible
            // entre-temps (vérifiés côté serveur, qui reste seul juge
            // malgré la liste due obtenue au chargement). Rien à montrer
            // sur la carte : ce n'est pas un échec, juste rien à faire
            // maintenant — la série sera reprise à une prochaine visite.
            if (card) animeSyncSetBadge(card, '', '');
            animeSyncBannerNotifySettled(false);
        }
    } catch (error) {
        console.error('Erreur de synchronisation Anilist :', error);
        card = animeSyncCard(seriesId);
        if (card) animeSyncSetBadge(card, '⚠️ Échec de la synchronisation', 'is-error');
        animeSyncBannerNotifySettled(true);
    }
}

// Estompe le bandeau après quelques secondes quand il n'y a rien à faire
// (aucune série due au chargement, ou l'endpoint de liste a échoué) — sans
// ça, le message "Épisodes à jour" restait affiché indéfiniment, alors que
// l'état "terminé avec succès" (après une synchro réelle) s'estompait déjà
// automatiquement. Ne s'applique qu'au cas idle : un échec avec erreur
// réelle (animeSyncBannerNotifySettled) reste volontairement affiché.
function animeSyncBannerFadeIdle() {
    const banner = animeSyncBannerEl();
    if (!banner) return;
    setTimeout(() => { banner.hidden = true; }, 5000);
}

// Récupère la liste des séries dues côté serveur (indépendamment de ce qui
// est chargé/visible dans le DOM) et lance la file d'attente séquentielle.
// Appelée une seule fois par chargement de page (voir IIFE plus bas) : la
// pagination infinie et le tri n'ont plus besoin de redéclencher quoi que ce
// soit, la file couvre déjà toutes les séries dues de la visite.
async function animeSyncStart() {
    if (animeSyncStarted) return;
    animeSyncStarted = true;

    if (window.currentSeriesType !== 'anime') return;

    try {
        const response = await fetch('admin.php?get_anime_sync_due_ids=1&type=anime');
        const result = await response.json();
        if (!result.success || !Array.isArray(result.ids) || result.ids.length === 0) {
            animeSyncBannerFadeIdle();
            return;
        }

        result.ids.forEach(id => animeSyncQueue.push(id));
        animeSyncProcessQueue();
    } catch (error) {
        console.error('Erreur lors de la récupération des séries à synchroniser :', error);
        animeSyncBannerFadeIdle();
    }
}

document.addEventListener('DOMContentLoaded', () => animeSyncStart());

// ─────────────────────────────────────────────────────────────────────────────
// Rendu d'un résultat de recherche Anilist (fiche normalisée allégée) — commun
// à la modale d'ajout d'admin.php et au panneau d'ajout animé de la liste
// d'envies (pages/page-wishlist.php). Exposé sur window pour être réutilisé
// tel quel, sans dupliquer le gabarit.
// ─────────────────────────────────────────────────────────────────────────────
// $context vaut 'library' (défaut, vidéothèque — modale d'ajout d'admin.php)
// ou 'wishlist' (panneau d'ajout animé de pages/page-wishlist.php).
//
// En contexte vidéothèque, une série non encore diffusée ne rejoint jamais la
// vidéothèque : elle relève de la liste d'envies, et le résultat est bloqué
// (pas de bouton) pour éviter un clic qui échouerait de toute façon côté
// serveur. En contexte wishlist, c'est l'inverse : « pas encore diffusée » est
// justement le cas d'usage attendu — le bouton reste actif, seule une série
// déjà présente (vidéothèque OU wishlist) bloque réellement l'ajout.
function animeResultHtml(media, context) {
    context = context || 'library';
    const blocked = context === 'wishlist'
        ? !!media.already_present
        : (media.already_present || media.not_yet_released);

    let notice = '';
    if (media.already_present) {
        notice = `<p class="anime-result-notice">Déjà dans la vidéothèque : « ${animeEscape(media.present_as)} »</p>`;
    } else if (media.not_yet_released) {
        notice = context === 'wishlist'
            ? `<p class="anime-result-notice">Pas encore diffusée : elle sera importée le jour de sa diffusion.</p>`
            : `<p class="anime-result-notice">Pas encore diffusée : cette série relève de la liste d'envies.</p>`;
    }

    const meta = [
        media.year ? String(media.year) : '',
        media.format_label || '',
        media.status_label || '',
        media.episodes ? media.episodes + ' épisode' + (media.episodes > 1 ? 's' : '') : ''
    ].filter(Boolean).join(' • ');

    const alt = [media.title_english, media.title_native]
        .filter(t => t && t !== media.title)
        .join(' — ');

    const addLabel = context === 'wishlist' ? 'Sélectionner' : 'Ajouter';

    return `
        <div class="anime-result${blocked ? ' is-blocked' : ''}" data-anilist-id="${media.anilist_id}" data-title="${animeEscape(media.title)}" data-studios-text="${animeEscape(media.studios_text || '')}">
            <img class="anime-result-cover" src="${animeEscape(media.cover || 'assets/img/logo.png')}" alt="" loading="lazy">
            <div class="anime-result-body">
                <p class="anime-result-title">${animeEscape(media.title)}${media.is_adult ? ' <span class="mature-badge">🔞</span>' : ''}</p>
                ${alt ? `<p class="anime-result-alt">${animeEscape(alt)}</p>` : ''}
                <p class="anime-result-meta">${animeEscape(meta)}</p>
                ${media.studios_text ? `<p class="anime-result-meta">${animeEscape(media.studios_text)}</p>` : ''}
                ${notice}
            </div>
            ${blocked ? '' : `<button type="button" class="button anime-result-add">${addLabel}</button>`}
        </div>
    `;
}
window.animeResultHtml = animeResultHtml;

// ─────────────────────────────────────────────────────────────────────────────
// Modale « Ajouter une série animée »
// ─────────────────────────────────────────────────────────────────────────────
(function setupAnimeSearch() {
    const modal        = document.getElementById('add-anime-modal');
    if (!modal) return;

    const input         = document.getElementById('anime-search-input');
    const button        = document.getElementById('anime-search-btn');
    const lookupInput   = document.getElementById('anime-lookup-input');
    const lookupButton  = document.getElementById('anime-lookup-btn');
    const results       = document.getElementById('anime-search-results');
    const feedback      = document.getElementById('anime-search-feedback');

    let searching = false;
    let importing = false;

    function setFeedback(text, kind) {
        feedback.textContent = text || '';
        feedback.className = 'anime-search-feedback' + (kind ? ' is-' + kind : '');
    }

    async function runSearch() {
        const term = (input.value || '').trim();
        if (term === '' || searching) return;

        searching = true;
        results.innerHTML = '';
        setFeedback('Interrogation d\u2019Anilist…', 'loading');

        try {
            const response = await fetch('admin.php?anilist_search=1&q=' + encodeURIComponent(term));
            const data = await response.json();

            if (!data.success) {
                setFeedback(data.message || 'La recherche a échoué.', 'error');
                return;
            }
            if (!data.results.length) {
                setFeedback('Aucune série animée ne correspond à cette recherche.', 'error');
                return;
            }
            setFeedback('');
            results.innerHTML = data.results.map(m => animeResultHtml(m)).join('');
        } catch (error) {
            console.error('Erreur:', error);
            setFeedback('Anilist est injoignable pour le moment.', 'error');
        } finally {
            searching = false;
        }
    }

    // Recherche par identifiant Anilist direct : même feedback, même liste de
    // résultats (un seul ici), même bouton « Ajouter ».
    async function runLookup() {
        const raw = (lookupInput.value || '').trim();
        const id  = parseInt(raw, 10);
        if (!raw || !Number.isInteger(id) || id <= 0 || searching) {
            if (raw) setFeedback("L'identifiant Anilist doit être un nombre entier positif.", 'error');
            return;
        }

        searching = true;
        results.innerHTML = '';
        setFeedback('Interrogation d\u2019Anilist…', 'loading');

        try {
            const response = await fetch('admin.php?anilist_lookup=1&id=' + encodeURIComponent(id));
            const data = await response.json();

            if (!data.success || !data.results.length) {
                setFeedback(data.message || 'Aucune série ne correspond à cet identifiant.', 'error');
                return;
            }
            setFeedback('');
            results.innerHTML = data.results.map(m => animeResultHtml(m)).join('');
        } catch (error) {
            console.error('Erreur:', error);
            setFeedback('Anilist est injoignable pour le moment.', 'error');
        } finally {
            searching = false;
        }
    }

    button?.addEventListener('click', runSearch);
    input?.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            runSearch();
        }
    });

    lookupButton?.addEventListener('click', runLookup);
    lookupInput?.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            runLookup();
        }
    });

    // Import : seul l'identifiant part au serveur, qui recharge la fiche depuis
    // Anilist. Rien de ce qui est affiché ici ne sert de source.
    results?.addEventListener('click', async function (e) {
        const addBtn = e.target.closest('.anime-result-add');
        if (!addBtn || importing) return;

        const row = addBtn.closest('.anime-result');
        const anilistId = row?.dataset.anilistId;
        if (!anilistId) return;

        importing = true;
        addBtn.disabled = true;
        addBtn.textContent = 'Import en cours…';

        try {
            const response = await fetch('admin.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'add_anime_series=1&anilist_id=' + encodeURIComponent(anilistId)
            });
            const data = await response.json();

            if (data.success) {
                // On bascule sur l'Animethèque : la série vient d'y arriver.
                window.location.href = 'admin.php?type=anime';
                return;
            }
            setFeedback(data.message || "L'import a échoué.", 'error');
        } catch (error) {
            console.error('Erreur:', error);
            setFeedback("L'import a échoué : le serveur n'a pas répondu.", 'error');
        } finally {
            importing = false;
            addBtn.disabled = false;
            addBtn.textContent = 'Ajouter';
        }
    });

    // Réinitialisation à chaque ouverture : une campagne de recherche ne doit
    // pas rouvrir sur les résultats de la précédente.
    document.getElementById('open-add-anime-modal')?.addEventListener('click', function () {
        input.value = '';
        if (lookupInput) lookupInput.value = '';
        results.innerHTML = '';
        setFeedback('');
        modal.classList.add('modal-active');
        setTimeout(() => input.focus(), 50);
    });
})();

// ─────────────────────────────────────────────────────────────────────────────
// Modale « Modifier la série animée »
// ─────────────────────────────────────────────────────────────────────────────
(function setupAnimeEdit() {
    const modal = document.getElementById('edit-anime-modal');
    if (!modal) return;

    const editionsBox   = document.getElementById('edit-anime-editions');
    const editionsCheck = document.getElementById('edit-anime-has-editions');

    function toggleEditions() {
        if (!editionsBox || !editionsCheck) return;
        editionsBox.hidden = !editionsCheck.checked;
    }
    editionsCheck?.addEventListener('change', toggleEditions);

    function fill(series) {
        document.getElementById('edit-anime-id').value = series.id;

        // Titre : uniquement par sélection parmi les titres connus d'Anilist.
        const titleSelect = document.getElementById('edit-anime-name');
        titleSelect.innerHTML = '';
        (series.alt_titles || [series.name]).forEach(title => {
            const option = document.createElement('option');
            option.value = title;
            option.textContent = title;
            option.selected = (title === series.name);
            titleSelect.appendChild(option);
        });

        // Données Anilist, en lecture seule.
        const genres = (series.genres || []).filter(g => g && g.trim() !== '');
        document.getElementById('edit-anime-studios').textContent = series.studios_text || 'inconnus';
        document.getElementById('edit-anime-format').textContent  = series.format_label || '—';
        document.getElementById('edit-anime-genres').textContent  = genres.length ? genres.join(', ') : 'aucun';
        document.getElementById('edit-anime-status').textContent  = animeStatusBadge(series.status).icon;

        const link = document.getElementById('edit-anime-link');
        if (series.anilist_url) {
            link.href = series.anilist_url;
            link.textContent = 'Ouvrir la fiche ↗';
            link.style.display = '';
        } else {
            link.removeAttribute('href');
            link.textContent = '—';
        }

        // Coches et note.
        document.getElementById('edit-anime-mature').checked   = !!series.mature;
        document.getElementById('edit-anime-favorite').checked  = !!series.favorite;
        document.getElementById('edit-anime-watching-abandoned').checked = !!series.watching_abandoned;
        document.getElementById('edit-anime-rating').value = series.rating || '';
        document.getElementById('edit-anime-rewatch-count').value = series.rewatch_count || 0;

        // Éditions physiques.
        // L'identifiant accompagne chaque champ : une édition renommée reste la
        // même, et conserve donc son prêt éventuel.
        const editions = series.editions_detail || [];
        editionsCheck.checked = editions.length > 0;
        const inputs = editionsBox.querySelectorAll('.anime-edition-input');
        inputs.forEach((field, i) => { field.value = editions[i]?.comment || ''; });
        editionsBox.querySelectorAll('.anime-edition-id').forEach((field, i) => { field.value = editions[i]?.id || ''; });
        toggleEditions();

        // Vignette : la case de suppression ne concerne QUE la vignette
        // personnalisée. Celle d'Anilist n'est jamais effaçable à la main —
        // proposer de la supprimer laisserait croire qu'on peut le faire.
        const preview = document.getElementById('edit-anime-image-preview');
        preview.src = series.thumbnail || series.image || 'assets/img/logo.png';

        const removeRow  = document.getElementById('edit-anime-remove-image-row');
        const removeCb   = document.getElementById('edit-anime-remove-image');
        const originHint = document.getElementById('edit-anime-image-origin');
        const hasCustom  = !!(series.custom_image && series.custom_image !== '');

        removeCb.checked = false;
        removeRow.hidden = !hasCustom;
        if (hasCustom) {
            originHint.textContent = 'Vignette personnalisée.';
        } else if (series.anilist_image) {
            originHint.textContent = "Vignette fournie par Anilist. Téléverser une image la remplacera à l'affichage, sans l'effacer.";
        } else {
            originHint.textContent = 'Aucune vignette : la vignette par défaut du site est utilisée.';
        }

        const fileField = document.getElementById('edit-anime-image');
        if (fileField) fileField.value = '';

        modal.classList.add('modal-active');
    }

    // Bouton « Modifier » d'une carte : on ne prend la main que sur les animés,
    // les mangas restant l'affaire de series.js et pagination.js.
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.edit-series-btn');
        if (!btn) return;

        const seriesId = btn.dataset.seriesId;
        const list = Array.isArray(window.seriesData) ? window.seriesData : Object.values(window.seriesData || {});
        const series = list.find(s => s && s.id === seriesId);
        if (!series || series.type !== 'anime') return;

        e.preventDefault();
        e.stopPropagation();
        fill(series);
    }, true /* capture : passe avant les gestionnaires des mangas */);

    // Ouverture automatique par identifiant de série, depuis l'extérieur de ce
    // fichier (includes/sidebar.php, retour de page-wishlist.php après import
    // d'un animé) : ?open_edit_anime=<id>. window.seriesData couvre déjà toute
    // la collection filtrée par type, pas seulement les cartes chargées à
    // l'écran (pagination), donc la série s'y trouve dès le premier rendu.
    window.openAnimeEditModalById = function (seriesId) {
        const list = Array.isArray(window.seriesData) ? window.seriesData : Object.values(window.seriesData || {});
        const series = list.find(s => s && s.id === seriesId && s.type === 'anime');
        if (series) fill(series);
    };

    // Garde-fou de taille, identique à celui des mangas.
    const animeForm = document.getElementById('edit-anime-form');
    animeForm?.addEventListener('submit', function (e) {
        const fileInput = this.querySelector('input[type="file"]');
        if (fileInput && fileInput.files.length > 0 && fileInput.files[0].size > 5 * 1024 * 1024) {
            e.preventDefault();
            showCustomAlert('Avertissement', 'Le fichier est trop volumineux (max. 5 Mo).');
        }
    });

    // ── Soumission AJAX : évite de recharger toute la page pour ne rafraîchir,
    // au final, qu'une seule carte. Le serveur reçoit "ajax=1" et répond en
    // JSON avec la carte "light" à jour (mêmes champs que la pagination).
    animeForm?.addEventListener('submit', async function (e) {
        if (e.defaultPrevented) return; // garde-fou de taille ci-dessus a déjà annulé
        e.preventDefault();

        const submitBtn = animeForm.querySelector('button[type="submit"]');
        const originalLabel = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Mise à jour…';
        }

        const seriesId = document.getElementById('edit-anime-id').value;
        const formData = new FormData(animeForm);
        formData.set('ajax', '1');
        // FormData n'inclut la valeur d'un bouton submit que s'il a déclenché
        // l'envoi ; on la rajoute donc explicitement pour que le serveur voie
        // bien $_POST['update_anime_series'].
        formData.set('update_anime_series', 'Mettre à jour');

        try {
            const response = await fetch('admin.php' + window.location.search, {
                method: 'POST',
                body: formData
            });
            const result = await response.json();

            if (!result.success) {
                showCustomAlert('Erreur', result.message || "La mise à jour a échoué.");
                return;
            }

            const oldCard = document.querySelector(`.series-card[data-series-id="${CSS.escape(seriesId)}"]`);
            const newCard = createAnimeSeriesCard(result.series);
            if (oldCard) {
                oldCard.replaceWith(newCard);
            } else if (typeof seriesList !== 'undefined' && seriesList) {
                seriesList.appendChild(newCard);
            }

            if (Array.isArray(window.seriesData)) {
                const idx = window.seriesData.findIndex(s => s && s.id === seriesId);
                if (idx !== -1) window.seriesData[idx] = Object.assign({}, window.seriesData[idx], result.series);
            }

            modal.classList.remove('modal-active');

            if (result.warning) {
                showCustomAlert('Information', result.warning);
            }
        } catch (error) {
            console.error('Erreur:', error);
            showCustomAlert('Erreur', "La mise à jour a échoué : le serveur n'a pas répondu.");
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = originalLabel;
            }
        }
    });
})();
