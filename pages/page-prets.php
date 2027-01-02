<?php

// Rétablit le dossier de travail à la racine du projet : cette page vit dans
// pages/ mais tous les chemins relatifs (config.php, includes/, bdd/, uploads/…)
// sont résolus depuis la racine.
chdir(__DIR__ . '/..');
require 'config.php';
require 'includes/auth.php';
require 'includes/helpers.php';
require 'includes/themes.php';
require_once 'includes/opengraph.php';
require 'fonctions/series.php';
require 'fonctions/volumes.php';
require 'fonctions/loans.php';
require 'fonctions/options.php';

$data    = load_data();
$options = load_options();
// ── Deux périmètres ──────────────────────────────────────────────────────────
// $data : la Mangathèque, prêtée tome par tome. $anime_data : l'Animethèque,
// prêtée par édition physique. Le filtrage est sans danger ici : aucune
// écriture sur la table `series` n'a lieu sur cette page.
$anime_data = series_of_type($data, 'anime');
$data       = series_of_type($data, 'manga');

// Seuls les animés possédés en physique peuvent être prêtés.
$lendable_anime = array_values(array_filter($anime_data, fn($s) => !empty($s['editions'])));


// ── Actions AJAX ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['loan_action'])) {
    $response = ['success' => false];
    $action   = $_POST['loan_action'];

    switch ($action) {
        case 'add_single_loan':
            $series_id     = $_POST['series_id'] ?? '';
            $volume_number = (int)($_POST['volume_number'] ?? 0);
            $borrower_name = trim($_POST['borrower_name'] ?? '');
            if ($series_id && $volume_number > 0 && $borrower_name) {
                $response = add_loan($data, $series_id, $volume_number, $borrower_name);
            } else {
                $response['message'] = 'Veuillez remplir tous les champs.';
            }
            break;

        case 'add_multiple_loans':
            $series_id     = $_POST['series_id'] ?? '';
            $start_volume  = (int)($_POST['start_volume'] ?? 0);
            $end_volume    = (int)($_POST['end_volume'] ?? 0);
            $borrower_name = trim($_POST['borrower_name'] ?? '');
            if ($series_id && $start_volume > 0 && $end_volume >= $start_volume && $borrower_name) {
                $response = add_multiple_loans($data, $series_id, $start_volume, $end_volume, $borrower_name);
            } else {
                $response['message'] = 'Veuillez remplir tous les champs.';
            }
            break;

        case 'remove_loan':
            $series_id     = $_POST['series_id'] ?? '';
            $volume_number = (int)($_POST['volume_number'] ?? 0);
            if ($series_id && $volume_number > 0) {
                $response['success'] = remove_loan($series_id, $volume_number);
            }
            break;

        case 'remove_all_loans':
            $series_id = $_POST['series_id'] ?? '';
            if ($series_id) {
                $response['success'] = remove_all_loans($series_id);
            }
            break;

        case 'add_edition_loan':
            $series_id     = $_POST['series_id'] ?? '';
            $edition_id    = (int)($_POST['edition_id'] ?? 0);
            $borrower_name = trim($_POST['borrower_name'] ?? '');
            if ($series_id && $edition_id > 0 && $borrower_name) {
                $response = add_edition_loan($anime_data, $series_id, $edition_id, $borrower_name);
            } else {
                $response['message'] = 'Veuillez remplir tous les champs.';
            }
            break;

        case 'remove_edition_loan':
            $edition_id = (int)($_POST['edition_id'] ?? 0);
            if ($edition_id > 0) {
                $response['success'] = remove_edition_loan($edition_id);
            }
            break;

        case 'remove_all_edition_loans':
            $series_id = $_POST['series_id'] ?? '';
            if ($series_id) {
                $response['success'] = remove_all_edition_loans($series_id);
            }
            break;

        case 'get_loans':
            $response['success']       = true;
            $response['loans']         = get_loans_by_series($data);
            $response['edition_loans'] = get_edition_loans_by_series($anime_data);
            break;

        case 'get_series_suggestions':
            $term             = normalize_string(trim($_POST['term'] ?? ''));
            $suggestions      = [];
            foreach ($data as $series) {
                if (str_contains(normalize_string($series['name'] ?? ''), $term)) {
                    $suggestions[] = ['id' => $series['id'], 'name' => $series['name']];
                }
            }
            $response['success']     = true;
            $response['suggestions'] = array_slice($suggestions, 0, 10);
            break;
    }

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Icônes de la page : vert de la section « Hors collection » de la sidebar.
$icon_color = rawurlencode(sidebar_section_color('green'));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prêts — <?= htmlspecialchars($options['site_name'] ?? 'Lengas') ?></title>
    <meta name="description" content="Gestion des prêts.">
    <?= opengraph_tags($options) ?>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <?= asset_css_tag('assets/css/main.css') ?>
    <?= theme_link_tag($options) ?>
