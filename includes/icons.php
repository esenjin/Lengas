<?php
// ──────────────────────────────────────────────────────────────────────────────
// includes/icons.php — Icônes du site, hébergées localement
// ──────────────────────────────────────────────────────────────────────────────
// Les icônes (jeu Material Design Icons) vivent dans assets/img/icons/mdi/, un
// fichier SVG par icône. Elles sont insérées dans la page sous forme de
// « data URI », déjà teintées : ni requête supplémentaire, ni service externe.
//
// AJOUTER UNE ICÔNE : télécharger son SVG sur https://icon-sets.iconify.design/mdi/
// (sans choisir de couleur : il doit contenir fill="currentColor"), et le déposer
// dans ce dossier sous son nom d'origine, ex. « book-plus.svg ».
// ──────────────────────────────────────────────────────────────────────────────

/** SVG brut d'une icône, nommée « history », « mdi:history » ou « mdi/history ». */
function icon_svg(string $name): string {
    static $cache = [];
    $name = preg_replace('#^mdi[:/]#', '', $name);
    if (!isset($cache[$name])) {
        $file = __DIR__ . '/../assets/img/icons/mdi/' . basename($name) . '.svg';
        $svg  = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if ($svg === '') {
            error_log("Lengas : icône introuvable, $name");
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"/>'; // vide plutôt que cassée
        }
        $cache[$name] = $svg;
    }
    return $cache[$name];
}

/** Valeur d'attribut src d'une icône teintée (couleur CSS, ex. « #9ca3af »). */
function icon_url(string $name, string $color = 'currentColor'): string {
    $svg = str_replace('currentColor', htmlspecialchars($color, ENT_QUOTES), icon_svg($name));
    return 'data:image/svg+xml,' . rawurlencode($svg);
}

/**
 * Équivalent JS pour les scripts qui créent ou reteintent des icônes : déclare
 * window.iconUrl(nom, couleur), limité aux icônes listées dans $names.
 */
function icon_js_tag(array $names): string {
    $svgs = [];
    foreach ($names as $name) {
        $svgs[preg_replace('#^mdi[:/]#', '', $name)] = icon_svg($name);
    }
    return '<script>
        window.iconUrl = (function (svgs) {
            return function (name, color) {
                var svg = svgs[name.replace(/^mdi[:\/]/, "")] || "";
                return "data:image/svg+xml," + encodeURIComponent(svg.replace(/currentColor/g, color));
            };
        })(' . json_encode($svgs, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) . ');
    </script>';
}
