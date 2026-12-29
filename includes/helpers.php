<?php
// ──────────────────────────────────────────────────────────────────────────────
// REGISTRE CENTRAL DES TYPES DE SÉRIES
// ──────────────────────────────────────────────────────────────────────────────
// Chaque série porte un type (colonne `type` de la table `series`). Ce registre
// est l'unique endroit où un type est décrit : libellé, couleur, icône et
// vocabulaire associé (tome/épisode, lecture/visionnage, publication/diffusion).
//
// AJOUTER UN TYPE = AJOUTER UNE ENTRÉE ICI, et rien d'autre. Aucun libellé, aucune
// couleur et aucun mot de vocabulaire ne doit être écrit en dur ailleurs dans le
// site : tout se lit via type_label(), type_color(), type_icon() et type_vocab().
//
// Clés de vocabulaire disponibles :
//   item / items / item_cap / items_cap  → tome(s) ou épisode(s)
//   activity / activity_cap              → lecture / visionnage
//   activity_verb                        → lire / voir
//   done_short / done_long               → lu / lue — vu / vue
//   todo / doing / done                  → statuts littéraux d'un tome ou épisode
//   release / release_cap                → publication / diffusion
//   status_label                         → « Statut de publication|diffusion »
//   progress_label                       → « Statut de lecture|visionnage »
//   backlog_label                        → « Séries à lire » / « À finaliser »
//   collection                           → Mangathèque / Animethèque
//   filter_not_started / filter_in_progress / filter_completed / filter_abandoned
//                                         → libellés des cases du filtre de statut
//                                           de lecture/visionnage (status_filter.php)
// ──────────────────────────────────────────────────────────────────────────────
// ⚠️ Garde individuel : cette fonction est la seule à en avoir vraiment besoin
// (cache statique interne). Volontairement PAS de garde parapluie autour des
// dizaines de fonctions qui suivent dans ce fichier : un unique
// `if (!function_exists(...))` enveloppant tout le fichier ferait disparaître
// silencieusement TOUT le bloc — y compris des fonctions sans aucun rapport,
// comme is_private_mode() — si une seule fonction du bloc existait déjà par
// ailleurs. require_once suffit à empêcher une redéclaration dans le flux
// normal d'inclusion.
if (!function_exists('series_type_registry')) {
function series_type_registry(): array {
    static $registry = null;
    if ($registry !== null) {
        return $registry;
    }

    $registry = [
        'manga' => [
            'label'        => 'Manga',
            'label_plural' => 'Mangas',
            'color'        => '#c94e93',
            'icon'         => 'mdi:bookshelf',
            'vocab'        => [
                'item'           => 'tome',
                'items'          => 'tomes',
                'item_cap'       => 'Tome',
                'items_cap'      => 'Tomes',
                'activity'       => 'lecture',
                'activity_cap'   => 'Lecture',
                'activity_verb'  => 'lire',
                'done_short'     => 'lu',
                'done_long'      => 'lue',
                'todo'           => 'à lire',
                'doing'          => 'en cours',
                'done'           => 'terminé',
                'release'        => 'publication',
                'release_cap'    => 'Publication',
                'status_label'   => 'Statut de publication',
                'progress_label' => 'Statut de lecture',
                'backlog_label'  => 'Séries à lire',
                'collection'     => 'Mangathèque',
                // Libellés des cases du filtre de statut de lecture/visionnage
                // (includes/status_filter.php).
                'filter_not_started' => 'À débuter 📖',
                'filter_in_progress' => 'En cours 📘',
                'filter_completed'   => 'Terminée 📗',
                'filter_abandoned'   => 'Abandonnée 📕',
            ],
        ],
        'anime' => [
            'label'        => 'Animé',
            'label_plural' => 'Animés',
            'color'        => '#38bdf8',
            'icon'         => 'mdi:television-classic',
            'vocab'        => [
                'item'           => 'épisode',
                'items'          => 'épisodes',
                'item_cap'       => 'Épisode',
                'items_cap'      => 'Épisodes',
                'activity'       => 'visionnage',
                'activity_cap'   => 'Visionnage',
                'activity_verb'  => 'voir',
                'done_short'     => 'vu',
                'done_long'      => 'vue',
                'todo'           => 'à voir',
                'doing'          => 'en cours',
                'done'           => 'terminé',
                'release'        => 'diffusion',
                'release_cap'    => 'Diffusion',
                'status_label'   => 'Statut de diffusion',
                'progress_label' => 'Statut de visionnage',
                'backlog_label'  => 'À finaliser',
                'collection'     => 'Animethèque',
                // Libellés des cases du filtre de statut de lecture/visionnage
                // (includes/status_filter.php).
                'filter_not_started' => 'À voir 📖',
                'filter_in_progress' => 'En cours 📘',
                'filter_completed'   => 'Terminée 📗',
                'filter_abandoned'   => 'Abandonnée 📕',
            ],
        ],
    ];

    return $registry;
}
} // end function_exists guard (series_type_registry uniquement)

// Type retenu quand aucun n'est précisé (rétro-compatibilité : tout l'existant
// est du manga).
function default_series_type(): string {
    return 'manga';
}

// Liste des clés de types connues.
function series_type_keys(): array {
    return array_keys(series_type_registry());
}

// Le type existe-t-il dans le registre ?
function series_type_exists($type): bool {
    return is_string($type) && isset(series_type_registry()[$type]);
}

// Normalise une valeur de type : renvoie le type de repli si elle est inconnue.
function sanitize_series_type($type, ?string $fallback = null): string {
    $type = trim((string)$type);
    if (series_type_exists($type)) {
        return $type;
    }
    $fallback = $fallback ?? default_series_type();
    return series_type_exists($fallback) ? $fallback : default_series_type();
}

// Type d'une série. Accepte une série (tableau) ou directement une clé de type.
function series_type($series): string {
    if (is_array($series)) {
        return sanitize_series_type($series['type'] ?? '');
    }
    return sanitize_series_type($series);
}

// La série (ou le type) relève-t-elle de l'Animethèque ?
function is_anime($series): bool {
    return series_type($series) === 'anime';
}

