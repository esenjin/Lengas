<?php

// Rétablit le dossier de travail à la racine du projet : cette page vit dans
// pages/ mais tous les chemins relatifs (config.php, includes/, bdd/, uploads/…)
// sont résolus depuis la racine.
chdir(__DIR__ . '/..');
// ────────────────────────────────────────────────────────────────────────────
// page-profil.php — Profil de l'administrateur
//
// Permet à l'admin d'éditer son profil : photo de profil, pseudo, biographie
// (Markdown, même moteur de rendu que les critiques) et liens sociaux (même
// système d'icônes/couleurs que les liens personnalisés du menu latéral).
//
// Le profil est stocké dans la table « options » :
//   admin_avatar        → chemin de l'image de profil (dans uploads/)
//   admin_pseudo        → pseudo (déplacé depuis la page Options)
//   admin_bio           → biographie en Markdown brut
//   admin_social_links  → JSON des liens sociaux [{name,url,icon,color}, …]
// ────────────────────────────────────────────────────────────────────────────

require 'config.php';
require 'includes/auth.php';
require 'includes/helpers.php';
require 'includes/themes.php';
require 'fonctions/series.php';
require 'fonctions/options.php';
require 'fonctions/reviews.php';       // pour review_render_markdown() (aperçu bio)
require 'includes/custom_icons.php';   // icônes + couleurs (liens sociaux)
require_once 'includes/opengraph.php';
require_once 'includes/page_toc.php';

$options = load_options();
$data    = load_data(); // pour le sélecteur de la « Mise en lumière »

// ── Aperçu Markdown de la biographie (AJAX, rendu serveur = rendu public) ─────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['profil_action'])) {
    header('Content-Type: application/json');
    $response = ['success' => false];

    if ($_POST['profil_action'] === 'preview') {
        $content  = $_POST['content'] ?? '';
        $response = ['success' => true, 'html' => review_render_markdown($content)];
    }

    // Recherche de séries pour le sélecteur de la « Mise en lumière »
    // (résultats déjà filtrés par type, la recherche elle-même se fait
    // côté client sur la liste complète transmise au chargement de page).
    if ($_POST['profil_action'] === 'save_highlights') {
        $ids_by_type = [];
        foreach (series_type_keys() as $type) {
            $raw = $_POST['highlights_' . $type] ?? '';
            $ids = array_filter(array_map('trim', explode(',', (string)$raw)), 'strlen');
            $ids_by_type[$type] = array_slice(array_values(array_unique($ids)), 0, series_highlights_max());
        }
        $options['admin_highlights'] = json_encode($ids_by_type, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        save_options($options);
        $response = ['success' => true];
    }

    echo json_encode($response);
    exit;
}

