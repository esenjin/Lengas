<?php
// includes/version_modal.php — Modale « Mise à jour disponible » (admin).
// Incluse par includes/sidebar.php seulement quand $__newer_versions n'est pas vide.
$__latest = end($__newer_versions);
$__count  = count($__newer_versions);
$__release_url = fn(string $v): string => URL_GITEA . '/releases/tag/' . rawurlencode($v);
?>
<div class="modal" id="version-modal" role="dialog" aria-modal="true" aria-labelledby="version-modal-title">
    <div class="modal-content version-modal-content">
        <span class="close-modal" id="close-version-modal">&times;</span>
        <h2 id="version-modal-title">Mise à jour disponible</h2>

        <dl class="version-modal-list">
            <dt>Version actuelle</dt>
            <dd><?= htmlspecialchars(SITE_VERSION) ?></dd>
            <dt>Dernière version</dt>
            <dd><a href="<?= htmlspecialchars($__release_url($__latest)) ?>" target="_blank" rel="noopener"><?= htmlspecialchars($__latest) ?></a></dd>
        </dl>

        <?php if ($__count > 1): ?>
        <div class="version-modal-warning">
            <p><strong><?= $__count ?> versions vous séparent de la dernière.</strong>
               Lisez chacune de ces publications : une mise à jour obligatoire ou importante
               peut se trouver entre les deux.</p>
            <ul>
                <?php foreach ($__newer_versions as $__v): ?>
                <li><a href="<?= htmlspecialchars($__release_url($__v)) ?>" target="_blank" rel="noopener"><?= htmlspecialchars($__v) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <h3>Comment mettre à jour</h3>
        <ol class="version-modal-steps">
            <li>Faites une sauvegarde (Outils → Sauvegardes).</li>
            <li>Lisez la publication : prérequis (version de PHP…) et consignes particulières.</li>
            <li>Téléchargez et extrayez l'archive, puis supprimez-y <code>generate_password.php</code>.</li>
            <li>Sur le serveur, supprimez tout <strong>sauf</strong> <code>bdd/</code>, <code>saves/</code>,
                <code>uploads/</code> et <code>vestikan/vestikan-config.php</code>.</li>
            <li>Téléversez les nouveaux fichiers.</li>
        </ol>
        <p>Ne sautez jamais plusieurs versions majeures : installez-les une par une.</p>

        <p><a href="<?= htmlspecialchars(URL_GITEA . '/releases') ?>" target="_blank" rel="noopener">Voir toutes les publications</a></p>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('version-modal');
    var close = function () { modal.classList.remove('modal-active'); };
    document.getElementById('version-alert-btn').addEventListener('click', function () {
        modal.classList.add('modal-active');
    });
    document.getElementById('close-version-modal').addEventListener('click', close);
    modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
})();
</script>