// ── Statut d'avancement d'une série animée ───────────────────────────────────
// Statut de VISIONNAGE, calculé depuis les épisodes. Renvoie 'abandoned',
// 'completed', 'in_progress' ou 'not_started' : exactement les mêmes clés que le
// statut de lecture des mangas, pour que badges et filtres s'appliquent sans
// distinction de type.
//
// Vit ici, et non dans fonctions/anime.php, parce qu'il ne s'agit que de LIRE
// une série : la page publique et le filtre de statuts en ont besoin sans rien
// charger de la mécanique d'écriture des animés.
function anime_watching_status(array $series): string {
    if (!empty($series['watching_abandoned'])) {
        return 'abandoned';
    }
    $episodes = $series['volumes'] ?? [];
    $total    = count($episodes);
    if ($total === 0) {
        return 'not_started';
    }

    $done     = type_vocab('anime', 'done');   // « terminé »
    $watched  = 0;
    $has_last = false;
    foreach ($episodes as $episode) {
        if (($episode['status'] ?? '') === $done) $watched++;
        if (!empty($episode['last']))             $has_last = true;
    }
    if ($watched === 0)                   return 'not_started';
    if ($watched === $total && $has_last) return 'completed';
    return 'in_progress';
}

// ── Statut d'avancement d'une série manga ────────────────────────────────────
// Équivalent manga de anime_watching_status() : mêmes clés en sortie
// ('not_started' / 'in_progress' / 'completed' / 'abandoned'), calculées à
// partir des tomes. Logique reprise telle quelle de build_light_series()
// (fonctions/series.php), extraite ici pour être réutilisable ailleurs sans
// reconstruire une série "light" complète (ex. section "Lectures /
// visionnages du moment" de la modale publique « Qui suis-je ? »).
function manga_reading_status(array $series): string {
    if (!empty($series['reading_abandoned'])) {
        return 'abandoned';
    }
    $volumes = $series['volumes'] ?? [];
    $read_count  = 0;
    $total_count = 0;
    $has_last    = false;
    foreach ($volumes as $volume) {
        $total_count++;
        if (($volume['status'] ?? '') === 'terminé') $read_count++;
        if (!empty($volume['last'])) $has_last = true;
    }
    if ($total_count > 0 && $read_count === $total_count && $has_last) {
        return 'completed';
    }
    if ($read_count > 0) {
        return 'in_progress';
    }
    return 'not_started';
}

// Statut d'avancement d'une série, quel que soit son type (délègue à
// manga_reading_status() ou anime_watching_status()) — mêmes clés en sortie
// dans les deux cas.
function series_reading_status(array $series): string {
    return is_anime($series) ? anime_watching_status($series) : manga_reading_status($series);
}

// Séries "en cours de lecture/visionnage" (statut in_progress), triées par
// date de dernière activité décroissante (dernier tome/épisode marqué
// terminé le plus récemment), pour la section "Lectures/visionnages du
// moment" de la modale publique « Qui suis-je ? ». $limit borne le nombre de
// séries renvoyées.
//
// $options et $visible_only fonctionnent comme pour profil_highlighted_series()
// : quand $visible_only vaut true, les séries d'une collection en mode privé
// ou masquées (mature) sont exclues, exactement comme sur le reste du site
// public — cette section respecte donc les mêmes réglages de visibilité que
// la mise en lumière juste au-dessus d'elle dans la modale.
function profil_in_progress_series(array $data, int $limit = 10, ?array $options = null, bool $visible_only = false): array {
    $candidates = [];
    foreach ($data as $series) {
        if (series_reading_status($series) !== 'in_progress') continue;
        if ($visible_only && $options !== null) {
            $t = series_type($series);
            if (is_private_mode($options, $t)) continue;
            if (is_hide_mature($options, $t) && !empty($series['mature'])) continue;
        }

        $last_activity = '';
        foreach ($series['volumes'] ?? [] as $volume) {
            $read_at = trim((string)($volume['read_at'] ?? ''));
            if ($read_at !== '' && $read_at > $last_activity) {
                $last_activity = $read_at;
            }
        }
        $candidates[] = [
            'series'        => $series,
            'last_activity' => $last_activity,
        ];
    }

    usort($candidates, fn($a, $b) => strcmp($b['last_activity'], $a['last_activity']));

    $out = [];
    foreach (array_slice($candidates, 0, $limit) as $c) {
        $out[] = decorate_series_for_display($c['series']);
    }
    return $out;
}

// Séries "récemment terminées" (statut completed), triées par date du
// dernier tome/épisode marqué terminé décroissante (le tome/épisode tagué
// « dernier » compris), pour la section "Récemment terminées" de la modale
// publique « Qui suis-je ? ». Mangas et animés confondus, comme pour
// profil_in_progress_series() dont elle reprend le fonctionnement — seul le
// statut filtré change. $limit borne le nombre de séries renvoyées.
//
// $options et $visible_only fonctionnent comme pour profil_in_progress_series()
// : quand $visible_only vaut true, les séries d'une collection en mode privé
// ou masquées (mature) sont exclues, exactement comme sur le reste du site
// public.
function profil_recently_completed_series(array $data, int $limit = 10, ?array $options = null, bool $visible_only = false): array {
    $candidates = [];
    foreach ($data as $series) {
        if (series_reading_status($series) !== 'completed') continue;
        if ($visible_only && $options !== null) {
            $t = series_type($series);
            if (is_private_mode($options, $t)) continue;
            if (is_hide_mature($options, $t) && !empty($series['mature'])) continue;
        }

        $last_activity = '';
        foreach ($series['volumes'] ?? [] as $volume) {
            $read_at = trim((string)($volume['read_at'] ?? ''));
            if ($read_at !== '' && $read_at > $last_activity) {
                $last_activity = $read_at;
            }
        }
        $candidates[] = [
            'series'        => $series,
            'last_activity' => $last_activity,
        ];
    }

    usort($candidates, fn($a, $b) => strcmp($b['last_activity'], $a['last_activity']));

    $out = [];
    foreach (array_slice($candidates, 0, $limit) as $c) {
        $out[] = decorate_series_for_display($c['series']);
    }
    return $out;
}

// Libellé affichable d'un type. $plural = true pour la forme au pluriel.
function type_label($type, bool $plural = false): string {
    $def = series_type_registry()[series_type($type)];
    return $plural ? $def['label_plural'] : $def['label'];
}

// Couleur hexadécimale associée à un type (badges, titres, sections du menu).
function type_color($type): string {
    return series_type_registry()[series_type($type)]['color'];
}

// Nom d'icône Iconify associé à un type (ex. « mdi:bookshelf »).
function type_icon($type): string {
    return series_type_registry()[series_type($type)]['icon'];
}