// ============================================================================
// TRAITEMENT : enregistrement du profil
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profil'])) {

    // ── Pseudo ────────────────────────────────────────────────────────────────
    $options['admin_pseudo'] = trim($_POST['admin_pseudo'] ?? '');

    // ── Biographie (Markdown brut, borné à 64 Ko comme les critiques) ─────────
    $bio = str_replace(["\r\n", "\r"], "\n", $_POST['admin_bio'] ?? '');
    if (strlen($bio) > 65536) {
        $bio = substr($bio, 0, 65536);
    }
    $options['admin_bio'] = $bio;

    // ── Photo de profil ───────────────────────────────────────────────────────
    // Suppression demandée : on efface le fichier et on vide l'option.
    if (!empty($_POST['remove_avatar'])) {
        $old = trim($options['admin_avatar'] ?? '');
        if ($old !== '' && strpos($old, UPLOAD_DIR) === 0 && file_exists($old)) {
            @unlink($old);
        }
        $options['admin_avatar'] = '';
    }
    // Nouvel envoi : upload_image() valide type/taille et déplace dans uploads/.
    if (!empty($_FILES['admin_avatar']['name'])) {
        $err = null;
        $uploaded = upload_image($_FILES['admin_avatar'], $err);
        if ($uploaded === false) {
            $_SESSION['error_message'] = $err ?: "Impossible de téléverser la photo de profil.";
        } else {
            // Supprime l'ancienne photo pour ne pas laisser d'orphelins.
            $old = trim($options['admin_avatar'] ?? '');
            if ($old !== '' && $old !== $uploaded && strpos($old, UPLOAD_DIR) === 0 && file_exists($old)) {
                @unlink($old);
            }
            $options['admin_avatar'] = $uploaded;
        }
    }

    // ── Liens sociaux (même mécanisme que les liens personnalisés) ────────────
    // Tableaux parallèles POST :
    //   social_link_name[], social_link_url[], social_link_icon[], social_link_color[]
    $allowed_icon_keys  = array_keys(custom_link_icons());
    $allowed_color_keys = array_keys(custom_link_colors());

    $names  = $_POST['social_link_name']  ?? [];
    $urls   = $_POST['social_link_url']   ?? [];
    $icons  = $_POST['social_link_icon']  ?? [];
    $colors = $_POST['social_link_color'] ?? [];
    if (!is_array($names))  $names  = [];
    if (!is_array($urls))   $urls   = [];
    if (!is_array($icons))  $icons  = [];
    if (!is_array($colors)) $colors = [];

    $social_links = [];
    $count = max(count($names), count($urls));
    for ($i = 0; $i < $count; $i++) {
        $name = trim((string)($names[$i] ?? ''));
        $url  = trim((string)($urls[$i]  ?? ''));
        if ($name === '' || $url === '') continue; // ligne incomplète ignorée
        $icon  = $icons[$i]  ?? 'link';
        $color = $colors[$i] ?? custom_link_default_color();
        $social_links[] = [
            'name'  => $name,
            'url'   => $url,
            'icon'  => in_array($icon, $allowed_icon_keys, true) ? $icon : 'link',
            'color' => in_array($color, $allowed_color_keys, true) ? $color : custom_link_default_color(),
        ];
    }
    $options['admin_social_links'] = json_encode($social_links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    save_options($options);

    if (!isset($_SESSION['error_message'])) {
        $_SESSION['success_message'] = 'Profil mis à jour avec succès';
    }

    header("Location: " . $_SERVER['REQUEST_URI']);
    exit;
}

// ── Données pour l'affichage ──────────────────────────────────────────────────
$avatar        = trim($options['admin_avatar'] ?? '');
$pseudo        = trim($options['admin_pseudo'] ?? '');
$bio           = (string)($options['admin_bio'] ?? '');
$social_links  = profil_get_social_links($options);
$has_avatar    = ($avatar !== '' && file_exists($avatar));

// ── Mise en lumière : sélection actuelle (décorée) + candidats par type ──────
$highlighted = profil_highlighted_series($data, $options, false);
$highlight_candidates = [];
foreach (series_type_keys() as $__t) {
    $highlight_candidates[$__t] = array_map(function ($s) {
        return [
            'id'     => $s['id'],
            'name'   => $s['name'],
            'thumb'  => series_thumbnail($s),
            'mature' => !empty($s['mature']),
        ];
    }, series_of_type($data, $__t));
}

