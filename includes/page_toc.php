<?php
// ────────────────────────────────────────────────────────────────────────────
// includes/page_toc.php — Sommaire latéral des pages longues (Options, Profil)
//
// Une seule colonne de liens d'ancre, collée à l'écran, à droite du
// formulaire. Le formulaire reste d'un seul tenant (et non découpé en
// onglets) : tout s'enregistre d'un coup, et un champ obligatoire vide n'est
// jamais caché dans un onglet fermé. Sans JavaScript, les liens fonctionnent ;
// assets/js/admin/page-toc.js ne fait que surligner la section affichée.
// ────────────────────────────────────────────────────────────────────────────

// $groups : [titre de groupe ('' = aucun) => [id de la section => libellé]].
// $form_id / $submit_name : formulaire que le bouton du sommaire enregistre.
// Sans $form_id (page sans formulaire, ex. Documentation), pas de bouton.
function render_page_toc(array $groups, string $form_id = '', string $submit_name = ''): void {
    ?>
    <nav class="page-toc" aria-label="Sections de la page">
        <?php foreach ($groups as $group => $sections): ?>
            <?php if ($group !== ''): ?>
                <p class="page-toc-group"><?= htmlspecialchars($group) ?></p>
            <?php endif; ?>
            <?php foreach ($sections as $id => $label): ?>
                <a class="page-toc-link" href="#<?= htmlspecialchars($id) ?>"><?= htmlspecialchars($label) ?></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
        <?php if ($form_id !== ''): ?>
        <button type="submit" form="<?= htmlspecialchars($form_id) ?>" name="<?= htmlspecialchars($submit_name) ?>" class="button button-opt page-toc-submit">Enregistrer</button>
        <?php endif; ?>
    </nav>
    <?php
}