// Vocabulaire d'un type. Sans $key, renvoie tout le tableau ; avec $key, la
// seule entrée demandée ('' si la clé est inconnue).
function type_vocab($type, ?string $key = null) {
    $vocab = series_type_registry()[series_type($type)]['vocab'];
    if ($key === null) {
        return $vocab;
    }
    return $vocab[$key] ?? '';
}

// Élision française de « de » devant un mot commençant par une voyelle (ou un
// h muet) : « de tomes » mais « d'épisodes ». Utilisé partout où un libellé
// combine "nombre de" avec type_vocab(..., 'items') ou 'item', puisque ce mot
// varie selon le type de série (tomes / épisodes) — sans quoi le pluriel
// animé produisait la faute « nombre de épisodes ».
function french_de_elided(string $word): string {
    return preg_match('/^[aeiouyhàâäéèêëïîôöùûü]/i', $word) ? "d'" : 'de ';
}

// Combine directement l'élision et le mot : french_de_elided('épisodes') .
// 'épisodes' en un seul appel, pour les libellés du type "nombre {de
// tomes|d'épisodes}".
function french_de_word(string $word): string {
    return french_de_elided($word) . $word;
}

// ── Filtrage par type ─────────────────────────────────────────────────────────
// ⚠️ À N'UTILISER QUE POUR L'AFFICHAGE (liste, recherche, tri, pagination,
// compteurs) ou dans une fonction d'analyse en lecture seule. Le tableau rendu
// est INCOMPLET : ne jamais le confondre avec la collection complète pour une
// écriture en base — toute écriture doit passer par les fonctions ciblées de
// config.php (upsert_series_row(), delete_series_row(), etc.), jamais par une
// resynchronisation globale à partir d'un tableau filtré.
function series_of_type(array $data, $type): array {
    $type = sanitize_series_type($type);
    return array_values(array_filter($data, function ($series) use ($type) {
        return series_type($series) === $type;
    }));
}

// Décompte des séries par type, tous les types connus étant représentés
// (valeur 0 si aucune série). Pratique pour les compteurs et les onglets.
function series_type_counts(array $data): array {
    $counts = array_fill_keys(series_type_keys(), 0);
    foreach ($data as $series) {
        $counts[series_type($series)]++;
    }
    return $counts;
}

// ── Clé de doublon nom+type (collection / liste d'envies) ─────────────────────────
// Un manga et un animé du même nom (ex. « One Piece » des deux côtés) ne sont
// PAS un doublon : ce sont deux œuvres différentes qui partagent un titre.
// Cette clé combine nom normalisé et type pour que la détection de doublons
// (integrity.php, cleanup.php) ne les confonde plus. $item accepte aussi bien
// une entrée de $data (table series) qu'une entrée de load_wishlist().
function series_wishlist_duplicate_key(array $item): string {
    $name = strtolower(trim((string)($item['name'] ?? '')));
    return $name . '|' . series_type($item);
}

// Registre allégé destiné au JavaScript (window.seriesTypes) : de quoi afficher
// un badge de type, et le vocabulaire du type pour que le front n'écrive lui non
// plus aucun libellé en dur (« Épisode 3 » vient d'ici, pas d'une chaîne perdue
// au milieu d'un fichier .js).
function series_types_for_js(): array {
    $out = [];
    foreach (series_type_registry() as $key => $def) {
        $out[$key] = [
            'label'  => $def['label'],
            'plural' => $def['label_plural'],
            'color'  => $def['color'],
            'vocab'  => $def['vocab'],
        ];
    }
    return $out;
}

// ──────────────────────────────────────────────────────────────────────────────
// Couleurs des sections de la sidebar (admin + public)
// ──────────────────────────────────────────────────────────────────────────────
// Seule source de vérité pour les couleurs d'icônes de la sidebar (utilisées
// dans les URL Iconify, qui ont besoin d'une valeur hexadécimale résolue et non
// d'une variable CSS). Ces couleurs sont le pendant PHP des variables CSS
// --sidebar-section-* définies dans assets/css/_variables.css /
// _variables-light.css : mangas et animés reprennent celles du registre de
// types (déjà la même couleur que les titres de série), les quatre autres
// sont propres à la sidebar.
//
// ⚠️ Ces valeurs sont pour l'instant fixes (thème sombre) : les URL Iconify ne
// peuvent pas suivre le thème choisi par l'utilisateur comme le fait le CSS.
// C'est un compromis assumé — l'essentiel (une seule couleur par section,
// définie à un seul endroit) est respecté.
function sidebar_section_colors(): array {
    return [
        // type_color() renvoie déjà une valeur préfixée par # (ex. "#c94e93") ;
        // les quatre suivantes sont normalisées pareil, pour que
        // sidebar_section_color() ait un format de sortie unique et prévisible.
        'manga'  => type_color('manga'),
        'anime'  => type_color('anime'),
        'green'  => '#4ade80',
        'brown'  => '#b08968',
        'gray'   => '#9ca3af',
        'orange' => '#fb923c',
    ];
}

// Couleur hexadécimale (préfixée par #) d'une section de la sidebar (repli sur
// le gris neutre si la clé est inconnue).
function sidebar_section_color(string $key): string {
    $colors = sidebar_section_colors();
    return $colors[$key] ?? $colors['gray'];
}

// ──────────────────────────────────────────────────────────────────────────────
// Visibilité par collection (bloc 14)
// ──────────────────────────────────────────────────────────────────────────────
// Les trois réglages de visibilité (mode privé, masquage des séries matures,
// masquage des critiques) sont scindés entre Mangathèque et Animethèque : deux
// collections indépendantes, deux réglages indépendants. Les clés Mangathèque
// restent celles d'avant la V4 (private_mode, hide_mature, hide_reviews) pour
// ne perdre aucun réglage existant ; les clés Animethèque portent le suffixe
// `_anime`. Un seul point de lecture ici évite de dupliquer ce `if` partout
// dans index.php / stats.php.
function visibility_option(array $options, string $type, string $setting): bool {
    $suffix = (sanitize_series_type($type) === 'anime') ? '_anime' : '';
    return !empty($options[$setting . $suffix]);
}

// Raccourcis nommés, pour ne jamais avoir à retaper la clé d'option en dur.
function is_private_mode(array $options, string $type): bool {
    return visibility_option($options, $type, 'private_mode');
}
function is_hide_mature(array $options, string $type): bool {
    return visibility_option($options, $type, 'hide_mature');
}
function is_hide_reviews(array $options, string $type): bool {
    return visibility_option($options, $type, 'hide_reviews');
}

