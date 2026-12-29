<?php
// includes/version_check.php — Versions disponibles, d'après les tags Gitea.
//
// La liste est gardée en base (option 'version_check_cache') : le menu latéral
// de l'admin l'interroge à chaque page, sans appeler Gitea à chaque fois.

const VERSION_CHECK_TTL       = 6 * 3600; // après une réponse de Gitea
const VERSION_CHECK_RETRY_TTL = 15 * 60;  // après un échec

// Interroge Gitea. Renvoie les numéros de version, ou null en cas d'échec.
function lengas_fetch_gitea_tags(): ?array {
    if (!function_exists('curl_init') || !preg_match('#^(https?://[^/]+)/([^/]+/[^/]+?)/?$#', URL_GITEA, $m)) {
        return null;
    }

    $versions = [];
    for ($page = 1; $page <= 5; $page++) {
        $ch = curl_init($m[1] . '/api/v1/repos/' . $m[2] . '/tags?limit=50&page=' . $page);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Lengas-Version-Checker');
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        $response  = curl_exec($ch);
        $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        $tags = ($response !== false && $http_code === 200) ? json_decode($response, true) : null;
        if (!is_array($tags)) return null;

        foreach ($tags as $tag) {
            // Seuls les tags « x.y.z » (avec ou sans « v ») sont des versions.
            if (preg_match('/^v?(\d+\.\d+\.\d+)$/', $tag['name'] ?? '', $v)) {
                $versions[] = $v[1];
            }
        }
        if (count($tags) < 50) break;
    }
    return $versions;
}

// Toutes les versions connues, de la plus ancienne à la plus récente.
function lengas_available_versions(): array {
    $cache = json_decode(load_options()['version_check_cache'] ?? '', true);
    if (is_array($cache) && time() < ($cache['expires'] ?? 0)) {
        return $cache['versions'] ?? [];
    }

    $versions = lengas_fetch_gitea_tags();
    if ($versions === null) {
        // Gitea injoignable : on garde l'ancienne liste et on réessaiera.
        $versions = $cache['versions'] ?? [];
        $ttl = VERSION_CHECK_RETRY_TTL;
    } else {
        usort($versions, 'version_compare');
        $ttl = VERSION_CHECK_TTL;
    }

    save_options(['version_check_cache' => json_encode(['expires' => time() + $ttl, 'versions' => $versions])]);
    return $versions;
}

// Versions publiées après celle installée, de la plus ancienne à la plus récente.
function lengas_newer_versions(): array {
    return array_values(array_filter(
        lengas_available_versions(),
        fn($v) => version_compare($v, SITE_VERSION, '>')
    ));
}
