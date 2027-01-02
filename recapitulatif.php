<?php
// recapitulatif.php — Page publique « Mon récapitulatif annuel »
// Bilan d'une année de lectures et de visionnages (?annee=AAAA). Calculs et
// commentaires : fonctions/recap.php ; rien n'est stocké en base.
require 'config.php';
require_once 'fonctions/stats_compute.php';
require_once 'fonctions/reviews.php';
require_once 'fonctions/licenses.php';
require_once 'includes/themes.php';
require_once 'includes/helpers.php';
require_once 'includes/opengraph.php';
// Anilist : uniquement pour anilist_format_label(), utilisé par
// decorate_series_for_display() sur les séries animées.
require_once 'includes/anilist.php';
require_once 'fonctions/recap.php';

$options    = load_options();
$page_title = trim($options['recap_page_title'] ?? '') ?: 'Mon récapitulatif annuel';

// ── Visible publiquement ? ───────────────────────────────────────────────────
// Réglage global, comme l'historique : la page mélange les deux collections.
if (!empty($options['hide_recap'])) {
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?= htmlspecialchars($page_title) ?></title>
        <meta name="description" content="<?= htmlspecialchars($options['site_description'] ?? '') ?>">
        <?= opengraph_tags($options) ?>
        <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
        <?= asset_css_tag('assets/css/main.css') ?>
        <?= theme_link_tag($options) ?>
    </head>
    <body>
        <div class="container">
            <h1><?= htmlspecialchars($page_title) ?></h1>
            <p style="text-align:center;">Cette page n'est pas accessible publiquement.</p>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ── Séries visibles publiquement (mode privé / masquage mature propres à
// chaque collection) : tout le bilan est calculé sur cette seule base ────────
$data = load_data();
$visible_data = array_values(array_filter($data, function ($series) use ($options) {
    $t = series_type($series);
    if (is_private_mode($options, $t)) return false;
    if (is_hide_mature($options, $t) && !empty($series['mature'])) return false;
    return true;
}));

// Critiques et licences (boutons de la modale de détail, cf. historique.php).
$public_review_ids = [];
foreach (series_type_keys() as $__t) {
    if (!is_private_mode($options, $__t) && !is_hide_reviews($options, $__t)) {
        $public_review_ids = array_flip(get_review_series_ids());
        break;
    }
}
$public_series_licenses = get_series_license_map();
$reviews_public = !is_hide_reviews($options, 'manga') || !is_hide_reviews($options, 'anime');

// ── Année affichée : celle demandée si elle existe, sinon la dernière année
// révolue (l'année en cours, proposée en décembre, n'est jamais imposée) ─────
$current_year = (int) date('Y');
$bulk         = recap_bulk_days($visible_data, $options);
$years        = recap_years($visible_data, $bulk);
$year         = (int) ($_GET['annee'] ?? 0);
if (!in_array($year, $years, true)) {
    $past = array_values(array_filter($years, fn($y) => $y < $current_year));
    $year = $past[0] ?? ($years[0] ?? 0);
}

$recap = null;
$og_description = '';
if ($year > 0) {
    // Toutes les années sont calculées : les commentaires se répondent d'une
    // année à l'autre (pas de répétition, moyennes, records).
    $recaps = [];
    foreach ($years as $y) $recaps[$y] = recap_compute($visible_data, $options, $y, $bulk);
    $global    = recap_global($visible_data, $recaps, $current_year);
    $recap     = $recaps[$year];
    $ongoing   = $year === $current_year;
    // Pas de comparaison tant que l'année n'est pas finie.
    $previous  = $ongoing ? null : ($recaps[$year - 1] ?? null);
    ['persona' => $persona, 'comments' => $comments] = recap_stories($recaps, $global, $current_year)[$year];
    [$persona_emoji, $persona_title, $persona_text] = $persona;
    $reviews   = recap_reviews($recap, list_reviews($visible_data), $options);
    $trophies  = recap_trophies($recap, count($reviews));
    $manga     = $recap['types']['manga'];
    $anime     = $recap['types']['anime'];
    $progress  = $recap['progress'];
    $months    = recap_month_names();
    $months_short = [1 => 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $weekdays  = recap_weekday_names();

    $og_description = $year . ' : ' . (recap_items_text($manga['items'], $anime['items']) ?: 'une année de relectures')
        . ($recap['minutes'] > 0 ? ', ' . recap_duration($recap['minutes']) . ' au total' : '') . '. ' . $persona_title . '.';
}

// Chiffre animé au défilement (recapitulatif.js) ; sans JS, la valeur finale
// est déjà dans la page.
$figure = fn(int $n): string => '<span data-count="' . $n . '">' . recap_number($n) . '</span>';

// Écart avec l'année précédente, sous un chiffre clé.
$delta = function (int $now, string $type, string $field) use (&$previous): string {
    if (empty($previous) || $previous['minutes'] <= 0) return '';
    $diff = $now - $previous['types'][$type][$field];
    $text = $diff === 0 ? 'comme en ' . $previous['year']
        : ($diff > 0 ? '+' : '−') . recap_number(abs($diff)) . ' par rapport à ' . $previous['year'];
    return '<span class="recap-delta">' . $text . '</span>';
};

// Barres horizontales (genres, jours de la semaine) : [[libellé, valeur, texte], …]
$bars = function (array $rows): string {
    $max = max(array_merge([0.001], array_column($rows, 1)));
    $html = '<ul class="recap-bars">';
    foreach ($rows as [$label, $value, $text]) {
        $html .= '<li><span class="recap-bars-label">' . htmlspecialchars($label) . '</span>'
            . '<span class="recap-bars-track"><span class="recap-bars-fill" style="width:' . round($value / $max * 100, 1) . '%"></span></span>'
            . '<span class="recap-bars-value">' . $text . '</span></li>';
    }
    return $html . '</ul>';
};

// Écho aux classements toutes années confondues (auteur, studio).
$echo_rank = function (string $field) use (&$global, &$recap, $years): string {
    $top = (string) array_key_first($recap[$field]);
    return count($years) > 1 && recap_rank($global[$field], $top) === 1 ? ', comme toutes années confondues' : '';
};

// Étiquettes des séries : texte commun, ou propre à la collection.
$flag_labels = [
    'started'   => 'Débutée',
    'continued' => 'Poursuivie',
    'finished'  => 'Finie',
    'stopped'   => 'Arrêtée',
    'reread'    => ['manga' => 'Relue', 'anime' => 'Revue'],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title . ($year > 0 ? ' ' . $year : '')) ?></title>
    <meta name="description" content="<?= htmlspecialchars($og_description ?: ($options['site_description'] ?? '')) ?>">
    <?= opengraph_tags($options, [
        'title'          => $page_title . ($year > 0 ? ' ' . $year : ''),
        'description'    => $og_description,
        'include_counts' => false,
        'public'         => true,
    ]) ?>
    <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
    <?= asset_css_tag('assets/css/main.css') ?>
    <?= theme_link_tag($options) ?>
</head>
<body class="with-sidebar recap-page">
    <?php include 'includes/public-sidebar.php'; ?>
    <div class="container">
        <h1><?= htmlspecialchars($page_title) ?></h1>

        <?php if ($recap === null): ?>
            <p class="recap-empty">Pas encore d'année à raconter. Le premier bilan apparaîtra ici en décembre, à condition d'avoir lu ou vu quelque chose d'ici là !</p>
        <?php else: ?>

        <?php if (count($years) > 1): ?>
        <nav class="recap-years" aria-label="Choisir une année">
            <?php foreach ($years as $y): ?>
                <a href="recapitulatif.php?annee=<?= $y ?>" class="recap-year <?= $y === $year ? 'is-active' : '' ?>" <?= $y === $year ? 'aria-current="page"' : '' ?>><?= $y ?><?= $y === $current_year ? ' (en cours)' : '' ?></a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <!-- ══ Ouverture ══ -->
        <section class="recap-hero">
            <p class="recap-hero-year"><?= $year ?></p>
            <p class="recap-hero-emoji" aria-hidden="true"><?= $persona_emoji ?></p>
            <h2><?= htmlspecialchars($persona_title) ?></h2>
            <p class="recap-hero-text"><?= htmlspecialchars($persona_text) ?></p>
            <?php if ($ongoing): ?><p class="recap-note">L'année n'est pas terminée : ces chiffres peuvent encore bouger.</p><?php endif; ?>
        </section>

        <?php if ($recap['items'] > 0): ?>
        <!-- ══ Chiffres clés ══ -->
        <section class="recap-section">
            <h2>L'année en chiffres</h2>
            <p class="recap-comment"><?= htmlspecialchars($comments['volume']) ?></p>
            <div class="recap-tiles">
                <?php foreach (['manga' => $manga, 'anime' => $anime] as $type => $t):
                    if ($t['items'] === 0 && empty($previous['types'][$type]['items'])) continue;
                    $vocab = type_vocab($type); ?>
                    <div class="recap-tile recap-tile--<?= $type ?>">
                        <span class="recap-tile-label"><?= $type === 'anime' ? 'Animés vus' : 'Mangas lus' ?></span>
                        <span class="recap-tile-value"><?= $figure($t['series']) ?></span>
                        <?= $delta($t['series'], $type, 'series') ?>
                    </div>
                    <div class="recap-tile recap-tile--<?= $type ?>">
                        <span class="recap-tile-label"><?= htmlspecialchars($vocab['items_cap']) ?> <?= $vocab['done_short'] ?>s</span>
                        <span class="recap-tile-value"><?= $figure($t['items']) ?></span>
                        <?= $delta($t['items'], $type, 'items') ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- ══ Temps ══ -->
        <section class="recap-section">
            <h2>Le temps passé</h2>
            <p class="recap-big"><?= htmlspecialchars(recap_duration($recap['minutes'])) ?></p>
            <p class="recap-comment"><?= htmlspecialchars($comments['time']) ?></p>
            <?php if ($manga['minutes'] > 0 && $anime['minutes'] > 0): ?>
            <div class="recap-split" aria-hidden="true">
                <span class="recap-fill--manga" style="flex-grow:<?= round($manga['minutes']) ?>"></span>
                <span class="recap-fill--anime" style="flex-grow:<?= round($anime['minutes']) ?>"></span>
            </div>
            <?php endif; ?>
            <ul class="recap-legend">
                <?php foreach (['manga' => $manga, 'anime' => $anime] as $type => $t): if ($t['minutes'] <= 0) continue; ?>
                    <li><span class="recap-dot recap-fill--<?= $type ?>"></span><?= $type === 'anime' ? 'Animés' : 'Mangas' ?> : <strong><?= recap_duration($t['minutes']) ?></strong> (<?= round($t['minutes'] / $recap['minutes'] * 100) ?> %)</li>
                <?php endforeach; ?>
            </ul>
            <p class="recap-note">Estimation d'après la durée des épisodes et le temps de lecture moyen d'un tome.</p>
        </section>

        <!-- ══ Mois par mois ══ -->
        <?php
        $month_totals = array_map(fn($m) => $m['manga']['minutes'] + $m['anime']['minutes'], $recap['months']);
        $month_max    = max($month_totals);
        ?>
        <section class="recap-section">
            <h2>Mois par mois</h2>
            <p class="recap-comment"><?= htmlspecialchars($comments['months']) ?></p>
            <ul class="recap-legend">
                <?php foreach (['manga' => 'Mangas', 'anime' => 'Animés'] as $type => $label): if ($recap['types'][$type]['minutes'] <= 0) continue; ?>
                    <li><span class="recap-dot recap-fill--<?= $type ?>"></span><?= $label ?></li>
                <?php endforeach; ?>
                <li>Temps par mois</li>
            </ul>
            <div class="recap-months">
                <?php foreach ($recap['months'] as $n => $m):
                    $detail = recap_items_text($m['manga']['items'], $m['anime']['items']);
                    $total  = $month_totals[$n]; ?>
                    <div class="recap-month" tabindex="0" aria-label="<?= htmlspecialchars(mb_convert_case($months[$n], MB_CASE_TITLE) . ' : ' . ($detail ? $detail . ', ' . recap_duration($total) : 'rien')) ?>">
                        <div class="recap-month-plot">
                            <?php if ($n === $recap['peak_month']): ?><span class="recap-month-peak"><?= recap_duration($total) ?></span><?php endif; ?>
                            <div class="recap-month-bar" style="height:<?= round($total / $month_max * 100, 1) ?>%">
                                <?php foreach (['anime', 'manga'] as $type): if ($m[$type]['minutes'] <= 0) continue; ?>
                                    <span class="recap-fill--<?= $type ?>" style="flex-grow:<?= round($m[$type]['minutes'], 1) ?>"></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <span class="recap-month-label" aria-hidden="true"><span><?= mb_substr($months[$n], 0, 1) ?></span><span><?= $months_short[$n] ?></span></span>
                        <span class="recap-tooltip" aria-hidden="true"><strong><?= mb_convert_case($months[$n], MB_CASE_TITLE) ?></strong><?= $detail ? htmlspecialchars($detail) . '<br>' . recap_duration($total) : 'Rien du tout' ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($comments['bulk'] !== ''): ?>
                <p class="recap-note"><?= htmlspecialchars($comments['bulk']) ?></p>
            <?php endif; ?>
            <details class="recap-details">
                <summary>Voir le tableau</summary>
                <table>
                    <thead><tr><th>Mois</th><th>Tomes</th><th>Épisodes</th><th>Temps</th></tr></thead>
                    <tbody>
                    <?php foreach ($recap['months'] as $n => $m): ?>
                        <tr><td><?= mb_convert_case($months[$n], MB_CASE_TITLE) ?></td><td><?= recap_number($m['manga']['items']) ?></td><td><?= recap_number($m['anime']['items']) ?></td><td><?= recap_duration($month_totals[$n]) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
        </section>

        <!-- ══ Rythme ══ -->
        <section class="recap-section">
            <h2>Le rythme</h2>
            <div class="recap-columns">
                <div>
                    <h3>Jour préféré</h3>
                    <p class="recap-comment"><?= htmlspecialchars($comments['rhythm']) ?></p>
                    <?= $bars(array_map(fn($d) => [ucfirst($weekdays[$d]), $recap['weekdays'][$d], recap_duration($recap['weekdays'][$d])], array_keys($weekdays))) ?>
                </div>
                <ul class="recap-facts">
                    <li><strong><?= recap_count($recap['active_days'], 'jour') ?></strong> avec au moins un tome lu ou un épisode vu</li>
                    <?php if ($recap['streak']['days'] >= 2): ?>
                        <li><strong><?= recap_count($recap['streak']['days'], 'jour') ?> d'affilée</strong> sans interruption, du <?= recap_format_day($recap['streak']['from']) ?> au <?= recap_format_day($recap['streak']['to']) ?></li>
                    <?php endif; ?>
                    <?php if ($recap['record_day']): $d = $recap['record_day']; ?>
                        <li><strong><?= recap_format_day($d['day']) ?></strong> : la plus grosse journée, avec <?= recap_items_text($d['manga'] ?? 0, $d['anime'] ?? 0) ?> (<?= recap_duration($d['minutes']) ?>)</li>
                    <?php endif; ?>
                    <li>Tout a commencé le <strong><?= recap_format_day($recap['first']['day']) ?></strong> avec <span class="recap-name--<?= $recap['first']['type'] ?>"><?= htmlspecialchars($recap['first']['name']) ?></span></li>
                    <li><?= $ongoing ? 'Dernière activité' : 'Rideau' ?> le <strong><?= recap_format_day($recap['last']['day']) ?></strong> avec <span class="recap-name--<?= $recap['last']['type'] ?>"><?= htmlspecialchars($recap['last']['name']) ?></span></li>
                </ul>
            </div>
        </section>

        <!-- ══ Podiums ══ -->
        <section class="recap-section">
            <h2>Les séries de l'année</h2>
            <p class="recap-comment"><?= htmlspecialchars($comments['top']) ?></p>
            <div class="recap-columns">
                <?php foreach (series_type_keys() as $type):
                    $top = array_slice(array_values(array_filter($recap['series'], fn($s) => $s['type'] === $type && $s['items'] > 0)), 0, 3);
                    if (!$top) continue; ?>
                    <div>
                        <h3><?= $type === 'anime' ? 'Animés' : 'Mangas' ?></h3>
                        <ol class="recap-podium">
                            <?php foreach ($top as $i => $s): ?>
                                <li>
                                    <button type="button" class="recap-podium-item" data-series-id="<?= htmlspecialchars($s['id']) ?>">
                                        <span class="recap-medal" aria-hidden="true"><?= ['🥇', '🥈', '🥉'][$i] ?></span>
                                        <img src="<?= htmlspecialchars($s['thumbnail']) ?>" alt="" width="56" height="78" loading="lazy">
                                        <span class="recap-item-text">
                                            <span class="recap-name--<?= $type ?>"><?= htmlspecialchars($s['name']) ?></span>
                                            <span><?= recap_items_text($type === 'manga' ? $s['items'] : 0, $type === 'anime' ? $s['items'] : 0) ?>, <?= recap_duration($s['minutes']) ?></span>
                                        </span>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- ══ Goûts ══ -->
        <?php if ($recap['genres'] || $recap['authors'] || $recap['studios']): ?>
        <section class="recap-section">
            <h2>Les goûts du moment</h2>
            <?php if ($comments['genres'] !== ''): ?><p class="recap-comment"><?= htmlspecialchars($comments['genres']) ?></p><?php endif; ?>
            <div class="recap-columns">
                <?php if ($recap['genres']): $top_genres = array_slice($recap['genres'], 0, 6, true); ?>
                <div>
                    <h3>Genres</h3>
                    <?= $bars(array_map(fn($g, $min) => [(string) $g, $min, recap_duration($min)], array_keys($top_genres), $top_genres)) ?>
                </div>
                <?php endif; ?>
                <ul class="recap-facts">
                    <?php if ($recap['authors']): ?>
                        <li>La plume de l'année : <strong><?= htmlspecialchars((string) array_key_first($recap['authors'])) ?></strong>, <?= recap_count(reset($recap['authors']), 'tome') ?><?= $echo_rank('authors') ?></li>
                    <?php endif; ?>
                    <?php if ($recap['studios']): ?>
                        <li>Le studio de l'année : <strong><?= htmlspecialchars((string) array_key_first($recap['studios'])) ?></strong>, <?= recap_count(reset($recap['studios']), 'épisode') ?><?= $echo_rank('studios') ?></li>
                    <?php endif; ?>
                    <?php if ($recap['genres']): ?>
                        <li><strong><?= recap_count(count($recap['genres']), 'genre') ?></strong> au menu</li>
                    <?php endif; ?>
                </ul>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($comments['pile'] !== ''): ?>
        <!-- ══ Pile à lire ══ -->
        <section class="recap-section">
            <h2>La pile à lire</h2>
            <p class="recap-comment"><?= htmlspecialchars($comments['pile']) ?></p>
            <div class="recap-tiles">
                <div class="recap-tile"><span class="recap-tile-label">Tomes ajoutés à la collection</span><span class="recap-tile-value"><?= $figure($recap['added']) ?></span></div>
                <div class="recap-tile"><span class="recap-tile-label">Tomes de la collection lus</span><span class="recap-tile-value"><?= $figure($recap['owned_read']) ?></span></div>
            </div>
        </section>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($reviews): ?>
        <!-- ══ Critiques ══ -->
        <section class="recap-section">
            <h2>Ce que j'en ai pensé</h2>
            <p class="recap-comment">Mes critiques des séries lues ou vues cette année.</p>
            <div class="recap-series recap-reviews">
                <?php foreach (array_slice($reviews, 0, 6) as $s): ?>
                    <button type="button" class="recap-card" data-review-id="<?= htmlspecialchars($s['id']) ?>">
                        <img src="<?= htmlspecialchars($s['thumbnail']) ?>" alt="" width="52" height="72" loading="lazy">
                        <span class="recap-item-text">
                            <span class="recap-name--<?= $s['type'] ?>"><?= htmlspecialchars($s['name']) ?></span>
                            <span class="recap-excerpt"><?= htmlspecialchars($s['excerpt']) ?></span>
                        </span>
                    </button>
                <?php endforeach; ?>
            </div>
            <?php if (count($reviews) > 6): ?>
                <p class="recap-note">Les <?= count($reviews) ?> séries concernées sont dans la liste en bas de page, filtre « Avec critique ».</p>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php if ($trophies): ?>
        <!-- ══ Trophées ══ -->
        <section class="recap-section">
            <h2>Trophées débloqués</h2>
            <ul class="recap-trophies">
                <?php foreach ($trophies as [$emoji, $title, $text]): ?>
                    <li><span class="recap-trophy-emoji" aria-hidden="true"><?= $emoji ?></span><span><strong><?= htmlspecialchars($title) ?></strong><?= htmlspecialchars($text) ?></span></li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php endif; ?>

        <!-- ══ Toutes les séries ══ -->
        <section class="recap-section">
            <h2>Toutes les séries lues et visionnées</h2>
            <?php if ($comments['progress'] !== ''): ?><p class="recap-comment"><?= htmlspecialchars($comments['progress']) ?></p><?php endif; ?>
            <?php
            $filters = [
                'all'       => ['Toutes', count($recap['series'])],
                'manga'     => ['Mangas', count(array_filter($recap['series'], fn($s) => $s['type'] === 'manga'))],
                'anime'     => ['Animés', count(array_filter($recap['series'], fn($s) => $s['type'] === 'anime'))],
                'started'   => ['Débutées', $progress['started']],
                'continued' => ['Poursuivies', $progress['continued']],
                'finished'  => ['Finies', $progress['finished']],
                'stopped'   => ['Arrêtées', $progress['stopped']],
                'reread'    => ['Relues / revues', $progress['reread']],
                'favorite'  => ['Coups de cœur', count(array_filter($recap['series'], fn($s) => $s['favorite']))],
                'review'    => ['Avec critique', count($reviews)],
            ];
            ?>
            <div class="recap-filters" role="group" aria-label="Filtrer les séries">
                <?php foreach ($filters as $key => [$label, $count]): if ($count === 0) continue; ?>
                    <button type="button" class="recap-filter <?= $key === 'all' ? 'is-active' : '' ?>" data-recap-filter="<?= $key ?>" aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>"><?= $label ?> <strong><?= recap_number($count) ?></strong></button>
                <?php endforeach; ?>
            </div>
            <div class="recap-series" id="recap-series">
                <?php foreach ($recap['series'] as $s):
                    $tags = array_merge([$s['type']], $s['flags'], $s['favorite'] ? ['favorite'] : [], isset($reviews[$s['id']]) ? ['review'] : []); ?>
                    <button type="button" class="recap-card" data-series-id="<?= htmlspecialchars($s['id']) ?>" data-tags="<?= implode(' ', $tags) ?>">
                        <img src="<?= htmlspecialchars($s['thumbnail']) ?>" alt="" width="52" height="72" loading="lazy">
                        <span class="recap-item-text">
                            <span class="recap-name--<?= $s['type'] ?>"><?= htmlspecialchars($s['name']) ?><?= $s['favorite'] ? ' <span title="Coup de cœur">❤️</span>' : '' ?></span>
                            <?php if ($s['items'] > 0): ?>
                                <span><?= recap_items_text($s['type'] === 'manga' ? $s['items'] : 0, $s['type'] === 'anime' ? $s['items'] : 0) ?>, <?= recap_duration($s['minutes']) ?></span>
                            <?php endif; ?>
                            <span class="recap-flags">
                                <?php foreach ($s['flags'] as $flag): ?><span class="recap-flag recap-flag--<?= $flag ?>"><?= is_array($flag_labels[$flag]) ? $flag_labels[$flag][$s['type']] : $flag_labels[$flag] ?></span><?php endforeach; ?>
                            </span>
                        </span>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>

        <?php endif; ?>

        <!-- Modale de fiche « Personnalité » (auteur, éditeur, autre
             contributeur) : ouverte en JS depuis un lien "Nom (Rôle)" de la
             modale de détail série (assets/js/public.js,
             openPersonalityModalByName()), jamais une navigation vers
             personnalites.php — reste sur la page courante. Même structure
             que sur personnalites.php (l'annuaire lui-même). -->
        <div class="modal" id="personality-detail-modal">
            <div class="modal-content">
                <span class="close-modal" id="close-personality-detail-modal">&times;</span>
                <div class="personality-profile-header">
                    <img id="personality-modal-thumb" src="" alt="" class="personality-profile-thumb">
                    <div>
                        <h2 id="personality-modal-name"></h2>
                        <p class="personality-profile-roles" id="personality-modal-roles"></p>
                        <p class="personality-profile-count" id="personality-modal-count"></p>
                    </div>
                </div>
                <div class="personality-series-list" id="personality-modal-series"></div>
            </div>
        </div>

        <!-- Modale pour afficher les détails d'une série (réutilise le rendu et
             les scripts de la page d'accueil : mêmes ID, mêmes fonctions JS). -->
        <div class="modal" id="series-detail-modal">
            <div class="modal-content">
                <span class="close-modal" id="close-series-detail-modal">&times;</span>
                <h2 id="modal-series-title"></h2>
                <div id="modal-series-content" class="modal-scrollable-content">
                    <div class="modal-series-header">
                        <div class="modal-series-image-col">
                            <img id="modal-series-image" src="" alt="Image de la série" class="series-image">
                            <div id="modal-series-review-btn"></div>
                            <div id="modal-series-license-btn"></div>
                        </div>
                        <div class="modal-series-info">
                            <p id="modal-row-author"><strong>Auteur :</strong> <span id="modal-series-author"></span></p>
                            <p id="modal-row-publisher"><strong>Éditeur :</strong> <span id="modal-series-publisher"></span></p>
                            <p id="modal-row-contributors"><strong>Autres contributeurs :</strong> <span id="modal-series-other-contributors"></span></p>
                            <p id="modal-row-studios"><strong>Studios :</strong> <span id="modal-series-studios"></span></p>
                            <p id="modal-row-categories"><strong id="modal-label-categories">Catégories :</strong> <span id="modal-series-categories"></span></p>
                            <p><strong>Genres :</strong> <span id="modal-series-genres"></span></p>
                            <div class="series-stats" id="modal-series-stats"></div>
                            <div id="modal-series-badges"></div>
                        </div>
                    </div>
                    <h3 id="modal-volumes-title">Liste des tomes :</h3>
                    <ul class="volumes-list" id="modal-volumes-list"></ul>
                </div>
            </div>
        </div>

        <!-- Modale critique -->
        <div class="modal" id="review-detail-modal">
            <div class="modal-content">
                <span class="close-modal" id="close-review-detail-modal">&times;</span>
                <div class="review-modal-header">
                    <img id="review-modal-thumb" class="review-modal-thumb" src="" alt="">
                    <div class="review-modal-heading">
                        <h2 id="review-modal-title"></h2>
                        <p id="review-modal-author"></p>
                        <p id="review-modal-publisher"></p>
                        <p id="review-modal-categories"></p>
                    </div>
                </div>
                <div class="review-modal-actions">
                    <button type="button" id="review-modal-back" class="button button-ext">← Retour à la série</button>
                </div>
                <div id="review-modal-body" class="review-modal-body review-rendered"></div>
                <p id="review-modal-credit" class="review-modal-credit"></p>
            </div>
        </div>

        <!-- Modale licence -->
        <div class="modal" id="license-detail-public-modal">
            <div class="modal-content">
                <span class="close-modal" id="close-license-detail-public-modal">&times;</span>
                <div class="license-public-header">
                    <span class="license-public-icon">📚</span>
                    <h2 id="license-public-title"></h2>
                </div>
                <div id="license-public-list" class="license-public-list">
                    <p class="reviews-empty">Chargement…</p>
                </div>
            </div>
        </div>
    </div>

    <?php
    // Modale « Qui suis-je ? » (le fragment filtre lui-même selon la visibilité).
    $profil_data = $data;
    require 'includes/public-profil-modal.php';
    ?>

    <!-- Éléments factices attendus par public.js (cf. historique.php). -->
    <div id="series-list" style="display:none !important;"></div>
    <div class="loading-spinner" id="loading-spinner" style="display:none !important;"></div>

    <button id="back-to-top" title="Retour en haut">↑</button>

    <script>
        // Séries visibles publiquement, décorées comme sur l'accueil : alimente
        // la modale de détail et ses boutons Critique/Licence.
        window.allSeriesData = <?= json_encode(array_values(array_map(function ($s) use ($public_series_licenses, $public_review_ids) {
            $s = decorate_series_for_display($s);
            $s['has_review'] = isset($public_review_ids[$s['id']]);
            $lic = $public_series_licenses[$s['id']] ?? null;
            $s['has_license']  = $lic !== null;
            $s['license_id']   = $lic['license_id'] ?? '';
            $s['license_name'] = $lic['license_name'] ?? '';
            return $s;
        }, $visible_data))) ?>;
        window.seriesData = window.allSeriesData;
        window.reviewsPublic  = <?= json_encode($reviews_public) ?>;
        window.licensesPublic = true;
        window.seriesTypes = <?= json_encode(series_types_for_js(), JSON_UNESCAPED_UNICODE) ?>;
    </script>
    <?= asset_js_tag('assets/js/admin/main.js') ?>
    <?= asset_js_tag('assets/js/public.js') ?>
    <?= asset_js_tag('assets/js/recapitulatif.js') ?>
</body>
</html>