// ──────────────────────────────────────────────────────────────────────────────
// Vignette d'une série — cascade d'affichage
// ──────────────────────────────────────────────────────────────────────────────
// Ordre de priorité, sans exception :
//   1. vignette personnalisée (`image`), téléversée par l'utilisateur ;
//   2. vignette Anilist (`anilist_image`), téléchargée à l'import d'un animé ;
//   3. vignette par défaut du site.
//
// Conséquence directe, et voulue : supprimer la vignette personnalisée d'un
// animé fait automatiquement réapparaître celle d'Anilist. Le fichier n'ayant
// jamais été effacé, il n'y a rien à retélécharger.
//
// Le fichier est vérifié à chaque niveau : une vignette dont le fichier a
// disparu ne doit pas produire une image cassée, mais laisser la main au niveau
// suivant de la cascade.
function series_thumbnail($series, string $default = 'assets/img/logo.png'): string {
    foreach (['image', 'anilist_image'] as $field) {
        $path = trim((string)($series[$field] ?? ''));
        if ($path !== '' && file_exists($path)) {
            return $path;
        }
    }
    return $default;
}

// ──────────────────────────────────────────────────────────────────────────────
// Titres alternatifs (animés)
// ──────────────────────────────────────────────────────────────────────────────
// Liste des titres proposés au sélecteur d'édition : romaji, anglais, natif et
// synonymes, tels que récupérés sur Anilist. Le titre courant y est réinjecté en
// tête s'il n'y figure pas — cas d'un titre choisi puis retiré d'Anilist, qui ne
// doit jamais disparaître du sélecteur sous les yeux de l'utilisateur.
function series_alt_titles($series): array {
    $titles = [];
    $current = trim((string)($series['name'] ?? ''));
    if ($current !== '') $titles[] = $current;

    $raw = $series['alt_titles'] ?? [];
    if (is_string($raw)) {
        $raw = function_exists('decode_alt_titles') ? decode_alt_titles($raw) : [];
    }
    foreach ((array)$raw as $title) {
        $title = trim((string)$title);
        if ($title !== '' && !in_array($title, $titles, true)) {
            $titles[] = $title;
        }
    }
    return $titles;
}

// Studios d'une série animée, sous forme de texte affichable.
function series_studios_text($series): string {
    $studios = $series['studios'] ?? [];
    if (is_string($studios)) {
        $studios = decode_studios($studios);
    }
    $studios = array_values(array_filter(array_map('trim', (array)$studios), fn($s) => $s !== ''));
    return implode(', ', $studios);
}

// ──────────────────────────────────────────────────────────────────────────────
// Éditions physiques (animés)
// ──────────────────────────────────────────────────────────────────────────────
// Un commentaire libre = une édition (« Coffret Blu-ray collector », « DVD
// import japonais »…). Plafonds : 5 éditions par série, 100 caractères chacune.
function series_editions_max(): int {
    return 5;
}

function series_edition_comment_max(): int {
    return 100;
}

// Normalise une liste de commentaires : suppression des vides, découpe à
// 100 caractères, plafond à 5 entrées. Renvoie une liste de chaînes.
function sanitize_edition_comments($comments): array {
    $out = [];
    foreach ((array)$comments as $comment) {
        if (is_array($comment)) {
            $comment = $comment['comment'] ?? '';
        }
        $comment = trim(preg_replace('/\s+/u', ' ', (string)$comment));
        if ($comment === '') continue;
        $out[] = mb_substr($comment, 0, series_edition_comment_max());
        if (count($out) >= series_editions_max()) break;
    }
    return $out;
}

// ──────────────────────────────────────────────────────────────────────────────
// Décoration d'une série pour l'affichage (JSON transmis au front)
// ──────────────────────────────────────────────────────────────────────────────
// Ajoute les champs que le navigateur ne doit pas avoir à calculer : vignette
// déjà arbitrée par la cascade, studios en texte, libellé du format, éditions
// aplaties. Le front affiche, il n'arbitre pas.
//
// Ne modifie aucun champ existant : c'est un enrichissement, jamais une
// réécriture — le tableau reste utilisable tel quel par le reste du site.
function decorate_series_for_display(array $series): array {
    $series['thumbnail']    = series_thumbnail($series);
    $series['custom_image'] = $series['image'] ?? '';
    $series['studios_text'] = series_studios_text($series);
    $series['format_label'] = (is_anime($series) && function_exists('anilist_format_label'))
        ? anilist_format_label($series['anime_format'] ?? '')
        : '';
    $series['editions']     = series_edition_comments($series);
    $series['alt_titles']   = series_alt_titles($series);
    return $series;
}

// ──────────────────────────────────────────────────────────────────────────────
// REGISTRE DES RÔLES DE CONTRIBUTEUR (« Personnalités », Mangathèque uniquement)
// ──────────────────────────────────────────────────────────────────────────────
// Chaque ligne de la liste `contributors` d'une série manga (colonne JSON,
// voir decode_contributors() dans config.php) porte une clé de rôle parmi ce
// registre fermé, ou '' (rôle non attribué — anciens « autres contributeurs »
// migrés, voir init_db()) ou 'autre' (rôle libre, précisé dans role_custom).
//
// Périmètre volontairement Mangathèque : l'Animethèque n'a pas de notion de
// contributeur éditable (studios/staff viennent d'Anilist, jamais saisis à la
// main) — voir la section Anilist du README.
//
// AJOUTER UN RÔLE = AJOUTER UNE ENTRÉE ICI. Rien d'autre ne doit lister les
// rôles en dur (formulaires, stats, outil de vérification, page Personnalités).
if (!function_exists('contributor_roles')) {
function contributor_roles(): array {
    return [
        'auteur'           => 'Auteur',
        'scenariste'       => 'Scénariste',
        'dessinateur'      => 'Dessinateur',
        'illustrateur'     => 'Illustrateur',
        'coloriste'        => 'Coloriste',
        'traducteur'       => 'Traducteur',
        'adaptateur'       => 'Adaptateur',
        'lettreur'         => 'Lettreur',
        'editeur'          => 'Éditeur',
        'autre'            => 'Autre',
    ];
}
}

// Registre des rôles exposé tel quel au JS (window.contributorRoles) — même
// principe que series_types_for_js() : une seule source de vérité PHP, le
// front ne fait plus que lire ce que le serveur lui donne. Utilisé par
// assets/js/admin/pagination.js (affichage) ; assets/js/admin/contributors.js
// garde sa propre copie CONTRIBUTOR_ROLES pour construire les <option>
// du <select> dans l'ordre voulu avant que ce script ait pu s'exécuter (le
// <select> peut être régénéré très tôt, dès l'ouverture de la modale).
function contributor_roles_for_js(): array {
    return contributor_roles();
}