</head>
<body class="with-sidebar">

    <?php include 'includes/sidebar.php'; ?>

    <main class="page-main page-main--green">
        <div class="page-header">
            <h1>Prêts</h1>
            <p class="page-subtitle">Suivez les tomes et les éditions physiques d'animés que vous avez prêtés à vos amis.</p>
        </div>

        <div class="loans-page-layout">

            <!-- Panneau : prêter un ou plusieurs tomes -->
            <section class="loans-panel">
                <h2 class="loans-panel-title">
                    <img src="https://api.iconify.design/mdi/book-arrow-right.svg?color=<?= $icon_color ?>" width="20" height="20" alt="">
                    Prêter des tomes
                </h2>
                <form id="add-loan-form" class="loans-form" autocomplete="off">
                    <label for="loan-series-search">Série</label>
                    <input type="text" id="loan-series-search" class="series-search" placeholder="Rechercher une série…">
                    <div class="series-results" id="loan-series-results">
                        <?php foreach ($data as $series): ?>
                            <div data-id="<?= htmlspecialchars($series['id']) ?>"><?= htmlspecialchars($series['name']) ?></div>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="series_id" id="loan-selected-series-id" required>

                    <label for="loan-start-volume" id="loan-volume-label">Numéro du tome</label>
                    <div class="volume-range">
                        <input type="number" inputmode="numeric" id="loan-start-volume" name="start_volume" placeholder="Ex : 3" min="1" required>
                        <span id="loan-range-separator" hidden>à</span>
                        <input type="number" inputmode="numeric" id="loan-end-volume" name="end_volume" placeholder="Fin" aria-label="Dernier tome" min="1" required hidden disabled>
                    </div>
                    <label class="loans-check">
                        <input type="checkbox" id="loan-multiple"> Prêter plusieurs tomes
                    </label>

                    <label for="loan-borrower">Emprunteur</label>
                    <input type="text" id="loan-borrower" name="borrower_name" placeholder="Nom de l'emprunteur" required>

                    <button type="submit" class="button button-ats">Enregistrer le prêt</button>
                </form>
            </section>

            <!-- Panneau : prêter une édition physique d'animé -->
            <section class="loans-panel">
                <h2 class="loans-panel-title">
                    <img src="https://api.iconify.design/mdi/disc.svg?color=<?= $icon_color ?>" width="20" height="20" alt="">
                    Prêter une édition physique d'animé
                </h2>
                <?php if (empty($lendable_anime)): ?>
                    <p class="loans-empty">Aucun animé de votre collection n'a d'édition physique. Ajoutez-en une depuis la fiche de la série.</p>
                <?php else: ?>
                <form id="add-edition-loan-form" class="loans-form" autocomplete="off">
                    <label for="edition-loan-series-search">Animé</label>
                    <input type="text" id="edition-loan-series-search" class="series-search" placeholder="Rechercher un animé…">
                    <div class="series-results" id="edition-loan-series-results">
                        <?php foreach ($lendable_anime as $series): ?>
                            <div data-id="<?= htmlspecialchars($series['id']) ?>"><?= htmlspecialchars($series['name']) ?></div>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="series_id" id="edition-loan-selected-series-id" required>

                    <label for="edition-loan-edition">Édition</label>
                    <select id="edition-loan-edition" name="edition_id" required disabled></select>

                    <label for="edition-loan-borrower">Emprunteur</label>
                    <input type="text" id="edition-loan-borrower" name="borrower_name" placeholder="Nom de l'emprunteur" required>

                    <button type="submit" class="button button-ats">Enregistrer le prêt</button>
                </form>
                <?php endif; ?>
            </section>

            <!-- Panneau : liste des prêts -->
            <section class="loans-panel loans-panel--full">
                <div class="loans-list-header">
                    <h2 class="loans-panel-title">
                        <img src="https://api.iconify.design/mdi/format-list-bulleted.svg?color=<?= $icon_color ?>" width="20" height="20" alt="">
                        Prêts en cours
                    </h2>
                    <input type="text" id="loan-search" class="loans-search-input" placeholder="Filtrer par série ou emprunteur…" autocomplete="off">
                </div>
                <div id="loan-list" class="loan-list-container">
                    <p class="loans-empty">Chargement…</p>
                </div>
            </section>

        </div>

        <!-- Modales de confirmation -->
        <div class="modal" id="custom-confirm-modal">
            <div class="modal-content modal-content--narrow">
                <h2 id="custom-confirm-title">Confirmation</h2>
                <p id="custom-confirm-message"></p>
                <div class="modal-actions">
                    <button class="button" id="custom-confirm-ok">Confirmer</button>
                    <button class="button button-ext" id="custom-confirm-cancel">Annuler</button>
                </div>
            </div>
        </div>
        <div class="modal" id="custom-alert-modal">
            <div class="modal-content modal-content--narrow">
                <h2 id="custom-alert-title">Information</h2>
                <p id="custom-alert-message"></p>
                <div class="modal-actions">
                    <button class="button" id="custom-alert-ok">OK</button>
                </div>
            </div>
        </div>

    </main>

    <script>
        // Données des séries pour l'autocomplétion
        window.seriesData = <?= json_encode(array_values(array_map(fn($s) => ['id' => $s['id'], 'name' => $s['name']], $data))) ?>;

        // Éditions physiques par animé : { id de série: [{ id, comment }] }
        const animeEditions = <?= json_encode((object)array_column(array_map(fn($s) => [
            'id'       => $s['id'],
            'editions' => array_map(fn($e) => ['id' => $e['id'], 'comment' => $e['comment']], $s['editions']),
        ], $lendable_anime), 'editions', 'id'), JSON_HEX_TAG) ?>;
        // Emprunteur par édition en prêt, tenu à jour par loadLoanList().
        let editionBorrowers = {};

        // Fonctions utilitaires
        function normalizeString(str) {
            return str.toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "");
        }

        function showCustomConfirm(title, message) {
            const modal = document.getElementById('custom-confirm-modal');
            document.getElementById('custom-confirm-title').textContent = title;
            document.getElementById('custom-confirm-message').textContent = message;
            modal.classList.add('modal-active');
            return new Promise(resolve => {
                document.getElementById('custom-confirm-ok').onclick = () => { modal.classList.remove('modal-active'); resolve(true); };
                document.getElementById('custom-confirm-cancel').onclick = () => { modal.classList.remove('modal-active'); resolve(false); };
            });
        }

        function showCustomAlert(title, message) {
            const modal = document.getElementById('custom-alert-modal');
            document.getElementById('custom-alert-title').textContent = title;
            document.getElementById('custom-alert-message').textContent = message;
            modal.classList.add('modal-active');
            return new Promise(resolve => {
                document.getElementById('custom-alert-ok').onclick = () => { modal.classList.remove('modal-active'); resolve(); };
            });
        }

        window.alert = (msg) => showCustomAlert('Avertissement', msg);

        // ── Recherche de série (dropdown) ─────────────────────────────────────
        // onChange : appelé à chaque sélection (ou désélection) d'une série.
        function setupSeriesSearch(inputId, resultsId, hiddenId, onChange = () => {}) {
            const input   = document.getElementById(inputId);
            const results = document.getElementById(resultsId);
            const hidden  = document.getElementById(hiddenId);

            input.addEventListener('focus', () => { results.style.display = 'block'; });
            input.addEventListener('input', () => {
                const term = normalizeString(input.value);
                let found  = 0;
                results.querySelectorAll('div').forEach(div => {
                    const matches = normalizeString(div.textContent).includes(term);
                    div.style.display = matches ? '' : 'none';
                    if (matches) found++;
                });
                results.style.display = found > 0 ? 'block' : 'none';
                hidden.value = '';
                onChange();
            });

            results.querySelectorAll('div').forEach(div => {
                div.addEventListener('click', () => {
                    input.value         = div.textContent;
                    hidden.value        = div.dataset.id;
                    results.style.display = 'none';
                    onChange();
                });
            });

            document.addEventListener('click', e => {
                if (!input.contains(e.target) && !results.contains(e.target)) {
                    results.style.display = 'none';
                }
            });
        }

        setupSeriesSearch('loan-series-search', 'loan-series-results', 'loan-selected-series-id');

        // ── Choix de l'édition d'un animé ─────────────────────────────────────
        const editionForm = document.getElementById('add-edition-loan-form');

        function refreshEditionSelect() {
            if (!editionForm) return;
            const select   = document.getElementById('edition-loan-edition');
            const seriesId = document.getElementById('edition-loan-selected-series-id').value;
            const editions = animeEditions[seriesId] || [];
            const previous = select.value;
            const free     = editions.filter(e => !editionBorrowers[e.id]);

            let hint = 'Choisir une édition…';
            if (!seriesId) hint = 'Sélectionnez d\'abord un animé';
            else if (!free.length) hint = 'Toutes les éditions sont déjà prêtées';

            select.replaceChildren(new Option(hint, ''));
            editions.forEach(e => {
                const borrower = editionBorrowers[e.id];
                const option   = new Option(e.comment + (borrower ? ` (prêtée à ${borrower})` : ''), e.id);
                option.disabled = !!borrower;
                select.add(option);
            });
            select.disabled = !seriesId;

            // Une seule possibilité : inutile de la faire choisir.
            if (free.length === 1) select.value = free[0].id;
            else if (free.some(e => String(e.id) === previous)) select.value = previous;
        }

        if (editionForm) {
            setupSeriesSearch('edition-loan-series-search', 'edition-loan-series-results', 'edition-loan-selected-series-id', refreshEditionSelect);
            refreshEditionSelect();

            editionForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                const fd = new FormData(this);
                fd.append('loan_action', 'add_edition_loan');
                const res = await fetch('page-prets.php', { method: 'POST', body: new URLSearchParams(fd) });
                const data = await res.json();
                if (data.success) {
                    this.reset();
                    document.getElementById('edition-loan-selected-series-id').value = '';
                    refreshEditionSelect();
                    loadLoanList();
                    showCustomAlert('Succès', 'Prêt enregistré.');
                } else {
                    showCustomAlert('Erreur', data.message || 'Une erreur est survenue.');
                }
            });
        }

        // ── Prêt de tomes : un seul, ou une plage si la case est cochée ───────
        const loanForm     = document.getElementById('add-loan-form');
        const loanMultiple = document.getElementById('loan-multiple');
        const loanStart    = document.getElementById('loan-start-volume');
        const loanEnd      = document.getElementById('loan-end-volume');

        function refreshLoanMode() {
            const multiple = loanMultiple.checked;
            document.getElementById('loan-volume-label').textContent = multiple ? 'Plage de tomes' : 'Numéro du tome';
            document.getElementById('loan-range-separator').hidden   = !multiple;
            loanStart.placeholder = multiple ? 'Début' : 'Ex : 3';
            loanEnd.hidden        = !multiple;
            loanEnd.disabled      = !multiple; // désactivé : ni validé, ni envoyé
            loanEnd.min           = loanStart.value || 1;
            loanForm.querySelector('button[type="submit"]').textContent = multiple ? 'Enregistrer les prêts' : 'Enregistrer le prêt';
        }
        loanMultiple.addEventListener('change', refreshLoanMode);
        loanStart.addEventListener('input', refreshLoanMode);
        refreshLoanMode();

        loanForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const multiple = loanMultiple.checked;
            const fd = new FormData(this);
            fd.append('loan_action', multiple ? 'add_multiple_loans' : 'add_single_loan');
            if (!multiple) fd.append('volume_number', loanStart.value);
            const res = await fetch('page-prets.php', { method: 'POST', body: new URLSearchParams(fd) });
            const data = await res.json();
            if (data.success) {
                this.reset();
                document.getElementById('loan-selected-series-id').value = '';
                refreshLoanMode();
                loadLoanList();
                showCustomAlert('Succès', multiple ? 'Prêts enregistrés.' : 'Prêt enregistré.');
            } else {
                showCustomAlert('Erreur', data.message || 'Une erreur est survenue.');
            }
        });

        // ── Filtre de recherche ───────────────────────────────────────────────
        document.getElementById('loan-search').addEventListener('input', function() {
            const term = normalizeString(this.value);
            document.querySelectorAll('.loan-series-item').forEach(item => {
                const name      = normalizeString(item.querySelector('h3')?.textContent || '');
                const borrowers = Array.from(item.querySelectorAll('.loan-volumes-list li'))
                                       .map(li => normalizeString(li.textContent));
                item.style.display = (name.includes(term) || borrowers.some(b => b.includes(term))) ? '' : 'none';
            });
        });

        // ── Chargement et affichage des prêts ─────────────────────────────────
        async function loadLoanList() {
            const res  = await fetch('page-prets.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'loan_action=get_loans'
            });
            const data = await res.json();
            if (!data.success) return;
            editionBorrowers = {};
            data.edition_loans.forEach(item => item.loans.forEach(loan => {
                editionBorrowers[loan.edition_id] = loan.borrower_name;
            }));
            refreshEditionSelect();
            displayLoanList([...data.loans, ...data.edition_loans]);
        }

        function displayLoanList(loans) {
            const container = document.getElementById('loan-list');
            if (!loans || loans.length === 0) {
                container.innerHTML = '<p class="loans-empty">Aucun prêt en ce moment. 📚</p>';
                return;
            }

            container.innerHTML = '';
            loans.forEach(item => {
                const series       = item.series;
                const loanItems    = item.loans;
                const seriesExists = item.series_exists;

                const div = document.createElement('div');
                div.className = 'loan-series-item';

                let html = '';
                if (!seriesExists || !series) {
                    html += `<h3 class="loan-series-deleted">Série supprimée</h3>
                             <p class="loan-series-deleted-hint">Cette série n'existe plus dans votre bibliothèque.</p>`;
                } else {
                    html += `<h3>${htmlEscape(series.name)}</h3>
                             <p class="loan-series-author">${htmlEscape(series.author)}</p>`;
                }

                html += `<ul class="loan-volumes-list">`;
                loanItems.forEach(loan => {
                    const label  = loan.edition_id ? `📀 ${htmlEscape(loan.edition_label)}` : `Tome ${loan.volume_number}`;
                    const target = loan.edition_id ? `data-edition-id="${loan.edition_id}"` : `data-volume-number="${loan.volume_number}"`;
                    html += `<li>
                        <span>${label} → <strong>${htmlEscape(loan.borrower_name)}</strong></span>
                        <button class="remove-loan-btn button-sm" data-series-id="${loan.series_id}" ${target}>Retirer</button>
                    </li>`;
                });
                html += `</ul>`;

                if (loanItems.length > 1) {
                    html += `<button class="remove-all-loans-btn" data-series-id="${loanItems[0].series_id}" data-action="${loanItems[0].edition_id ? 'remove_all_edition_loans' : 'remove_all_loans'}">Tout retirer</button>`;
                }

                div.innerHTML = html;
                container.appendChild(div);
            });

            // Events
            container.querySelectorAll('.remove-loan-btn').forEach(btn => {
                btn.addEventListener('click', async function() {
                    const confirmed = await showCustomConfirm('Confirmation', 'Retirer ce prêt ?');
                    if (!confirmed) return;
                    const fd = this.dataset.editionId
                        ? `loan_action=remove_edition_loan&edition_id=${this.dataset.editionId}`
                        : `loan_action=remove_loan&series_id=${this.dataset.seriesId}&volume_number=${this.dataset.volumeNumber}`;
                    const res = await fetch('page-prets.php', { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: fd });
                    const data = await res.json();
                    if (data.success) loadLoanList();
                });
            });

            container.querySelectorAll('.remove-all-loans-btn').forEach(btn => {
                btn.addEventListener('click', async function() {
                    const confirmed = await showCustomConfirm('Confirmation', 'Retirer tous les prêts de cette série ?');
                    if (!confirmed) return;
                    const fd = `loan_action=${this.dataset.action}&series_id=${this.dataset.seriesId}`;
                    const res = await fetch('page-prets.php', { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: fd });
                    const data = await res.json();
                    if (data.success) loadLoanList();
                });
            });
        }

        function htmlEscape(str) {
            return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }

        // Charge dès l'arrivée
        loadLoanList();

        // Fermeture modales en cliquant dehors
        window.addEventListener('click', e => {
            ['custom-confirm-modal','custom-alert-modal'].forEach(id => {
                const m = document.getElementById(id);
                if (e.target === m) m.classList.remove('modal-active');
            });
        });
    </script>
</body>
</html>
