<?php
// ──────────────────────────────────────────────────────────────────────────────
// fonctions/recap.php — Calculs et commentaires du récapitulatif annuel
// ──────────────────────────────────────────────────────────────────────────────
// Alimente recapitulatif.php. Lecture seule : tout est recalculé à la volée
// depuis les dates de lecture/visionnage (read_at), rien n'est stocké. Toutes
// les années passées restent donc disponibles, et une date corrigée après coup
// se répercute d'elle-même.
//
// Limites des données, à garder en tête :
//   - un tome/épisode terminé sans date, ou daté d'une journée d'ajout en
//     masse, n'est compté dans aucune année : on sait qu'il est lu, pas quand ;
//   - l'abandon d'une série n'est pas daté : il est rattaché à l'année de son
//     dernier tome lu / épisode vu ;
//   - seule la DERNIÈRE relecture / le dernier revisionnage est daté.
//
// Attend includes/helpers.php et fonctions/stats_compute.php (durées).
// ──────────────────────────────────────────────────────────────────────────────

// Seuils au-delà desquels une journée est considérée comme un ajout en masse
// (import, rattrapage de saisie) et non comme une vraie journée de lecture :
// plus de temps d'activité que d'heures éveillées, ou trop de tomes entrés en
// collection le même jour. Ces journées sont totalement écartées du bilan.
const RECAP_MAX_DAY_MINUTES = 16 * 60;
const RECAP_MAX_DAY_ADDED   = 60;

// ── Dates ─────────────────────────────────────────────────────────────────────

/** Jour (AAAA-MM-JJ) d'une date stockée, ou '' si elle est absente ou invalide. */
function recap_day($value): string {
    $value = trim((string) $value);
    return preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? substr($value, 0, 10) : '';
}

function recap_month_names(): array {
    return [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet',
            'août', 'septembre', 'octobre', 'novembre', 'décembre'];
}