// Libellé affichable d'un rôle. Pour 'autre', renvoie role_custom si fourni
// (sinon juste « Autre ») ; pour un rôle vide (non attribué), une chaîne
// explicite plutôt qu'un badge vide.
function contributor_role_label(string $role, string $role_custom = ''): string {
    $role_custom = trim($role_custom);
    if ($role === 'autre') {
        return $role_custom !== '' ? $role_custom : 'Autre';
    }
    if ($role === '') {
        return 'Rôle non précisé';
    }
    return contributor_roles()[$role] ?? ($role_custom !== '' ? $role_custom : $role);
}

// Liste normalisée des contributeurs d'une série (toujours un tableau, même
// pour une série animée ou une entrée sans contributeurs).
function series_contributors($series): array {
    $list = $series['contributors'] ?? [];
    return is_array($list) ? $list : [];
}

// Sous-ensemble des contributeurs d'une série pour UN rôle donné (ex.
// 'auteur', 'editeur'). Une série peut avoir plusieurs auteurs : cette
// fonction renvoie donc toujours un tableau, potentiellement avec plusieurs
// entrées.
function series_contributors_by_role($series, string $role): array {
    return array_values(array_filter(series_contributors($series), fn($c) => ($c['role'] ?? '') === $role));
}

// Noms (texte affichable) des contributeurs d'un rôle donné, joints par
// virgule — pratique pour l'affichage compact (cartes, recherche, SEARCH_DATA
// des statistiques).
function series_contributors_names_text($series, string $role): string {
    $names = array_map(fn($c) => $c['name'], series_contributors_by_role($series, $role));
    return implode(', ', $names);
}

// Tous les noms de contributeurs d'une série, tous rôles confondus (recherche
// transverse, autocomplétion).
function series_contributors_all_names($series): array {
    return array_values(array_unique(array_map(fn($c) => $c['name'], series_contributors($series))));
}

// ──────────────────────────────────────────────────────────────────────────────
// « Personnalités » — annuaire des contributeurs (Mangathèque, calculé à la
// volée, sans table dédiée : une personnalité est un regroupement par nom
// EXACT sur l'ensemble des séries manga de la collection).
// ──────────────────────────────────────────────────────────────────────────────
// Renvoie un tableau indexé par nom, chaque entrée :
//   ['name' => string, 'roles' => [role => label, ...], 'series_ids' => [ids],
//    'series_count' => int,
//    'series_roles' => [series_id => [role_label, ...]]]
// `series_roles` regroupe, PAR SÉRIE, tous les libellés de rôle occupés par
// cette personne sur cette série — une personne avec plusieurs rôles sur une
// même série (ex. Auteur ET Illustrateur) y apparaît une seule fois, avec la
// liste complète de ses rôles pour cette série (voir la fiche individuelle,
// personnalites.php, qui n'affiche ainsi jamais deux fois la même série).
// $data doit être la Mangathèque déjà filtrée par visibilité (mode privé /
// masquage mature) par l'appelant — cette fonction ne fait aucun filtrage
// elle-même, elle se contente d'agréger ce qu'on lui donne (cohérent avec le
// reste du site : le filtrage de visibilité est TOUJOURS fait en amont, au
// point d'entrée d'affichage).
function collection_personalities(array $data): array {
    $out = [];
    foreach ($data as $series) {
        if (function_exists('is_anime') && is_anime($series)) continue;
        foreach (series_contributors($series) as $c) {
            $name = trim((string)($c['name'] ?? ''));
            if ($name === '') continue;
            if (!isset($out[$name])) {
                $out[$name] = ['name' => $name, 'roles' => [], 'series_ids' => [], 'series_roles' => []];
            }
            $role_label = contributor_role_label($c['role'] ?? '', $c['role_custom'] ?? '');
            $role_key = ($c['role'] ?? '') !== '' ? $c['role'] : '__none__';
            $out[$name]['roles'][$role_key] = $role_label;
            if (!in_array($series['id'], $out[$name]['series_ids'], true)) {
                $out[$name]['series_ids'][] = $series['id'];
            }
            if (!isset($out[$name]['series_roles'][$series['id']])) {
                $out[$name]['series_roles'][$series['id']] = [];
            }
            if (!in_array($role_label, $out[$name]['series_roles'][$series['id']], true)) {
                $out[$name]['series_roles'][$series['id']][] = $role_label;
            }
        }
    }
    foreach ($out as &$p) {
        $p['series_count'] = count($p['series_ids']);
    }
    unset($p);
    return $out;
}

// Vignette représentative d'une personnalité : celle de la série (parmi
// $series_ids) qui compte le plus de tomes en collection ; à égalité, la
// série la plus ANCIENNE (ordre d'insertion en base — load_data() trie par
// rowid, donc la première série rencontrée dans $data qui fait partie de
// l'égalité l'emporte).
// $data : Mangathèque complète (ou déjà filtrée par visibilité), même source
// que collection_personalities().
function personality_thumbnail(array $data, array $series_ids, string $default = 'assets/img/logo.png'): string {
    $best = personality_thumbnail_series($data, $series_ids);
    return $best !== null ? series_thumbnail($best, $default) : $default;
}

// La série qui fournit cette vignette (null si aucune) : sert aussi à savoir
// si elle est mature, donc à flouter.
function personality_thumbnail_series(array $data, array $series_ids): ?array {
    $best = null;
    $best_count = -1;
    foreach ($data as $series) {
        if (!in_array($series['id'], $series_ids, true)) continue;
        $count = count($series['volumes'] ?? []);
        if ($count > $best_count) {
            $best_count = $count;
            $best = $series; // $data déjà trié par ancienneté (rowid) : le
                              // premier atteint à égalité de tomes est donc
                              // bien le plus ancien, sans tri supplémentaire.
        }
    }
    return $best;
}