// Visibilité publique par type (mode privé / masquage des séries matures) :
// sert à avertir l'admin, dans le bloc « Mise en lumière », qu'une série
// ajoutée ne sera en réalité pas visible par ses visiteurs.
$highlight_visibility = [];
foreach (series_type_keys() as $__t) {
    $highlight_visibility[$__t] = [
        'private'     => is_private_mode($options, $__t),
        'hide_mature' => is_hide_mature($options, $__t),
    ];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil — <?= htmlspecialchars($options['site_name'] ?? 'Lengas') ?></title>
    <meta name="description" content="Profil de l'administrateur du site.">
    <?= opengraph_tags($options) ?>
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <?= asset_css_tag('assets/css/main.css') ?>
    <?= theme_link_tag($options) ?>
</head>
<body class="with-sidebar">

    <?php include 'includes/sidebar.php'; ?>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div id="error-message" class="error-message">
            <?= $_SESSION['error_message'] ?>
        </div>
        <?php unset($_SESSION['error_message']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($_SESSION['success_message']) ?>
        </div>
        <?php unset($_SESSION['success_message']); ?>
    <?php endif; ?>

    <main class="page-main page-main--toc">
        <div class="page-header">
            <h1>Profil</h1>
            <p class="page-subtitle">Présentez-vous à vos visiteurs : photo, pseudo, biographie et liens.</p>
        </div>

        <div class="page-toc-layout">
        <div class="options-page-form">
            <form id="profil-form" method="post" enctype="multipart/form-data">

                <!-- ══ PHOTO DE PROFIL ═══════════════════════════════════ -->
                <h3 class="options-section-title" id="photo">Photo de profil</h3>

                <div class="profil-avatar-field">
                    <div class="profil-avatar-preview" id="profil-avatar-preview">
                        <img src="<?= $has_avatar ? '../' . htmlspecialchars($avatar) . '?v=' . filemtime($avatar) : '../assets/img/logo.png' ?>"
                             alt="Photo de profil" id="profil-avatar-img">
                    </div>
                    <div class="profil-avatar-controls">
                        <label for="admin_avatar" class="button button-ats profil-avatar-choose">Choisir une image…</label>
                        <input type="file" id="admin_avatar" name="admin_avatar" accept="image/png,image/jpeg,image/gif,image/webp" hidden>
                        <p class="hint">JPG, PNG, GIF ou WebP (max. 5 Mo). Idéalement carrée.</p>
                        <?php if ($has_avatar): ?>
                            <label class="profil-avatar-remove-label">
                                <input type="checkbox" name="remove_avatar" value="1"> Supprimer la photo actuelle
                            </label>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- ══ PSEUDO ════════════════════════════════════════════ -->
                <h3 class="options-section-title" id="pseudo">Pseudo</h3>
                <label for="admin-pseudo">Votre pseudo</label>
                <input type="text" name="admin_pseudo" id="admin-pseudo" placeholder="Ex : Esenjin" value="<?= htmlspecialchars($pseudo) ?>">
                <p class="hint">Affiché sur votre profil public et utilisé pour créditer vos critiques auprès des visiteurs.</p>

                <!-- ══ BIOGRAPHIE ════════════════════════════════════════ -->
                <h3 class="options-section-title" id="biographie">Biographie</h3>
                <p class="hint">Rédigez votre présentation en Markdown : la mise en forme est identique à celle des critiques (gras, italique, titres, listes, citations, liens, images, médias…).</p>

                <div class="review-editor-area" id="bio-editor-area">
                    <!-- Barre d'outils Markdown (identique aux critiques) -->
                    <div class="review-toolbar" id="bio-toolbar">
                        <button type="button" class="rt-btn" data-md="undo" title="Annuler (Ctrl+Z)">↶</button>
                        <button type="button" class="rt-btn" data-md="redo" title="Rétablir (Ctrl+Y)">↷</button>
                        <span class="rt-sep"></span>
                        <button type="button" class="rt-btn" data-md="bold"   title="Gras (**texte**)"><strong>B</strong></button>
                        <button type="button" class="rt-btn" data-md="italic" title="Italique (*texte*)"><em>I</em></button>
                        <button type="button" class="rt-btn" data-md="underline" title="Souligné (++texte++)"><u>U</u></button>
                        <button type="button" class="rt-btn" data-md="strike" title="Barré (~~texte~~)"><s>S</s></button>
                        <span class="rt-sep"></span>
                        <button type="button" class="rt-btn" data-md="h1" title="Titre 1">H1</button>
                        <button type="button" class="rt-btn" data-md="h2" title="Titre 2">H2</button>
                        <button type="button" class="rt-btn" data-md="h3" title="Titre 3">H3</button>
                        <span class="rt-sep"></span>
                        <button type="button" class="rt-btn" data-md="ul" title="Liste à puces">• Liste</button>
                        <button type="button" class="rt-btn" data-md="ol" title="Liste numérotée">1. Liste</button>
                        <button type="button" class="rt-btn" data-md="quote" title="Citation">❝ Citation</button>
                        <button type="button" class="rt-btn" data-md="code" title="Code">&lt;/&gt;</button>
                        <span class="rt-sep"></span>
                        <button type="button" class="rt-btn" data-md="link"  title="Lien">🔗 Lien</button>
                        <button type="button" class="rt-btn" data-md="image" title="Image (lien direct)">🖼️ Image</button>
                        <button type="button" class="rt-btn" data-md="media" title="Média (YouTube, Vimeo, SoundCloud, fichier direct)">🎬 Média</button>
                        <span class="rt-sep"></span>
                        <button type="button" class="rt-btn mobile-only-inline" id="bio-preview-toggle">Aperçu</button>
                    </div>

                    <div class="review-split" id="bio-split">
                        <div class="review-pane review-pane--editor">
                            <textarea id="bio-content" name="admin_bio" class="review-textarea"
                                      placeholder="Écrivez votre biographie en Markdown…"
                                      spellcheck="true"><?= htmlspecialchars($bio) ?></textarea>
                        </div>
                        <div class="review-pane review-pane--preview">
                            <div id="bio-preview" class="review-rendered review-preview-body">
                                <p class="review-preview-placeholder">L'aperçu s'affichera ici.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ══ MISE EN LUMIÈRE ═══════════════════════════════════ -->
                <h3 class="options-section-title" id="mise-en-lumiere">Mise en lumière</h3>
                <p class="hint">
                    Choisissez jusqu'à <?= series_highlights_max() ?> mangas/light-novels et
                    <?= series_highlights_max() ?> animés de votre collection que vous appréciez
                    particulièrement : ils apparaîtront sur votre profil, dans l'ordre choisi
                    ci-dessous. Un clic sur une vignette, côté public, ouvre directement la fiche
                    de la série.
                </p>

                <div class="highlights-field" id="highlights-field">
                    <?php foreach (series_type_keys() as $__t):
                        $__vocab = type_vocab($__t);
                        $__color = type_color($__t);
                        $__vis   = $highlight_visibility[$__t];
                    ?>
                    <div class="highlights-group" data-highlight-type="<?= htmlspecialchars($__t) ?>">
                        <h4 class="highlights-group-title" style="--type-color: <?= htmlspecialchars($__color) ?>">
                            <img src="https://api.iconify.design/<?= str_replace(':', '/', type_icon($__t)) ?>.svg?color=<?= rawurlencode($__color) ?>" width="18" height="18" alt="">
                            <?= htmlspecialchars($__vocab['collection']) ?>
                            <span class="highlights-count"><span class="highlights-count-value">0</span>/<?= series_highlights_max() ?></span>
                        </h4>

                        <?php if ($__vis['private']): ?>
                            <p class="highlights-warning">
                                ⚠️ La <?= htmlspecialchars($__vocab['collection']) ?> est actuellement en mode privé :
                                les séries choisies ici ne seront visibles par aucun visiteur tant que ce réglage
                                reste actif.
                            </p>
                        <?php elseif ($__vis['hide_mature']): ?>
                            <p class="highlights-warning" data-mature-warning hidden>
                                ⚠️ Le masquage des séries matures est actif pour cette collection : une série mature
                                choisie ici ne sera pas visible par vos visiteurs.
                            </p>
                        <?php endif; ?>

                        <div class="highlights-search-wrap">
                            <input type="text" class="highlights-search" placeholder="Rechercher une série à ajouter…" autocomplete="off">
                            <div class="highlights-search-results"></div>
                        </div>

                        <div class="highlights-slots" data-slots></div>
                        <p class="hint highlights-empty" data-empty-hint>Aucune série sélectionnée pour le moment.</p>
                    </div>
                    <?php endforeach; ?>
                </div>

                <input type="hidden" id="highlights-manga-input" value="">
                <input type="hidden" id="highlights-anime-input" value="">

                <!-- ══ LIENS SOCIAUX ═════════════════════════════════════ -->
                <h3 class="options-section-title" id="liens-sociaux">Liens sociaux</h3>
                <p class="hint">Ajoutez autant de liens que souhaité (réseaux sociaux, site perso, Discord…). Choisissez une icône et une couleur pour chacun ; un lien sans nom ou sans URL est ignoré. Ils apparaissent sur votre profil public.</p>

                <?php
                // Fragment de rendu d'une carte de lien social.
                // Identique au rendu des liens personnalisés (options), préfixes « social_link_ ».
                $render_social_link = function (array $link, bool $tpl = false): void {
                    $name  = $tpl ? '' : htmlspecialchars($link['name']);
                    $url   = $tpl ? '' : htmlspecialchars($link['url']);
                    $icon  = $tpl ? 'link' : ($link['icon'] ?? 'link');
                    $color = $tpl ? custom_link_default_color() : ($link['color'] ?? custom_link_default_color());
                    $icon_hex = custom_link_color_hex($color);
                    $icon_url = 'https://api.iconify.design/' . str_replace(':', '/', custom_link_icon_name($icon)) . '.svg?color=' . rawurlencode($icon_hex);
                    $n = function (string $field) use ($tpl): string {
                        return $tpl ? '' : ' name="social_link_' . $field . '[]"';
                    };
                    ?>
                    <div class="custom-link-card" data-custom-link<?= $tpl ? ' data-template' : '' ?>>
                        <div class="custom-link-card-head">
                            <span class="custom-link-card-title">Lien social</span>
                            <div class="custom-link-actions">
                                <button type="button" class="custom-link-move custom-link-up" title="Monter ce lien" aria-label="Monter ce lien">▲</button>
                                <button type="button" class="custom-link-move custom-link-down" title="Descendre ce lien" aria-label="Descendre ce lien">▼</button>
                                <button type="button" class="custom-link-remove" title="Supprimer ce lien" aria-label="Supprimer ce lien">&times;</button>
                            </div>
                        </div>

                        <label>Nom du lien</label>
                        <input type="text"<?= $n('name') ?> class="cl-name" placeholder="Ex : Mastodon" value="<?= $name ?>">

                        <label>URL du lien</label>
                        <input type="text"<?= $n('url') ?> class="cl-url" placeholder="https://exemple.fr" value="<?= $url ?>">

                        <label>Icône &amp; couleur</label>
                        <div class="custom-icon-field">
                            <input type="hidden"<?= $n('icon') ?>  class="cl-icon"  value="<?= htmlspecialchars($icon) ?>">
                            <input type="hidden"<?= $n('color') ?> class="cl-color" value="<?= htmlspecialchars($color) ?>">
                            <button type="button" class="custom-icon-trigger">
                                <img class="custom-icon-preview" src="<?= $icon_url ?>" width="22" height="22" alt="">
                                <span class="custom-icon-label"><?= htmlspecialchars(custom_link_icon_label($icon)) ?></span>
                                <span class="custom-icon-caret">▾</span>
                            </button>
                        </div>
                    </div>
                    <?php
                };
                ?>

                <div id="social-links-list">
                    <?php foreach ($social_links as $__link) $render_social_link($__link, false); ?>
                </div>

                <p id="social-links-empty" class="hint" style="<?= empty($social_links) ? '' : 'display:none;' ?>">
                    Aucun lien pour le moment. Cliquez sur « Ajouter un lien social » pour commencer.
                </p>

                <button type="button" id="add-social-link-btn" class="button button-ats">＋ Ajouter un lien social</button>

                <!-- Gabarit d'un nouveau lien social (cloné par le JS) -->
                <template id="social-link-template">
                    <?php $render_social_link(['name' => '', 'url' => '', 'icon' => 'link', 'color' => custom_link_default_color()], true); ?>
                </template>

                <button type="submit" name="update_profil" class="button button-opt">Enregistrer le profil</button>
            </form>
        </div>
        <?php render_page_toc(['' => [
            'photo' => 'Photo de profil',
            'pseudo' => 'Pseudo',
            'biographie' => 'Biographie',
            'mise-en-lumiere' => 'Mise en lumière',
            'liens-sociaux' => 'Liens sociaux',
        ]], 'profil-form', 'update_profil'); ?>
        </div>
    </main>

    <!-- ── Modale de sélection d'icône + couleur (liens sociaux) ───────────── -->
    <div class="modal" id="icon-picker-modal">
        <div class="modal-content modal-content--narrow">
            <span class="close-modal" id="close-icon-picker-modal">&times;</span>
            <h2>Choisir l'icône et la couleur</h2>

            <div class="icon-picker-colors" id="icon-picker-colors">
                <?php foreach (custom_link_colors() as $__ck => $__hex): ?>
                    <button type="button" class="icon-picker-color"
                            data-color="<?= htmlspecialchars($__ck) ?>"
                            data-hex="<?= htmlspecialchars($__hex) ?>"
                            style="--swatch: <?= htmlspecialchars($__hex) ?>;"
                            title="<?= htmlspecialchars(custom_link_color_labels()[$__ck] ?? $__ck) ?>"
                            aria-label="<?= htmlspecialchars(custom_link_color_labels()[$__ck] ?? $__ck) ?>"></button>
                <?php endforeach; ?>
            </div>

            <input type="text" id="icon-picker-search" class="icon-picker-search"
                   placeholder="Rechercher une icône…" autocomplete="off">
            <div id="icon-picker-grid-wrap" class="icon-picker-grid-wrap">
                <?php foreach (custom_link_icon_groups() as $__group => $__keys): ?>
                    <div class="icon-picker-group" data-group>
                        <h3 class="icon-picker-group-title"><?= htmlspecialchars($__group) ?></h3>
                        <div class="icon-picker-grid">
                            <?php foreach ($__keys as $__key):
                                $__lbl  = custom_link_icon_label($__key);
                                $__name = str_replace(':', '/', custom_link_icon_name($__key)); ?>
                                <button type="button" class="icon-picker-item"
                                        data-key="<?= htmlspecialchars($__key) ?>"
                                        data-label="<?= htmlspecialchars($__lbl) ?>"
                                        data-icon-path="<?= htmlspecialchars($__name) ?>"
                                        data-search="<?= htmlspecialchars(mb_strtolower($__lbl . ' ' . $__key)) ?>"
                                        title="<?= htmlspecialchars($__lbl) ?>">
                                    <img src="https://api.iconify.design/<?= $__name ?>.svg?color=%23d4d4e8"
                                         width="24" height="24" alt="" loading="lazy">
                                    <span><?= htmlspecialchars($__lbl) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <p id="icon-picker-empty" class="icon-picker-empty" style="display:none;">Aucune icône ne correspond.</p>
            </div>
        </div>
    </div>

    <!-- Petit prompt média (pour insérer lien/image/média dans la bio) -->
    <div class="modal" id="review-insert-modal">
        <div class="modal-content modal-content--sm">
            <span class="close-modal" id="review-insert-close">&times;</span>
            <h2 id="review-insert-title">Insérer</h2>
            <label for="review-insert-url" id="review-insert-url-label">URL</label>
            <input type="url" id="review-insert-url" placeholder="https://…" autocomplete="off">
            <div id="review-insert-text-wrap">
                <label for="review-insert-text">Texte affiché (facultatif)</label>
                <input type="text" id="review-insert-text" placeholder="Texte du lien" autocomplete="off">
            </div>
            <p class="hint" id="review-insert-hint"></p>
            <p class="review-insert-error" id="review-insert-error" style="display:none;"></p>
            <div class="modal-actions">
                <button id="review-insert-ok" class="button button-ats">Insérer</button>
                <button id="review-insert-cancel" class="button button-ext">Annuler</button>
            </div>
        </div>
    </div>

    <button id="back-to-top" title="Retour en haut">↑</button>

    <script>
        window.profilColors       = <?= json_encode(custom_link_colors(), JSON_UNESCAPED_SLASHES) ?>;
        window.profilDefaultColor = <?= json_encode(custom_link_default_color()) ?>;

        // ── Mise en lumière : candidats (toute la collection par type) et
        // sélection actuelle (identifiants dans l'ordre choisi). ──────────────
        window.seriesTypes = <?= json_encode(series_types_for_js()) ?>;
        window.highlightCandidates = <?= json_encode($highlight_candidates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        window.highlightVisibility = <?= json_encode($highlight_visibility) ?>;
        window.highlightSelected = <?= json_encode(array_map(function ($list) {
            return array_map(fn($s) => $s['id'], $list);
        }, $highlighted), JSON_UNESCAPED_UNICODE) ?>;
        window.highlightsMax = <?= json_encode(series_highlights_max()) ?>;
    </script>
    <?= asset_js_tag('assets/js/admin/main.js') ?>
    <?= asset_js_tag('assets/js/admin/profil.js') ?>
    <?= asset_js_tag('assets/js/admin/highlights.js') ?>
    <?= asset_js_tag('assets/js/admin/page-toc.js') ?>

    <script>
    // Bouton « Retour en haut »
    window.addEventListener('scroll', function () {
        var backToTop = document.getElementById('back-to-top');
        if (backToTop) backToTop.style.display = window.pageYOffset > 300 ? 'block' : 'none';
    });
    document.getElementById('back-to-top')?.addEventListener('click', function () {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
    </script>

</body>
</html>