function recap_weekday_names(): array {
    return [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
}

/** « 1er mars », « 12 mars ». */
function recap_format_day(string $day): string {
    $n = (int) substr($day, 8, 2);
    return ($n === 1 ? '1er' : $n) . ' ' . (recap_month_names()[(int) substr($day, 5, 2)] ?? '');
}

/** Date de la dernière relecture / du dernier revisionnage, ou ''. */
function recap_reread_day(array $series): string {
    return is_anime($series)
        ? ((int) ($series['rewatch_count'] ?? 0) > 0 ? recap_day($series['rewatch_last_date'] ?? '') : '')
        : ((int) ($series['reread_count'] ?? 0) > 0 ? recap_day($series['reread_last_date'] ?? '') : '');
}

/** Durée retenue pour un tome / un épisode de la série. */
function recap_item_minutes(array $series, array $options): float {
    static $settings = null;
    $settings ??= ['manga' => stats_get_settings($options), 'anime' => stats_get_anime_settings($options)];
    return is_anime($series)
        ? stats_anime_episode_minutes($series, $settings['anime'])
        : stats_series_averages($series, $settings['manga'])['minutes'];
}

/** Tome de manga possédé (les séries « lues ailleurs » n'entrent pas dans la pile). */
function recap_is_owned_manga(array $series): bool {
    return !is_anime($series) && empty($series['read_elsewhere']);
}

/**
 * Journées d'ajout en masse, toutes années confondues :
 *   'read'  => [jour => nombre de tomes/épisodes lus écartés]
 *   'added' => [jour => nombre de tomes ajoutés écartés]
 * Une journée de lectures écartée écarte aussi ses ajouts (import initial).
 */
function recap_bulk_days(array $series_list, array $options): array {
    $minutes = $items = $added = [];
    foreach ($series_list as $series) {
        $done  = type_vocab(series_type($series), 'done');
        $each  = recap_item_minutes($series, $options);
        $owned = recap_is_owned_manga($series);
        foreach ($series['volumes'] ?? [] as $v) {
            $day = recap_day($v['added_at'] ?? '');
            if ($owned && $day !== '') $added[$day] = ($added[$day] ?? 0) + 1;
            if (($v['status'] ?? '') !== $done) continue;
            $day = recap_day($v['read_at'] ?? '');
            if ($day === '') continue;
            $minutes[$day] = ($minutes[$day] ?? 0) + $each;
            $items[$day]   = ($items[$day] ?? 0) + 1;
        }
    }
    $read = array_filter($items, fn($day) => $minutes[$day] > RECAP_MAX_DAY_MINUTES, ARRAY_FILTER_USE_KEY);
    return [
        'read'  => $read,
        'added' => array_filter($added, fn($n, $day) => $n > RECAP_MAX_DAY_ADDED || isset($read[$day]), ARRAY_FILTER_USE_BOTH),
    ];
}

/**
 * Années consultables, de la plus récente à la plus ancienne : toutes les
 * années révolues ayant une activité, plus l'année en cours à partir de
 * décembre (avant, un bilan n'aurait pas grand sens).
 */
function recap_years(array $series_list, array $bulk, ?string $today = null): array {
    $today   = $today ?? date('Y-m-d');
    $current = (int) substr($today, 0, 4);
    $max     = (int) substr($today, 5, 2) === 12 ? $current : $current - 1;

    $years = [];
    foreach ($series_list as $series) {
        $done = type_vocab(series_type($series), 'done');
        $days = [recap_reread_day($series)];
        foreach ($series['volumes'] ?? [] as $v) {
            if (($v['status'] ?? '') === $done) $days[] = recap_day($v['read_at'] ?? '');
        }
        foreach ($days as $i => $day) {
            $year = (int) $day;
            if ($year > 0 && $year <= $max && ($i === 0 || !isset($bulk['read'][$day]))) $years[$year] = true;
        }
    }
    krsort($years);
    return array_keys($years);
}

// ── Calcul ────────────────────────────────────────────────────────────────────

/** Bilan complet d'une année, sur les séries fournies (déjà filtrées par visibilité). */
function recap_compute(array $series_list, array $options, int $year, array $bulk): array {
    $prefix = sprintf('%04d-', $year);

    $r = [
        'year'     => $year,
        // Par collection : séries avancées, tomes/épisodes, minutes
        'types'    => array_fill_keys(series_type_keys(), ['series' => 0, 'items' => 0, 'minutes' => 0.0]),
        'months'   => array_fill(1, 12, array_fill_keys(series_type_keys(), ['items' => 0, 'minutes' => 0.0])),
        'weekdays' => array_fill(1, 7, 0.0),
        'progress' => ['started' => 0, 'continued' => 0, 'finished' => 0, 'stopped' => 0, 'reread' => 0],
        'one_shot' => 0,   // débutées ET finies dans l'année
        'added'    => 0,   // tomes de manga entrés en collection
        'owned_read' => 0, // tomes de manga possédés lus (à comparer aux ajouts)
        'series'   => [],
    ];
    $days = $genres = $authors = $studios = [];
    $first = $last = null;

    foreach ($series_list as $series) {
        $type     = series_type($series);
        $is_anime = is_anime($series);
        $done     = type_vocab($type, 'done');
        $minutes  = recap_item_minutes($series, $options);
        $owned_manga = recap_is_owned_manga($series);

        $items = 0;
        $before = false; // lectures antérieures à l'année (ou à la date inconnue)
        $last_day = '';  // toutes années confondues
        foreach ($series['volumes'] ?? [] as $v) {
            $added = recap_day($v['added_at'] ?? '');
            if ($owned_manga && str_starts_with($added, $prefix) && !isset($bulk['added'][$added])) $r['added']++;
            if (($v['status'] ?? '') !== $done) continue;

            $day = recap_day($v['read_at'] ?? '');
            if ($day > $last_day) $last_day = $day;
            // Saisie en masse : lu « un jour », donc avant le reste de l'année.
            $is_bulk = isset($bulk['read'][$day]);
            if ($day < $prefix || ($is_bulk && str_starts_with($day, $prefix))) $before = true; // couvre aussi la date vide
            if ($is_bulk || !str_starts_with($day, $prefix)) continue;

            $items++;
            if ($owned_manga) $r['owned_read']++;
            $month = (int) substr($day, 5, 2);
            if (isset($r['months'][$month])) {
                $r['months'][$month][$type]['items']++;
                $r['months'][$month][$type]['minutes'] += $minutes;
            }
            $r['weekdays'][(int) date('N', strtotime($day))] += $minutes;
            $days[$day]['minutes'] = ($days[$day]['minutes'] ?? 0) + $minutes;
            $days[$day][$type]     = ($days[$day][$type] ?? 0) + 1;

            $when = (string) $v['read_at'];
            if ($first === null || $when < $first['when']) $first = ['when' => $when, 'day' => $day, 'name' => $series['name'], 'id' => $series['id'], 'type' => $type];
            if ($last === null || $when >= $last['when'])  $last  = ['when' => $when, 'day' => $day, 'name' => $series['name'], 'id' => $series['id'], 'type' => $type];
        }

        $reread = str_starts_with(recap_reread_day($series), $prefix);
        if ($items === 0 && !$reread) continue;

        $flags = [];
        if ($items > 0) {
            $time = $items * $minutes;
            $r['types'][$type]['series']++;
            $r['types'][$type]['items']   += $items;
            $r['types'][$type]['minutes'] += $time;

            $flags[] = $before ? 'continued' : 'started';
            // L'état final n'est attribué qu'à l'année de la dernière activité.
            if (str_starts_with($last_day, $prefix)) {
                $status = series_reading_status($series);
                if ($status === 'completed') $flags[] = 'finished';
                if ($status === 'abandoned') $flags[] = 'stopped';
            }
            if (!$before && in_array('finished', $flags, true)) $r['one_shot']++;

            foreach (stats_clean_list($series['genres'] ?? []) as $g) $genres[$g] = ($genres[$g] ?? 0) + $time;
            if ($is_anime) {
                foreach (stats_clean_list($series['studios'] ?? []) as $s) $studios[$s] = ($studios[$s] ?? 0) + $items;
            } else {
                $names = array_column(series_contributors_by_role($series, 'auteur'), 'name');
                foreach (stats_clean_list($names) as $a) $authors[$a] = ($authors[$a] ?? 0) + $items;
            }
        }
        if ($reread) $flags[] = 'reread';
        foreach ($flags as $flag) $r['progress'][$flag]++;

        $r['series'][] = [
            'id'        => $series['id'],
            'name'      => $series['name'],
            'type'      => $type,
            'thumbnail' => series_thumbnail($series),
            'favorite'  => !empty($series['favorite']),
            'items'     => $items,
            'minutes'   => $items * $minutes,
            'flags'     => $flags,
            // Dernière activité de la série dans cette année-là ?
            'is_latest' => $reread || str_starts_with($last_day, $prefix),
        ];
    }

    // Les séries qui ont le plus occupé l'année d'abord.
    usort($r['series'], fn($a, $b) => [$b['minutes'], $b['items']] <=> [$a['minutes'], $a['items']] ?: strcasecmp($a['name'], $b['name']));
    arsort($genres);
    arsort($authors);
    arsort($studios);
    ksort($days);

    $r['items']       = array_sum(array_column($r['types'], 'items'));
    $r['touched']     = array_sum(array_column($r['types'], 'series'));
    $r['minutes']     = array_sum(array_column($r['types'], 'minutes'));
    $r['genres']      = $genres;
    $r['authors']     = $authors;
    $r['studios']     = $studios;
    $r['first']       = $first;
    $r['last']        = $last;
    $r['active_days'] = count($days);

    // ── Mois : le plus et le moins chargé ────────────────────────────────────
    $month_minutes = array_map(fn($m) => array_sum(array_column($m, 'minutes')), $r['months']);
    $r['peak_month']    = $r['minutes'] > 0 ? array_search(max($month_minutes), $month_minutes, true) : null;
    $r['active_months'] = count(array_filter($month_minutes));
    $r['peak_weekday']  = $r['minutes'] > 0 ? array_search(max($r['weekdays']), $r['weekdays'], true) : null;

    // ── Journées écartées : [nombre de jours, nombre de tomes/épisodes] ──────
    $skipped = array_filter($bulk['read'], fn($day) => str_starts_with($day, $prefix), ARRAY_FILTER_USE_KEY);
    $r['bulk'] = ['days' => count($skipped), 'items' => array_sum($skipped)];

    // ── Journée record et plus longue série de jours d'affilée ───────────────
    $r['record_day'] = null;
    $r['streak']     = ['days' => 0, 'from' => '', 'to' => ''];
    $run = 0; $run_from = ''; $previous = '';
    foreach ($days as $day => $info) {
        if ($r['record_day'] === null || $info['minutes'] > $r['record_day']['minutes']) {
            $r['record_day'] = ['day' => $day] + $info;
        }
        $consecutive = $previous !== '' && date('Y-m-d', strtotime($previous . ' +1 day')) === $day;
        $run = $consecutive ? $run + 1 : 1;
        if (!$consecutive) $run_from = $day;
        if ($run > $r['streak']['days']) $r['streak'] = ['days' => $run, 'from' => $run_from, 'to' => $day];
        $previous = $day;
    }
    $r['month_minutes'] = $month_minutes;
    $r['has_new_year'] = isset($days[$prefix . '01-01']);
    $r['has_nye']      = isset($days[$prefix . '12-31']);

    return $r;
}

/**
 * Repères toutes années confondues, pour que les commentaires d'une année
 * fassent écho au reste. $recaps : bilans de toutes les années disponibles ;
 * l'année en cours, incomplète, est exclue des moyennes et des records.
 */
function recap_global(array $series_list, array $recaps, int $current_year): array {
    $genres = $authors = $studios = [];
    foreach ($series_list as $series) {
        foreach (stats_clean_list($series['genres'] ?? []) as $g) $genres[$g] = ($genres[$g] ?? 0) + 1;
    }
    $weekdays = array_fill(1, 7, 0.0);
    $months   = array_fill(1, 12, 0.0);
    $by_year  = [];
    foreach ($recaps as $recap) {
        foreach ($recap['authors'] as $k => $n) $authors[$k] = ($authors[$k] ?? 0) + $n;
        foreach ($recap['studios'] as $k => $n) $studios[$k] = ($studios[$k] ?? 0) + $n;
        foreach ($recap['weekdays'] as $k => $n) $weekdays[$k] += $n;
        foreach ($recap['month_minutes'] as $k => $n) $months[$k] += $n;
        if ($recap['minutes'] > 0 && $recap['year'] < $current_year) $by_year[$recap['year']] = $recap['minutes'];
    }
    arsort($genres);
    return [
        'genres'   => $genres,   // genre => nombre de séries de la collection
        'authors'  => $authors,
        'studios'  => $studios,
        'weekday'  => array_sum($weekdays) > 0 ? array_search(max($weekdays), $weekdays, true) : null,
        'month'    => array_sum($months) > 0 ? array_search(max($months), $months, true) : null,
        'by_year'  => $by_year,  // année => minutes
    ];
}

/** Rang (1 = premier) d'une clé dans un classement ; à égalité, même rang. */
function recap_rank(array $scores, string $key): int {
    return 1 + count(array_filter($scores, fn($n) => $n > ($scores[$key] ?? 0)));
}

// ── Mise en forme ─────────────────────────────────────────────────────────────

/** Nombre à la française (espace insécable pour les milliers). */
function recap_number($n): string {
    return number_format((float) $n, 0, ',', "\u{00A0}");
}

/** Nombre accordé : recap_count(3, 'tome') → « 3 tomes ». */
function recap_count(int $n, string $singular, ?string $plural = null): string {
    return recap_number($n) . "\u{00A0}" . ($n > 1 ? ($plural ?? $singular . 's') : $singular);
}

/** Durée compacte : « 45 min », « 7 h 30 », « 212 h ». */
function recap_duration(float $minutes): string {
    $minutes = (int) round($minutes);
    if ($minutes < 60) return $minutes . "\u{00A0}min";
    $hours = intdiv($minutes, 60);
    $rest  = $minutes % 60;
    // Les minutes n'apportent plus rien passé une dizaine d'heures.
    if ($hours >= 10) return recap_number(round($minutes / 60)) . "\u{00A0}h";
    return $hours . "\u{00A0}h" . ($rest > 0 ? "\u{00A0}" . sprintf('%02d', $rest) : '');
}

/** « 12 tomes et 3 épisodes », en omettant ce qui vaut zéro. */
function recap_items_text(int $manga, int $anime): string {
    $parts = [];
    if ($manga > 0) $parts[] = recap_count($manga, 'tome');
    if ($anime > 0) $parts[] = recap_count($anime, 'épisode');
    return implode(' et ', $parts);
}

// ── Commentaires ──────────────────────────────────────────────────────────────
// Pour chaque emplacement, on réunit toutes les phrases VRAIES cette année-là,
// puis on retient celle qui a servi il y a le plus longtemps (jamais servie en
// premier). recap_stories() parcourt les années de la plus ancienne à la plus
// récente : deux années de suite ne partagent une phrase que si une seule
// convient. Aucun hasard : la page affiche le même texte à chaque visite.
//
// AJOUTER UNE PHRASE = ajouter une entrée au tableau voulu. Sa clé l'identifie
// d'une année à l'autre, elle doit être unique dans son emplacement.
//
// Ton : première personne (c'est l'admin qui parle à ses visiteurs), sans
// accord en genre le concernant.

/** Retient une phrase parmi $options ([clé => phrase]) et mémorise ce choix. */
function recap_choose(array &$memory, string $slot, int $year, array $options) {
    if (!$options) return '';
    $best = null;
    foreach (array_keys($options) as $i => $key) {
        // Ancienneté d'usage d'abord, puis ordre propre à l'année.
        $score = [$memory[$slot][$key] ?? 0, md5($slot . $key . $year)];
        if ($best === null || $score < $best[0]) $best = [$score, $key];
    }
    $memory[$slot][$best[1]] = $year;
    return $options[$best[1]];
}

/** Textes de toutes les années : [année => ['persona' => [...], 'comments' => [...]]]. */
function recap_stories(array $recaps, array $global, int $current_year): array {
    ksort($recaps);
    $memory = $stories = [];
    foreach ($recaps as $year => $r) {
        // Pas de comparaison tant que l'année n'est pas finie.
        $previous = $year < $current_year ? ($recaps[$year - 1] ?? null) : null;
        if ($previous !== null && $previous['minutes'] <= 0) $previous = null;
        $stories[$year] = [
            'persona'  => recap_choose($memory, 'persona', $year, recap_personas($r, $previous)),
            'comments' => recap_comments($memory, $r, $previous, $global, $year < $current_year),
        ];
    }
    return $stories;
}

/** Profils qui correspondent à l'année : [clé => [emoji, titre, texte]]. */
function recap_personas(array $r, ?array $previous): array {
    $minutes = $r['minutes'];
    if ($minutes <= 0) {
        return ['nostalgie' => ['🕰️', 'Nostalgie pure', 'Rien de neuf cette année : uniquement des retrouvailles avec de vieilles connaissances.']];
    }
    $p       = $r['progress'];
    $touched = $r['touched'];
    $top     = $r['series'][0];
    $share   = $top['minutes'] / $minutes;
    $manga   = $r['types']['manga']['minutes'] / $minutes;
    $weekend = ($r['weekdays'][6] + $r['weekdays'][7]) / $minutes;
    $ratio   = $previous ? $minutes / $previous['minutes'] : 1;
    $season  = fn(int ...$months) => array_sum(array_map(fn($m) => $r['month_minutes'][$m], $months)) / $minutes;
    $peak    = $r['month_minutes'][$r['peak_month']] / $minutes;
    $month   = recap_month_names()[$r['peak_month']];
    $record  = $r['record_day']['minutes'] ?? 0;

    $all = [
        'obsession'  => [$touched >= 3 && $share >= 0.4, '🎯', 'Obsession assumée', 'À elle seule, la série « ' . $top['name'] . ' » a englouti ' . round($share * 100) . ' % de mon temps. Aucun regret.'],
        'metronome'  => [$r['streak']['days'] >= 21, '⏱️', 'Régularité de métronome', $r['streak']['days'] . ' jours d\'affilée sans décrocher. Le brossage de dents n\'a qu\'à bien se tenir.'],
        'envol'      => [$ratio >= 1.5, '🚀', 'Décollage immédiat', recap_number(round(($ratio - 1) * 100)) . ' % de temps en plus qu\'en ' . ($r['year'] - 1) . '. La gravité n\'a rien pu faire.'],
        'ralenti'    => [$ratio <= 0.6, '🐢', 'Année au ralenti', 'Après ' . ($r['year'] - 1) . ', il fallait bien souffler. Rien ne sert de courir.'],
        'marathon'   => [$record >= 480, '🏃', 'Adepte du marathon', recap_duration($record) . ' en une seule journée, le ' . recap_format_day($r['record_day']['day'] ?? '') . '. Sans ravitaillement officiel.'],
        'nouveautes' => [$touched >= 5 && $p['started'] / max(1, $touched) >= 0.75, '🌱', 'Soif de nouveauté', recap_count($p['started'], 'série débutée', 'séries débutées') . '. Un premier chapitre, ça n\'engage à rien. En théorie.'],
        'fidelite'   => [$touched >= 4 && $p['continued'] / max(1, $touched) >= 0.5, '🤝', 'Fidélité à toute épreuve', recap_count($p['continued'], 'série retrouvée', 'séries retrouvées') . ' là où l\'histoire s\'était arrêtée. On n\'abandonne pas les copains.'],
        'fins'       => [$p['finished'] >= 5 && $p['finished'] / max(1, $touched) >= 0.6, '🎬', "Chasse aux mots «\u{00A0}fin\u{00A0}»", recap_count($p['finished'], 'série menée', 'séries menées') . ' jusqu\'au générique. Une histoire commencée est une histoire terminée, ou presque.'],
        'pages'      => [$manga >= 0.75, '📚', 'Le nez dans les pages', 'L\'écran a pris la poussière, pas les étagères.'],
        'ecran'      => [$manga <= 0.25, '📺', 'Les yeux sur l\'écran', 'Un épisode, puis un autre, puis tiens, il est trois heures du matin.'],
        'weekend'    => [$weekend >= 0.45, '🛋️', 'Force tranquille du week-end', 'La semaine pour récupérer, le samedi et le dimanche pour les choses sérieuses.'],
        'semaine'    => [$weekend <= 0.2, '🌙', 'Les soirs de semaine', 'Le week-end, c\'est relâche. Le mardi soir, en revanche…'],
        'curiosite'  => [count($r['genres']) >= 12, '🎨', 'Curiosité sans frontières', recap_count(count($r['genres']), 'genre différent', 'genres différents') . ' au compteur : difficile de faire plus varié.'],
        'eclair'     => [$peak >= 0.35, '🌋', 'Éruption soudaine', 'Une année plutôt calme, puis ' . $month . ' est arrivé : ' . round($peak * 100) . ' % de mon temps à lui seul.'],
        'ete'        => [$season(6, 7, 8) >= 0.4, '☀️', 'L\'été à l\'ombre', round($season(6, 7, 8) * 100) . ' % de mon temps entre juin et août. Le bronzage attendra.'],
        'hiver'      => [$season(12, 1, 2) >= 0.4, '❄️', 'Hibernation réussie', round($season(12, 1, 2) * 100) . ' % de mon temps entre décembre et février. Merci le plaid.'],
        'endurance'  => [$r['active_months'] === 12, '🗓️', 'Toute l\'année sur le pont', 'Douze mois, pas un seul de relâche. L\'assiduité, la vraie.'],
        'equilibre'  => [$manga >= 0.4 && $manga <= 0.6, '⚖️', 'Équilibre parfait', 'Un peu de papier, un peu d\'écran, et beaucoup de bonnes histoires.'],
    ];
    $matching = array_map(fn($x) => array_slice($x, 1), array_filter($all, fn($x) => $x[0]));
    // Profils passe-partout, pour varier quand peu d'autres conviennent.
    if (count($matching) < 3) {
        $matching += [
            'errance'   => ['🧭', 'Au fil des envies', 'Pas de plan, pas de programme : juste l\'histoire suivante.'],
            'gourmande' => ['🍜', 'Menu dégustation', recap_count($touched, 'série goûtée', 'séries goûtées') . ' cette année. On en reprendrait bien une portion.'],
            'evasion'   => ['🎒', 'Évasion à domicile', recap_duration($minutes) . ' passées ailleurs, sans jamais faire de valise.'],
        ];
    }
    return $matching;
}

/** Commentaires de la page, par section. Chaîne vide = rien à dire. */
function recap_comments(array &$memory, array $r, ?array $previous, array $global, bool $finished): array {
    $year   = $r['year'];
    $p      = $r['progress'];
    $hours  = $r['minutes'] / 60;
    $pick   = function (string $slot, array $options) use (&$memory, $year) {
        return recap_choose($memory, $slot, $year, $options);
    };
    $c = array_fill_keys(['volume', 'time', 'months', 'rhythm', 'top', 'progress', 'pile', 'genres', 'bulk'], '');

    // ── Journées d'ajout en masse, écartées du bilan ─────────────────────────
    if ($r['bulk']['days'] > 0) {
        $n    = recap_number($r['bulk']['items']);
        $days = $r['bulk']['days'] > 1 ? $r['bulk']['days'] . ' journées' : 'une journée';
        $c['bulk'] = $pick('bulk', [
            'faille'  => "Ne sont pas comptés ici : $n tomes et épisodes enregistrés en $days. Du rattrapage de saisie, à moins d'une faille temporelle.",
            'scribe'  => "$n tomes et épisodes saisis en $days ont été mis de côté : ma vitesse de lecture a des limites, celle de mon clavier moins.",
            'arbitre' => "Après visionnage de la vidéo, l'arbitre refuse $n tomes et épisodes validés en $days. Ajout en masse, décision sans appel.",
        ]);
    }
    if ($r['minutes'] <= 0) return $c;

    // ── Volume : année précédente, records, poids dans l'ensemble ────────────
    $o = [];
    $years_known = count($global['by_year']);
    if ($finished && $years_known >= 3) {
        if ($r['minutes'] >= max($global['by_year'])) $o['record'] = 'Record absolu : aucune autre année n\'a fait mieux.';
        if ($r['minutes'] <= min($global['by_year'])) $o['plancher'] = 'L\'année la plus calme de toutes. Il en fallait bien une.';
        $total_share = round($r['minutes'] / array_sum($global['by_year']) * 100);
        if ($total_share >= 30) $o['poids'] = "À elle seule, elle pèse $total_share % de tout le temps passé, toutes années confondues.";
    }
    if ($previous !== null) {
        $ratio = $r['minutes'] / $previous['minutes'];
        $py    = $previous['year'];
        $o += match (true) {
            $ratio >= 2    => ['x2a' => "Plus du double du temps passé en $py. Quelqu'un a retrouvé l'appétit.", 'x2b' => "$py n'était visiblement qu'un échauffement."],
            $ratio >= 1.15 => ['plusa' => "Mieux qu'en $py, et sans forcer.", 'plusb' => "La courbe monte par rapport à $py. Les étagères aussi.", 'plusc' => "$py est battue. Désolé, $py."],
            $ratio > 0.85  => ['egala' => "Presque le même rythme qu'en $py : une affaire qui roule.", 'egalb' => "Comme en $py, à peu de chose près. On ne change pas une équipe qui gagne."],
            $ratio > 0.5   => ['moinsa' => "Un peu plus calme que $py. Il paraît que le soleil existe.", 'moinsb' => "$py avait placé la barre haut, on dira que c'était du repos."],
            default        => ['moitiea' => "Bien loin de $py. La vraie vie a dû s'en mêler.", 'moitieb' => "Petite année après $py : la qualité plutôt que la quantité."],
        };
    }
    if (count($o) < 2) {
        $o += match (true) {
            $r['items'] >= 300 => ['grosa' => 'Et oui, il m\'arrive aussi de dormir.', 'grosb' => 'À ce stade, c\'est presque un métier.'],
            $r['items'] >= 80  => ['moyena' => 'Un très joli tableau de chasse.', 'moyenb' => 'De quoi alimenter quelques longues conversations.'],
            default            => ['petita' => 'Peu, mais bien choisi.', 'petitb' => 'Une année en douceur, chaque chapitre savouré.'],
        };
    }
    $c['volume'] = $pick('volume', $o);

    // ── Temps : une équivalence parlante (au moins deux fois l'unité) ────────
    $o = [];
    foreach ([
        'tokyo'     => [14,    'De quoi faire %s vols Paris-Tokyo, sans le décalage horaire.'],
        'anneaux'   => [11.5,  'Soit %s fois la trilogie du Seigneur des anneaux en version longue.'],
        'travail'   => [35,    'L\'équivalent de %s semaines de travail à 35 heures. Bien mieux employées.'],
        'nuits'     => [8,     'Autant que %s nuits complètes. Le sommeil, c\'est surfait.'],
        'tgv'       => [3.25,  '%s trajets Paris-Marseille en TGV, et pas une minute de retard.'],
        'sorcier'   => [19.65, 'Assez pour revoir %s fois tous les films Harry Potter.'],
        'foot'      => [1.5,   '%s matchs de football, sans une seule simulation.'],
        'lune'      => [76,    '%s allers simples vers la Lune à la vitesse d\'Apollo 11.'],
        'marathon'  => [4.5,   'Le temps de courir %s marathons. Chacun son sport.'],
        'pates'     => [1 / 6, '%s casseroles de pâtes al dente, à dix minutes la cuisson.'],
        'lessive'   => [2,     '%s lessives auraient pu tourner pendant ce temps. Certaines l\'ont peut-être fait.'],
    ] as $key => [$unit, $text]) {
        if ($hours / $unit >= 2) $o[$key] = sprintf($text, recap_number(floor($hours / $unit)));
    }
    if (count($global['by_year']) >= 2 && $finished) {
        $average = array_sum($global['by_year']) / count($global['by_year']) / 60;
        if ($hours >= 1.2 * $average)     $o['moyenne+'] = 'Ma moyenne annuelle est de ' . recap_duration($average * 60) . '. Cette année la tire nettement vers le haut.';
        elseif ($hours <= 0.8 * $average) $o['moyenne-'] = 'Un peu sous ma moyenne annuelle, qui est de ' . recap_duration($average * 60) . '. Ça arrive aux meilleurs.';
    }
    $c['time'] = $pick('time', $o ?: ['peu' => 'À peine de quoi remplir une soirée : il reste de la marge.']);

    // ── Mois : le sommet, puis les mois vides ────────────────────────────────
    $peak  = $r['peak_month'];
    $month = recap_month_names()[$peak];
    $o = match (true) {
        in_array($peak, [12, 1, 2], true)  => ['hivera' => 'Plaid, boisson chaude, et le reste attendra.', 'hiverb' => 'Dehors il faisait froid, c\'est une excuse recevable.'],
        in_array($peak, [6, 7, 8], true)   => ['etea' => 'Pendant que d\'autres allaient à la plage.', 'eteb' => 'Volets fermés, ventilateur allumé, programme chargé.'],
        in_array($peak, [9, 10, 11], true) => ['automnea' => 'Quand les feuilles tombent, les pages tournent.', 'automneb' => 'La rentrée, version canapé.'],
        default                            => ['printempsa' => 'Le printemps, saison des bourgeons et des chapitres.', 'printempsb' => 'Les oiseaux chantaient, paraît-il.'],
    };
    if (count($global['by_year']) >= 2) {
        if ($peak === $global['month']) $o['echo'] = 'C\'est aussi mon mois le plus chargé toutes années confondues : une vraie tradition.';
        elseif ($global['month'])       $o['surprise'] = 'D\'habitude, c\'est plutôt ' . recap_month_names()[$global['month']] . ' qui tient ce rôle.';
    }
    $c['months'] = 'Le sommet de l\'année : ' . $month . '. ' . $pick('months', $o);
    $quiet = 12 - $r['active_months'];
    if ($quiet === 0 || $finished) {
        $c['months'] .= ' ' . $pick('quiet', match (true) {
            $quiet >= 6 => ['silence' => "Et $quiet mois de silence radio, pour le suspense.", 'jachere' => "Les $quiet mois sans rien ? De la jachère."],
            $quiet > 1  => ['vides' => "$quiet mois sont restés vides, personne n'est parfait.", 'pause' => "$quiet mois de pause au total, bien mérités."],
            $quiet === 1 => ['un' => 'Un seul mois est resté vide. On ne lui en veut pas.', 'unb' => 'Onze mois sur douze : si près du sans-faute.'],
            default     => ['aucun' => 'Et pas un seul mois sans activité !', 'aucunb' => 'Et aucun mois vide : sans-faute.'],
        });
    }

    // ── Rythme : jour préféré, habitudes, week-end contre semaine ────────────
    $day  = $r['peak_weekday'];
    $name = recap_weekday_names()[$day];
    $o = [
        1 => ['lun1' => 'Le lundi ! Il fallait bien une raison de l\'aimer.', 'lun2' => 'Le lundi, pour faire passer la pilule.'],
        2 => ['mar1' => 'Le mardi, ce jour dont personne ne parle jamais. Justice est rendue.', 'mar2' => 'Le mardi : le lundi est passé, ça se fête.'],
        3 => ['mer1' => 'Le mercredi, comme au temps des dessins animés du matin.', 'mer2' => 'Le mercredi, pile au milieu : l\'équilibre.'],
        4 => ['jeu1' => 'Le jeudi, antichambre du week-end.', 'jeu2' => 'Le jeudi. Le vendredi était sûrement trop loin.'],
        5 => ['ven1' => 'Le vendredi : le week-end commence quand on le décide.', 'ven2' => 'Le vendredi soir, tout est permis, même un épisode de plus.'],
        6 => ['sam1' => 'Le samedi, évidemment. À quoi d\'autre sert un week-end ?', 'sam2' => 'Le samedi : les courses attendront bien dimanche.'],
        7 => ['dim1' => 'Le dimanche, jour du repos et du tome suivant.', 'dim2' => 'Le dimanche, meilleur remède connu à l\'approche du lundi.'],
    ][$day];
    if (count($global['by_year']) >= 2 && $global['weekday']) {
        if ($day === $global['weekday']) $o['echo'] = "Le $name, comme presque toujours : c'est mon jour favori toutes années confondues.";
        else $o['surprise'] = "Le $name, pour changer : d'ordinaire, c'est le " . recap_weekday_names()[$global['weekday']] . ' qui l\'emporte.';
    }
    $weekend = ($r['weekdays'][6] + $r['weekdays'][7]) / $r['minutes'];
    if ($weekend >= 0.45) $o['weekend'] = 'Le samedi et le dimanche concentrent ' . round($weekend * 100) . ' % du temps. La semaine, c\'est l\'échauffement.';
    if ($weekend <= 0.2)  $o['semaine'] = 'Le week-end ne pèse que ' . round($weekend * 100) . ' % du temps. Il devait faire beau.';
    if (min($r['weekdays']) > 0 && max($r['weekdays']) <= 1.5 * min($r['weekdays'])) $o['stable'] = "Le $name, d'une courte tête : tous les jours se valent, ou presque.";
    if ($day !== 1 && $r['weekdays'][1] <= min($r['weekdays'])) $o['lundi'] = "Le $name en tête, le lundi bon dernier. Le lundi reste le lundi.";
    $c['rhythm'] = $pick('rhythm', $o);

    // ── Podium ───────────────────────────────────────────────────────────────
    $top = $r['series'][0];
    $o = ['soirees' => 'Celles qui ont occupé le plus de soirées.', 'valise' => 'S\'il ne fallait retenir que celles-là.'];
    if ($top['favorite']) $o['coeur'] = '« ' . $top['name'] . ' » en tête, et c\'est un coup de cœur : la logique est respectée.';
    if (in_array('stopped', $top['flags'], true)) $o['stop'] = 'Ironie du sort : « ' . $top['name'] . ' », la plus présente, a fini à l\'abandon.';
    if (in_array('finished', $top['flags'], true) && in_array('started', $top['flags'], true)) $o['devoree'] = '« ' . $top['name'] . ' » : débutée, dévorée, terminée. Dans la même année.';
    if (in_array('continued', $top['flags'], true)) $o['ancienne'] = 'C\'est une ancienne qui mène la danse : « ' . $top['name'] . ' » était déjà là avant.';
    $c['top'] = $pick('top', $o);

    // ── Progression ──────────────────────────────────────────────────────────
    $o = [];
    if ($p['stopped'] > $p['finished'] && $p['stopped'] >= 2) $o['abandons'] = 'Plus d\'abandons que de fins : la vie est trop courte pour les histoires qui n\'accrochent pas.';
    if ($p['started'] >= 5 && $p['started'] >= 3 * max(1, $p['finished'])) $o += ['debuts' => 'Commencer, je sais faire. Finir, on y travaille.', 'debutsb' => 'Beaucoup de premiers chapitres, peu de derniers. Aucun lien avec la liste d\'envies, promis.'];
    if ($p['finished'] > $p['started']) $o['menage'] = 'Plus de fins que de débuts : l\'année du grand ménage.';
    if ($p['finished'] > 0 && $p['stopped'] === 0) $o += ['loyal' => 'Et pas un seul abandon. La loyauté, ça compte.', 'loyalb' => 'Aucune série laissée sur le bord de la route.'];
    if ($r['one_shot'] >= 2) $o['traite'] = $r['one_shot'] . ' séries débutées et finies dans la foulée. La patience n\'est pas mon fort.';
    if ($p['stopped'] === 1) $o['unique'] = 'Un seul abandon. On ne citera pas de nom, mais il est dans la liste.';
    if (count($o) < 2) $o += ['attente' => 'Certaines histoires s\'achèvent, d\'autres attendent sagement leur tour.', 'galerie' => 'La galerie complète, pour les plus curieux.'];
    $c['progress'] = $pick('progress', $o);

    // ── Pile à lire (tomes entrés / tomes possédés lus) ──────────────────────
    $delta = $r['added'] - $r['owned_read'];
    if ($r['added'] > 0 || $r['owned_read'] > 0) {
        $c['pile'] = $pick('pile', match (true) {
            $delta >= 50  => ['porteur' => 'La pile à lire n\'est plus une pile, c\'est un élément porteur.', 'meuble' => 'Encore un effort et la pile à lire aura droit à sa propre pièce.'],
            $delta > 0    => ['grandit' => 'La pile à lire grandit. Lentement. Sûrement.', 'loisirs' => 'Acheter des mangas et les lire : deux loisirs bien distincts.', 'demain' => 'Le retard sera rattrapé l\'an prochain. Comme prévu l\'an dernier.'],
            $delta === 0  => ['comptable' => 'Autant d\'entrées que de lectures. Un équilibre comptable remarquable.', 'zero' => 'Un tome entré, un tome lu. Au tome près.'],
            default       => ['recule' => 'La pile à lire recule ! Ce n\'est pas un exercice.', 'merci' => 'Plus de tomes lus que de tomes ajoutés : le portefeuille dit merci.', 'fonte' => 'La pile à lire fond, et le climat n\'y est pour rien.'],
        });
    }

    // ── Genres : toujours au regard de la collection entière ─────────────────
    if ($r['genres'] && $global['genres']) {
        $top  = (string) array_key_first($r['genres']);
        $rank = recap_rank($global['genres'], $top);
        $fav  = (string) array_key_first($global['genres']);
        $c['genres'] = $pick('genres', match (true) {
            $rank === 1 => ['surprise' => "« $top » en tête, pour la plus grande surprise de personne : c'est déjà le genre le plus présent de ma collection.",
                            'fidele'   => "« $top », encore et toujours. Le genre numéro un de ma collection tient son rang.",
                            'chassez'  => "Chassez le naturel, il revient au galop : « $top », mon genre le plus représenté, domine aussi l'année."],
            $rank <= 5  => ['devant'   => "« $top » en tête cette année, devant « $fav », pourtant le plus présent de ma collection.",
                            'outsider' => "« $top » s'offre la première place. D'ordinaire, c'est « $fav » qui règne sur mes étagères."],
            default     => ['lubie'    => "« $top » en tête, alors qu'il n'est que {$rank}e dans ma collection. Une lubie ?",
                            'inattendu' => "Personne n'avait vu venir « $top », {$rank}e genre de ma collection seulement. L'année des découvertes."],
        });
    }

    return $c;
}

/** Séries du bilan ayant une critique, rattachées à l'année de leur dernière activité. */
function recap_reviews(array $r, array $reviews, array $options): array {
    // Une critique n'a pas de date de rédaction (seulement de modification) :
    // c'est la lecture qui fixe l'année, pas l'écriture.
    $by_id = array_column($reviews, null, 'series_id');
    $out = [];
    foreach ($r['series'] as $s) {
        if (!$s['is_latest'] || !isset($by_id[$s['id']]) || is_hide_reviews($options, $s['type'])) continue;
        $out[$s['id']] = $s + ['excerpt' => $by_id[$s['id']]['excerpt']];
    }
    return $out;
}

/** Trophées débloqués dans l'année : liste de ['emoji', 'titre', 'explication']. */
function recap_trophies(array $r, int $reviews = 0): array {
    $manga  = $r['types']['manga'];
    $anime  = $r['types']['anime'];
    $record = ($r['record_day']['manga'] ?? 0) + ($r['record_day']['anime'] ?? 0);

    $all = [
        [$manga['items'] >= 100,       '💯', 'Centurion de papier', recap_count($manga['items'], 'tome lu', 'tomes lus')],
        [$anime['items'] >= 200,       '🍿', 'Générique passé', recap_count($anime['items'], 'épisode vu', 'épisodes vus')],
        [$record >= 10,                '🚀', 'Encore un dernier', $record . ' tomes ou épisodes en une journée'],
        [$r['streak']['days'] >= 7,    '🔥', 'Sur la lancée', $r['streak']['days'] . ' jours d\'affilée'],
        [$r['active_months'] === 12,   '📅', 'Douze sur douze', 'Une activité tous les mois de l\'année'],
        [$r['has_new_year'],           '🎉', 'Bonne résolution', 'Une activité dès le 1er janvier'],
        [$r['has_nye'],                '🥂', 'Jusqu\'au bout', 'Une activité le 31 décembre'],
        [$r['one_shot'] >= 3,          '⚡', 'D\'une traite', $r['one_shot'] . ' séries débutées et finies dans l\'année'],
        [$r['progress']['reread'] > 0, '🔁', 'On ne s\'en lasse pas', recap_count($r['progress']['reread'], 'série relue ou revue', 'séries relues ou revues')],
        [$reviews >= 3,                '✒️', 'Plume affûtée', $reviews . ' séries de l\'année ont leur critique'],
        [$r['progress']['stopped'] > 0, '✋', 'Savoir dire stop', recap_count($r['progress']['stopped'], 'série arrêtée', 'séries arrêtées')],
        [$manga['items'] > 0 && $anime['items'] > 0 && abs($manga['minutes'] - $anime['minutes']) <= 0.1 * $r['minutes'],
                                       '⚖️', 'Cinquante-cinquante', 'Autant de temps en mangas qu\'en animés'],
        [$r['owned_read'] > $r['added'], '📉', 'Pile en recul', 'Plus de tomes lus que de tomes ajoutés'],
    ];
    return array_map(fn($t) => array_slice($t, 1), array_values(array_filter($all, fn($t) => $t[0])));
}