// ── Lecture des lignes « Contributeurs » d'un formulaire série (ajout ou
// édition d'une série manga, ou modale « Ajouter à la collection » de la
// liste d'envies — trois points d'appel, distingués par $prefix : 'contrib',
// 'edit_contrib') ────────────────────────────────────────────────────────
// Le bloc dynamique (assets/js/admin/contributors.js) soumet trois tableaux
// parallèles indexés pareil : {$prefix}_name[], {$prefix}_role[],
// {$prefix}_role_custom[] — une ligne vide (nom vide) est silencieusement
// ignorée ici, cohérent avec sanitize_contributor_entry() (fonctions/
// series.php) qui refait le même filtrage côté écriture. Partagée entre
// admin.php et pages/page-wishlist.php (tous deux chargent includes/
// helpers.php).
function admin_read_contributors_from_post(string $prefix): array {
    $names   = $_POST[$prefix . '_name']        ?? [];
    $roles   = $_POST[$prefix . '_role']         ?? [];
    $customs = $_POST[$prefix . '_role_custom']  ?? [];
    if (!is_array($names)) return [];

    $out = [];
    foreach ($names as $i => $name) {
        $name = trim((string)$name);
        if ($name === '') continue;
        $out[] = [
            'name'        => $name,
            'role'        => trim((string)($roles[$i] ?? '')),
            'role_custom' => trim((string)($customs[$i] ?? '')),
        ];
    }
    return $out;
}

// ── Recherche texte transverse (admin.php + index.php) ────────────────────────
// Unique définition de « une série correspond-elle à ce terme de recherche ? »,
// pour que les quatre points de recherche du site (liste admin, endpoint AJAX
// de pagination admin, page publique, endpoint AJAX de pagination publique)
// se comportent EXACTEMENT pareil. Avant le bloc 13, ces quatre endroits
// dupliquaient la même liste de champs en dur (name/author/publisher/
// other_contributors/categories/genres) — une liste pensée pour les mangas
// uniquement, qui ratait donc silencieusement les champs propres aux animés
// (studios, titres alternatifs) : une recherche par studio ne trouvait rien
// puisque ce champ n'était jamais consulté.
//
// $normalized_search doit déjà être passé par normalize_string() par
// l'appelant (évite de le refaire à chaque série sur les 4 sites d'appel).
function series_matches_search(array $series, string $normalized_search): bool {
    if ($normalized_search === '') return true;

    $haystacks = [
        $series['name'] ?? '',
    ];
    // Contributeurs (auteurs, éditeurs, tous les autres rôles confondus) :
    // tous les noms, quel que soit leur rôle — une recherche par nom de
    // contributeur ne doit pas avoir à connaître son rôle.
    if (!empty($series['contributors'])) {
        $haystacks[] = implode(', ', series_contributors_all_names($series));
    }
    foreach (['categories', 'genres'] as $field) {
        if (!empty($series[$field])) {
            $haystacks[] = implode(', ', (array)$series[$field]);
        }
    }

    // Champs propres aux animés : studios et titres alternatifs (romaji,
    // anglais, natif, synonymes). Vides sur un manga, donc sans effet là où
    // la recherche fonctionnait déjà.
    if (is_anime($series)) {
        if (!empty($series['studios'])) {
            $haystacks[] = series_studios_text($series);
        }
        if (!empty($series['alt_titles'])) {
            $haystacks[] = implode(', ', series_alt_titles($series));
        }
    }

    foreach ($haystacks as $haystack) {
        if ($haystack !== '' && strpos(normalize_string($haystack), $normalized_search) !== false) {
            return true;
        }
    }
    return false;
}

// Liste des commentaires d'éditions d'une série, sous forme de simples chaînes.
function series_edition_comments($series): array {
    $out = [];
    foreach ((array)($series['editions'] ?? []) as $edition) {
        $comment = is_array($edition) ? ($edition['comment'] ?? '') : $edition;
        $comment = trim((string)$comment);
        if ($comment !== '') $out[] = $comment;
    }
    return $out;
}

// ──────────────────────────────────────────────────────────────────────────────
// Notation subjective des séries (facultative)
// Valeurs stockées : 'apprecie', 'mitige', 'deteste' (ou '' = pas de note).
// ──────────────────────────────────────────────────────────────────────────────
if (!function_exists('rating_definitions')) {
    function rating_definitions() {
        return [
            'apprecie' => ['emoji' => '☺️', 'label' => "J'ai apprécié"],
            'mitige'   => ['emoji' => '😑', 'label' => 'Mi-figue mi-raisin'],
            'deteste'  => ['emoji' => '😠', 'label' => "Je n'ai pas aimé"],
        ];
    }

    // Normalise une valeur de note ; renvoie '' si invalide.
    function sanitize_rating($value) {
        $value = trim((string)$value);
        return array_key_exists($value, rating_definitions()) ? $value : '';
    }
}

// Fonction pour générer un UUID unique
function generate_uuid() {
    return sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}

// Fonction pour vérifier si une image existe
function check_image_exists($image_path) {
    return !empty($image_path) && file_exists($image_path);
}

// Fonction pour obtenir les valeurs uniques d'un champ spécifique
function get_unique_values($data, $field) {
    $values = [];
    foreach ($data as $series) {
        if (isset($series[$field])) {
            if (is_array($series[$field])) {
                foreach ($series[$field] as $value) {
                    $value = trim($value);
                    if (!empty($value) && !in_array($value, $values, true)) {
                        $values[] = $value;
                    }
                }
            } else {
                $value = trim($series[$field]);
                if (!empty($value) && !in_array($value, $values, true)) {
                    $values[] = $value;
                }
            }
        }
    }
    return $values;
}

// ── Fonctions également définies localement par index.php ────────────────────
// index.php possède ses propres implémentations (recherche publique). Les
// déclarations de haut niveau y étant compilées avant l'exécution du require,
// ces gardes laissent la version de la page en place et évitent la fatale.
if (!function_exists('series_latest_date')) {

// Récupère la date la plus récente (added_at ou read_at) parmi les tomes d'une série
function series_latest_date($series, $field) {
    $dates = [];
    foreach ($series['volumes'] ?? [] as $v) {
        if (!empty($v[$field])) {
            $dates[] = $v[$field];
        }
    }
    if (empty($dates)) {
        return '0000-00-00';
    }
    return max($dates);
}

// Fonction pour trier les séries
function sort_series(&$data, $sort_by, $sort_order) {
    usort($data, function($a, $b) use ($sort_by, $sort_order) {
        if ($sort_by === 'added_at' || $sort_by === 'read_at') {
            $a_val = series_latest_date($a, $sort_by);
            $b_val = series_latest_date($b, $sort_by);
            return $sort_order === 'asc' ? strcmp($a_val, $b_val) : strcmp($b_val, $a_val);
        }
        if ($sort_by === 'volumes') {
            return $sort_order === 'asc'
                ? count($a['volumes']) - count($b['volumes'])
                : count($b['volumes']) - count($a['volumes']);
        } elseif ($sort_by === 'rereads') {
            $a_val = (int) (is_anime($a) ? ($a['rewatch_count'] ?? 0) : ($a['reread_count'] ?? 0));
            $b_val = (int) (is_anime($b) ? ($b['rewatch_count'] ?? 0) : ($b['reread_count'] ?? 0));
            return $sort_order === 'asc' ? $a_val - $b_val : $b_val - $a_val;
        } elseif ($sort_by === 'categories') {
            $a_categories = implode(', ', $a['categories'] ?? []);
            $b_categories = implode(', ', $b['categories'] ?? []);
            return $sort_order === 'asc'
                ? strcasecmp($a_categories, $b_categories)
                : strcasecmp($b_categories, $a_categories);
        } elseif ($sort_by === 'author' || $sort_by === 'publisher') {
            // Les anciens champs scalaires author/publisher ont été remplacés
            // par la liste `contributors` (voir la migration « Personnalités »,
            // config.php) : on trie ici sur les noms des contributeurs du rôle
            // correspondant, joints par virgule (plusieurs auteurs/éditeurs
            // possibles désormais) — une série animée (sans contributeurs) se
            // retrouve donc naturellement triée comme si le champ était vide.
            $role = $sort_by === 'author' ? 'auteur' : 'editeur';
            $a_val = function_exists('series_contributors_names_text') ? series_contributors_names_text($a, $role) : '';
            $b_val = function_exists('series_contributors_names_text') ? series_contributors_names_text($b, $role) : '';
            return $sort_order === 'asc' ? strcasecmp($a_val, $b_val) : strcasecmp($b_val, $a_val);
        } else {
            return $sort_order === 'asc'
                ? strcasecmp($a[$sort_by], $b[$sort_by])
                : strcasecmp($b[$sort_by], $a[$sort_by]);
        }
    });
}

} // end function_exists guard (series_latest_date, sort_series)

// Fonction pour trier les tomes par numéro
function sort_volumes(&$volumes) {
    usort($volumes, function($a, $b) {
        return $a['number'] - $b['number'];
    });
}

// Fonction pour trouver une série par son ID
function find_series_by_id($data, $series_id) {
    foreach ($data as $key => $series) {
        if ($series['id'] === $series_id) {
            return [
                'key' => $key,
                'index' => array_search($series, $data),
                'data' => $series
            ];
        }
    }
    return null;
}

// Fonction pour normaliser une chaîne de caractères pour la recherche (insensible aux accents et à la casse).
// (garde function_exists : index.php fournit sa propre version)
if (!function_exists('normalize_string')) {
function normalize_string($string) {
    // Remplace les caractères accentués par leurs équivalents non accentués
    $table = [
        'À'=>'A', 'Á'=>'A', 'Â'=>'A', 'Ã'=>'A', 'Ä'=>'A', 'Å'=>'A', 'Æ'=>'AE',
        'Ç'=>'C', 'È'=>'E', 'É'=>'E', 'Ê'=>'E', 'Ë'=>'E', 'Ì'=>'I', 'Í'=>'I',
        'Î'=>'I', 'Ï'=>'I', 'Ð'=>'D', 'Ñ'=>'N', 'Ò'=>'O', 'Ó'=>'O', 'Ô'=>'O',
        'Õ'=>'O', 'Ö'=>'O', 'Ø'=>'O', 'Ù'=>'U', 'Ú'=>'U', 'Û'=>'U', 'Ü'=>'U',
        'Ý'=>'Y', 'ß'=>'s', 'à'=>'a', 'á'=>'a', 'â'=>'a', 'ã'=>'a', 'ä'=>'a',
        'å'=>'a', 'æ'=>'ae', 'ç'=>'c', 'è'=>'e', 'é'=>'e', 'ê'=>'e', 'ë'=>'e',
        'ì'=>'i', 'í'=>'i', 'î'=>'i', 'ï'=>'i', 'ð'=>'d', 'ñ'=>'n', 'ò'=>'o',
        'ó'=>'o', 'ô'=>'o', 'õ'=>'o', 'ö'=>'o', 'ø'=>'o', 'ù'=>'u', 'ú'=>'u',
        'û'=>'u', 'ü'=>'u', 'ý'=>'y', 'ÿ'=>'y', 'Ŕ'=>'R', 'ŕ'=>'r',
    ];
    $string = strtr($string, $table);
    // Convertit en minuscules et supprime les caractères non alphanumériques
    $string = mb_strtolower($string, 'UTF-8');
    $string = preg_replace('/[^a-z0-9]/', '', $string);
    return $string;
}

} // end function_exists guard (normalize_string)

// Statut de la série
function get_status_icon($status) {
    switch ($status) {
        case 'terminee': return '✅';
        case 'enpause': return '⏳';
        case 'abandonnee': return '⛔';
        default: return '▶️';
    }
}

// ──────────────────────────────────────────────────────────────────────────────
// Mise en lumière du profil admin (bloc « Mise en lumière »)
// ──────────────────────────────────────────────────────────────────────────────
// Jusqu'à 5 séries par type (manga / anime), choisies par l'admin parmi sa
// collection, affichées sur son profil (page dédiée + modale publique
// « Qui suis-je ? »). Stockage : option 'admin_highlights', JSON
// {"manga": [id, id, …], "anime": [id, id, …]}, au plus 5 identifiants par
// type. Les identifiants sont ceux de la table `series` (mêmes UUID que
// partout ailleurs) ; une série supprimée depuis disparaît simplement de la
// mise en lumière au prochain calcul (jamais de nettoyage actif nécessaire,
// cf. profil_highlighted_series() qui ne renvoie que ce qui existe encore).
if (!function_exists('series_highlights_max')) {
    function series_highlights_max(): int {
        return 5;
    }
}

// Décode l'option 'admin_highlights' en tableau ['manga' => [...], 'anime' => [...]],
// normalisé (clés toujours présentes, identifiants uniques, plafond respecté).
function profil_get_highlight_ids(array $options): array {
    $out = array_fill_keys(series_type_keys(), []);
    $raw = $options['admin_highlights'] ?? '';
    if ($raw === '') return $out;
    $decoded = json_decode((string)$raw, true);
    if (!is_array($decoded)) return $out;

    foreach (series_type_keys() as $type) {
        $ids = $decoded[$type] ?? [];
        if (!is_array($ids)) continue;
        $clean = [];
        foreach ($ids as $id) {
            $id = trim((string)$id);
            if ($id === '' || in_array($id, $clean, true)) continue;
            $clean[] = $id;
            if (count($clean) >= series_highlights_max()) break;
        }
        $out[$type] = $clean;
    }
    return $out;
}

// Séries effectivement mises en lumière, décorées pour l'affichage
// (thumbnail, format, etc. via decorate_series_for_display()), dans l'ordre
// choisi par l'admin. $data doit provenir de load_data() (ou d'un
// sous-ensemble contenant au moins les séries visées) ; une entrée dont l'id
// ne correspond plus à aucune série (supprimée depuis) est simplement omise.
//
// $visible_only restreint aux séries dont la collection n'est pas cachée par
// les réglages de visibilité (mode privé / masquage mature) — utilisé côté
// public, jamais côté admin (qui doit voir sa sélection telle quelle).
function profil_highlighted_series(array $data, array $options, bool $visible_only = false): array {
    $ids_by_type = profil_get_highlight_ids($options);
    $by_id = [];
    foreach ($data as $s) {
        $by_id[$s['id']] = $s;
    }

    $out = array_fill_keys(series_type_keys(), []);
    foreach ($ids_by_type as $type => $ids) {
        foreach ($ids as $id) {
            if (!isset($by_id[$id])) continue; // série supprimée depuis
            $series = $by_id[$id];
            if (series_type($series) !== $type) continue; // cohérence défensive
            if ($visible_only) {
                if (is_private_mode($options, $type)) continue;
                if (is_hide_mature($options, $type) && !empty($series['mature'])) continue;
            }
            $out[$type][] = decorate_series_for_display($series);
        }
    }
    return $out;
}

// Le bloc « Mise en lumière » a-t-il quelque chose à montrer publiquement ?
// (au moins une série visible, tous types confondus)
function profil_has_visible_highlights(array $data, array $options): bool {
    foreach (profil_highlighted_series($data, $options, true) as $list) {
        if (!empty($list)) return true;
    }
    return false;
}

// ──────────────────────────────────────────────────────────────────────────────
// CACHE-BUSTING DES ASSETS STATIQUES (CSS / JS)
// ──────────────────────────────────────────────────────────────────────────────
// Sans paramètre de version, un navigateur peut continuer à servir une
// ancienne copie d'un fichier CSS/JS depuis son cache après une mise à jour
// du site, jusqu'à un rechargement forcé (Ctrl+F5) par l'utilisateur. Cette
// fonction ajoute automatiquement « ?v=<empreinte> » à l'URL d'un asset, en
// se basant sur sa date de dernière modification sur le disque (comme le
// fait déjà theme_link_tag() pour le CSS de thème, ici généralisé à tous les
// CSS et JS du site) : le navigateur ne réutilise son cache que tant que le
// fichier n'a pas changé, et va systématiquement chercher la version fraîche
// dès qu'il est republié (nouvelle mise à jour, ou après l'outil « Vider le
// cache », qui republie main.css avec une date modifiée — voir
// fonctions/tools/cache.php).
//
// $path est un chemin RELATIF À LA RACINE DU PROJET (ex. "assets/css/main.css"),
// quelle que soit la profondeur de la page appelante : cette fonction déduit
// elle-même le préfixe "../" nécessaire à partir de PHP_SELF, exactement
// comme theme_link_tag() le fait déjà.
// Version manuelle de cache-busting, stockée en base (option
// 'cache_bust_version'). Sert de PLANCHER MINIMUM pour asset_url() : même si
// le serveur web n'a pas les droits d'écriture sur assets/css ou assets/js
// (cas fréquent en hébergement mutualisé, où les fichiers appartiennent à
// l'utilisateur FTP et sont en lecture seule pour PHP), l'outil « Vider le
// cache » reste capable de forcer le renouvellement en incrémentant
// simplement ce compteur — sans jamais avoir besoin d'écrire sur le disque.
// Vaut 0 tant que l'outil n'a jamais été utilisé (aucune option à créer par
// avance : load_options()/save_options() gèrent déjà les clés manquantes).
function cache_bust_manual_version(): int {
    static $cached = null;
    if ($cached !== null) return $cached;
    if (!function_exists('load_options')) return 0;
    try {
        $options = load_options();
        $cached  = (int)($options['cache_bust_version'] ?? 0);
    } catch (Exception $e) {
        $cached = 0;
    }
    return $cached;
}

function asset_url(string $path): string {
    $v = max(@filemtime($path) ?: 0, cache_bust_manual_version());
    if ($v === 0) {
        $v = defined('SITE_VERSION') ? SITE_VERSION : time();
    }
    $php_self = str_replace('\\', '/', $_SERVER['PHP_SELF'] ?? '');
    // Profondeur du script courant sous la racine du projet : pages/outils/
    // est deux crans sous la racine, pages/ un seul, la racine elle-même
    // zéro. On compte les segments "/pages/" et "/outils/" plutôt que de
    // reconnaître un par un les scripts existants, pour rester correct si un
    // nouveau sous-dossier apparaît.
    $depth = 0;
    if (strpos($php_self, '/pages/outils/') !== false) {
        $depth = 2;
    } elseif (strpos($php_self, '/pages/') !== false) {
        $depth = 1;
    }
    $prefix = str_repeat('../', $depth);
    return $prefix . $path . '?v=' . $v;
}

// Émet une balise <link rel="stylesheet"> pour un CSS, avec cache-busting.
function asset_css_tag(string $path): string {
    return '<link rel="stylesheet" href="' . htmlspecialchars(asset_url($path), ENT_QUOTES) . '">';
}

// Émet une balise <script> pour un JS, avec cache-busting.
function asset_js_tag(string $path): string {
    return '<script src="' . htmlspecialchars(asset_url($path), ENT_QUOTES) . '"></script>';
}

// Récupère la dernière version publiée sur Gitea (null si indisponible).
if (!function_exists('get_latest_version_from_gitea')) {
    function get_latest_version_from_gitea() {
        if (!function_exists('curl_init')) return null;
        $ch = curl_init('https://git.crystalyx.net/api/v1/repos/Esenjin_Asakha/Lengas/releases/latest');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Lengas-Version-Checker');
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        $response = curl_exec($ch);
        unset($ch); // curl_close() : no-op depuis PHP 8.0, déprécié en PHP 8.5
        if ($response) {
            $decoded = json_decode($response, true);
            if (isset($decoded['tag_name'])) return ltrim($decoded['tag_name'], 'v');
        }
        return null;
    }
}