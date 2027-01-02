<?php
// ────────────────────────────────────────────────────────────────────────────
// pages/outils/outil-documentation.php — Outil « Documentation »
//
// Documentation complète du site (le README n'en garde que l'essentiel).
// Page statique : aucun endpoint, aucune écriture.
//
// Ajouter une section : un <section class="doc-section" id="..."> ci-dessous,
// et la même ancre dans le sommaire (render_page_toc, en bas de fichier).
//
// Captures : déposer assets/img/doc/<nom>.png (ou .jpg / .webp). Tant que le
// fichier manque, un cadre indique son nom à sa place.
// ────────────────────────────────────────────────────────────────────────────

require __DIR__ . '/_bootstrap.php';
require 'includes/page_toc.php';

// Illustration de la documentation (chemins résolus depuis la racine).
function doc_figure(string $name, string $caption): void {
    $found = null;
    foreach (['png', 'jpg', 'webp'] as $ext) {
        if (is_file("assets/img/doc/$name.$ext")) { $found = "assets/img/doc/$name.$ext"; break; }
    }
    echo '<figure class="doc-figure">';
    if ($found !== null) {
        $url = htmlspecialchars(asset_url($found), ENT_QUOTES);
        // Dimensions annoncées : la place est réservée avant le chargement
        // différé, sans quoi les sections se décalent pendant un saut du sommaire.
        $size = getimagesize($found);
        echo '<a href="' . $url . '" target="_blank" rel="noopener"><img src="' . $url
            . '" alt="' . htmlspecialchars($caption, ENT_QUOTES) . '" ' . ($size[3] ?? '') . ' loading="lazy"></a>';
    } else {
        echo '<div class="doc-figure-missing">Capture à ajouter : <code>assets/img/doc/'
            . htmlspecialchars($name) . '.png</code></div>';
    }
    echo '<figcaption>' . htmlspecialchars($caption) . '</figcaption></figure>';
}

$gitea   = htmlspecialchars(URL_GITEA, ENT_QUOTES);
$release = fn(string $v): string => '<a href="' . $gitea . '/releases/tag/' . $v . '" target="_blank" rel="noopener">' . $v . '</a>';

$tool_title      = 'Documentation';
$tool_subtitle   = 'Tout le fonctionnement de Lengas, point par point.';
$tool_main_class = 'page-main--toc';
require __DIR__ . '/_layout_head.php';
?>

<div class="page-toc-layout">
<div class="doc-content">

<!-- ═══════════════════════════ Prise en main ═══════════════════════════ -->

<section class="doc-section" id="presentation">
    <h2>Présentation</h2>
    <p>Lengas est une application web pour gérer et suivre une collection de mangas, de light-novels et d'animés.</p>

    <h3>Deux collections cloisonnées</h3>
    <p>Chaque série porte un type : <strong>manga</strong> (light-novels compris) ou <strong>anime</strong>. La <strong>Mangathèque</strong> et l'<strong>Animethèque</strong> ont chacune leur section dans le menu latéral et restent séparées de bout en bout : recherche, tri, pagination, compteurs, filtres, statistiques et options de visibilité. Seule l'autocomplétion de la recherche traverse les deux : chaque suggestion porte un badge de type coloré, et la choisir bascule vers la bonne collection.</p>

    <h3>Interface</h3>
    <ul>
        <li>Design responsive, actions dans des modales (toujours ouvertes en haut).</li>
        <li>Menu latéral en sections : Mangathèque, Animethèque, Hors collection, Mutualisé, Divers, Gestion.</li>
        <li>« Mangas à lire » et « Animés à visionner » affichent les séries en cours et celles pas encore commencées, les plus récemment avancées en tête.</li>
        <li>En bas du menu : actualiser, se déconnecter et numéro de version (lien vers le dépôt).</li>
    </ul>
    <?php doc_figure('admin-mangatheque', 'La Mangathèque côté administration'); ?>
</section>

<section class="doc-section" id="installation">
    <h2>Prérequis et installation</h2>
    <h3>Prérequis</h3>
    <ul>
        <li>Serveur web (Apache, Nginx).</li>
        <li><strong>PHP 8.5 ou supérieur</strong> : sur une version plus ancienne, le site affiche un message explicite et ne démarre pas. La version détectée est visible dans l'outil « Vérification d'intégrité du site ».</li>
        <li>Extensions PHP : <code>pdo_sqlite</code> (base de données), <code>curl</code> (Anilist, MangaUpdates, Babengas, Vestikan), <code>zip</code> (sauvegardes), <code>fileinfo</code> (validation des images téléversées).</li>
        <li>Droits d'écriture (chmod 0774) sur <code>bdd/</code>, <code>saves/</code> et <code>uploads/</code>.</li>
        <li><strong>Accès web interdit à <code>bdd/</code> et <code>saves/</code>.</strong> Sous Apache, le <code>.htaccess</code> fourni s'en charge. Nginx ignore les <code>.htaccess</code> : ajoutez impérativement la règle ci-dessous, sans quoi la base et les sauvegardes sont téléchargeables par n'importe qui.</li>
    </ul>
    <pre><code>location ~ ^/(chemin-de-lengas/)?(bdd|saves)/ { deny all; return 404; }
location ~ \.(db|db-shm|db-wal|zip)$         { deny all; return 404; }</code></pre>
    <p>L'outil d'intégrité teste directement l'accès à la base et à la dernière sauvegarde.</p>
    <p>Facultatifs : un service <a href="#babengas">Babengas</a> (version 2.0.0 minimum) et une instance <a href="#vestikan">Vestikan</a>.</p>

    <h3>Installation</h3>
    <ol>
        <li>Télécharger la <a href="<?= $gitea ?>/releases" target="_blank" rel="noopener">dernière publication</a>.</li>
        <li>Éditer <code>generate_password.php</code> pour y indiquer le mot de passe voulu (8 caractères minimum).</li>
        <li>Téléverser les fichiers sur le serveur.</li>
        <li>Exécuter <code>generate_password.php</code>.</li>
        <li><strong>Supprimer <code>generate_password.php</code>.</strong></li>
    </ol>

    <h3>Mot de passe oublié</h3>
    <p><code>generate_password.php</code> refuse de remplacer un mot de passe existant. Pour le réinitialiser, déposez un fichier vide nommé <code>RESET_PASSWORD</code> dans <code>bdd/</code> (par FTP, par exemple), puis suivez les étapes 2 à 5. Le fichier <code>RESET_PASSWORD</code> est supprimé automatiquement et toutes les sessions sont fermées. Pour changer un mot de passe connu, passez par la page « Options ».</p>
</section>

<section class="doc-section" id="mise-a-jour">
    <h2>Mise à jour</h2>
    <p>Quand une version plus récente existe (d'après les tags du dépôt, relus toutes les 6 heures), une alerte apparaît à côté du numéro de version dans le menu d'administration. Elle indique la version installée, la dernière, et toutes les publications intermédiaires à lire.</p>

    <h3>Mise à jour classique</h3>
    <ol>
        <li>Faire une <a href="#outils-site">sauvegarde</a>.</li>
        <li>Télécharger la dernière publication et extraire l'archive.</li>
        <li><strong>Y supprimer <code>generate_password.php</code>.</strong></li>
        <li>Sur le serveur, tout supprimer <strong>sauf</strong> <code>bdd/</code>, <code>saves/</code>, <code>uploads/</code> (et leur contenu) ainsi que <code>vestikan/vestikan-config.php</code> s'il existe.</li>
        <li>Téléverser les fichiers extraits.</li>
    </ol>
    <p>Si l'affichage semble ancien ensuite, utilisez l'outil « Vider le cache ».</p>

    <h3>Depuis d'anciennes versions majeures</h3>
    <p><strong>Ne sautez jamais plusieurs versions majeures</strong>, faites-les une par une :</p>
    <ul>
        <li><strong>1.x vers 2.0</strong>, voir <?= $release('2.0.0') ?> : refonte complète du code.</li>
        <li><strong>2.x vers 3.0</strong>, voir <?= $release('3.0.0') ?> : passage de JSON à SQLite, récupération des données via Nautiljon.</li>
        <li><strong>3.0 vers 3.1</strong>, voir <?= $release('3.1.0') ?> : abandon de Nautiljon.</li>
        <li><strong>3.1+ vers 4.0</strong>, voir <?= $release('4.0.0') ?> : Animethèque et intégration Anilist.</li>
    </ul>
    <p>Exemple : depuis une 2.2.1, installez la 3.0, puis la 3.1, puis la dernière.</p>
    <p>Étapes recommandées (non obligatoires) si vous venez d'une version antérieure :</p>
    <ul>
        <li><?= $release('3.3.0') ?> : migration des séries « lues ailleurs » (à partir d'une 2.1.0, elles n'existaient pas avant).</li>
        <li><?= $release('3.6.0') ?> : enregistrement en masse des dates de lecture.</li>
        <li><?= $release('4.3.1') ?> : ajout en masse des URL Manga News (Babengas 2.0.0 minimum si vous l'utilisez).</li>
    </ul>
</section>

<section class="doc-section" id="importer">
    <h2>Importer une base de données</h2>
    <ol>
        <li>Créer une sauvegarde sur l'instance d'origine (« Outils » → « Sauvegardes »).</li>
        <li>Extraire l'archive.</li>
        <li>Facultatif : supprimer <code>uploads/</code> et <code>bdd/lengas.db</code> sur le site de destination.</li>
        <li>Déposer les dossiers <code>bdd/</code> et <code>uploads/</code> extraits à la racine du site (écraser si nécessaire).</li>
        <li>Facultatif : lancer la « Vérification d'intégrité du site ».</li>
    </ol>
</section>

<!-- ═══════════════════════════ La collection ═══════════════════════════ -->

<section class="doc-section" id="mangatheque">
    <h2>Mangathèque</h2>
    <h3>Séries</h3>
    <ul>
        <li>Ajout, modification et suppression.</li>
        <li><strong>URL MangaUpdates</strong> : suivi du nombre de tomes et du statut de publication. Remplissage en masse avec l'outil « Association MangaUpdates ».</li>
        <li><strong>URL Manga News</strong> : tomes parus en France et statut de la VF, via <a href="#babengas">Babengas</a>.</li>
    </ul>
    <?php doc_figure('ajout-serie', 'Ajout d\'une série'); ?>

    <h3>Contributeurs</h3>
    <p>Chaque série liste un ou plusieurs contributeurs, avec un nom et un rôle : Auteur, Scénariste, Dessinateur, Illustrateur, Coloriste, Traducteur, Adaptateur, Lettreur, Éditeur, ou « Autre » avec précision libre. Une même personne peut avoir plusieurs rôles. Au moins un « Auteur » et un « Éditeur » sont requis à la création ; le bouton « + » ajoute des lignes.</p>

    <h3>Tomes</h3>
    <ul>
        <li>Ajout, modification et suppression, à l'unité ou en nombre.</li>
        <li>Statut de lecture par tome : à lire, en cours, terminé.</li>
        <li>Marquage des tomes <strong>collector</strong> et du <strong>dernier</strong> tome.</li>
    </ul>
    <?php doc_figure('edition-serie', 'Modification d\'une série et de ses tomes'); ?>
</section>

<section class="doc-section" id="animetheque">
    <h2>Animethèque</h2>
    <h3>Ajouter un animé</h3>
    <p>Recherche Anilist par titre ou identifiant : jusqu'à 10 résultats, puis import complet de la fiche choisie. Une série pas encore diffusée ne peut pas rejoindre l'Animethèque : elle part dans la <a href="#envies">liste d'envies</a>.</p>
    <?php doc_figure('ajout-anime', 'Recherche d\'un animé sur Anilist'); ?>

    <h3>Épisodes</h3>
    <ul>
        <li>La liste des épisodes est entièrement gérée par Anilist : aucun ajout ni suppression manuels.</li>
        <li>Seuls le <strong>statut</strong> (à voir, en cours, terminé) et la <strong>date de visionnage</strong> se modifient.</li>
        <li>Sur une carte, « + » passe le premier épisode non terminé en « terminé » ; « tout marquer comme terminé » reste disponible.</li>
    </ul>

    <h3>Éditions physiques</h3>
    <p>Jusqu'à 5 par série, chacune avec un commentaire libre de 100 caractères.</p>
    <p>Voir aussi <a href="#anilist">l'intégration Anilist</a> : champs modifiables et synchronisation.</p>
</section>

<section class="doc-section" id="statuts">
    <h2>Statuts et notation</h2>
    <h3>Statuts</h3>
    <ul>
        <li>Lecture ou visionnage : à débuter / à voir, en cours, terminée, abandonnée.</li>
        <li>« Lecture abandonnée » ou « Visionnage abandonné » pour les séries dont on arrête le suivi.</li>
        <li>« Lue ailleurs » (mangas seulement) : série lue sans la posséder (bibliothèque, ami, revendue…).</li>
        <li>Séries favorites et contenu mature (vignette floutée).</li>
    </ul>

    <h3>Notation</h3>
    <p>Note facultative par série : ☺️ « J'ai apprécié », 😑 « Mi-figue mi-raisin », 😠 « Je n'ai pas aimé ».</p>
    <ul>
        <li>Réglable à l'ajout et à la modification.</li>
        <li>Proposée en fin de lecture, quand le dernier tome passe en « terminé » (« Plus tard » pour ignorer).</li>
        <li>Pour un animé importé, la note Anilist (0-100) est convertie.</li>
        <li>Affichée en emoji sur la carte côté admin et dans la fiche publique.</li>
    </ul>
</section>

<section class="doc-section" id="recherche">
    <h2>Recherche, tri et filtres</h2>
    <ul>
        <li><strong>Recherche</strong> avec autocomplétion (titres, contributeurs, catégories, genres, et pour les animés studios et titres alternatifs).</li>
        <li><strong>Tri</strong> : nom, catégories, nombre de tomes ou d'épisodes, relectures ou revisionnages, date d'ajout, date de lecture ou de visionnage.</li>
        <li><strong>Statuts</strong> : publication, classe d'âge, favoris, lecture ou visionnage, lues ailleurs (mangas), critique, édition physique (animés), notation.</li>
        <li><strong>Affiner</strong> : catégories et genres présents dans la collection.</li>
        <li>Chaque filtre se combine en « OU » ou en « ET » ; « Statuts » et « Affiner » se cumulent.</li>
    </ul>
    <?php doc_figure('filtres', 'Le panneau de filtres par statuts'); ?>
</section>

<section class="doc-section" id="envies">
    <h2>Liste d'envies</h2>
    <p>Les séries (mangas ou animés) à acquérir, ou pas encore diffusées, présentées en cartes : vignette, titre (rose pour un manga, bleu pour un animé), auteur ou studio, liens externes. Recherche, filtre par type et tri.</p>
    <ul>
        <li>Chaque carte permet d'<strong>ajouter à la collection</strong>, de <strong>modifier la fiche</strong> (mangas) ou de <strong>retirer</strong> l'envie.</li>
        <li><strong>Manga</strong> : ajout rapide (nom, auteur, éditeur) ou « Fiche complète… » (vignette, contributeurs, URL MangaUpdates et Manga News). Le nom, un auteur et un éditeur sont obligatoires. Au passage en collection, le formulaire est prérempli.</li>
        <li><strong>Animé</strong> : la recherche Anilist mémorise la fiche et télécharge la couverture ; un champ studio remplace l'auteur. L'ajout à la collection est immédiat. Les anciennes entrées incomplètes sont complétées depuis Anilist à l'ouverture de la page, par lots de 10.</li>
        <li><strong>Déplacer dans la liste</strong> : retire une série de la collection et la replace en envies, préremplie. Un avertissement bloquant s'affiche si des tomes ou des éditions sont prêtés.</li>
        <li>Les vignettes de la liste sont épargnées par le nettoyage des images orphelines et supprimées avec leur entrée.</li>
    </ul>
    <?php doc_figure('liste-envies', 'La liste d\'envies'); ?>
</section>

<section class="doc-section" id="prets">
    <h2>Prêts</h2>
    <ul>
        <li>Prêt d'un tome ou d'une plage de tomes d'une série.</li>
        <li>Retour à l'unité ou en masse par série.</li>
        <li>Prêt d'une <strong>édition physique</strong> d'animé : choisir la série, puis la version concernée si elle en a plusieurs. Seuls les animés ayant au moins une édition physique sont proposés.</li>
        <li>Une édition en cours de prêt est signalée par 🤝 sur la carte de la série (admin) et ne peut pas être retirée de la fiche avant son retour.</li>
    </ul>
    <?php doc_figure('prets', 'La page des prêts'); ?>
</section>

<section class="doc-section" id="critiques">
    <h2>Critiques</h2>
    <p>Un avis par série (manga ou animé), rédigé sur la page « Critiques ».</p>
    <ul>
        <li>Éditeur Markdown avec aperçu en direct, barre flottante (gras, italique, souligné, barré, titres, listes, citations, code, liens, images, médias) et annuler/rétablir. Re-cliquer sur un style le retire.</li>
        <li>Médias externes : YouTube, Vimeo, SoundCloud, fichiers audio ou vidéo directs.</li>
        <li>Alerte si la série n'est pas entièrement lue ou visionnée.</li>
        <li>Filtres par type et « Avec critique ».</li>
    </ul>
    <?php doc_figure('critique-editeur', 'L\'éditeur de critiques'); ?>

    <h3>Côté visiteurs</h3>
    <ul>
        <li>Badge ✏️ sur la série, critique lue dans une modale.</li>
        <li>Boutons « Critiques mangas » et « Critiques animés » dans le menu public.</li>
        <li>Bouton <strong>🔗 Partager</strong> : copie un lien qui ouvre directement la critique, avec un aperçu à son nom.</li>
    </ul>
    <?php doc_figure('critique-publique', 'Une critique et son bouton de partage'); ?>
</section>

<section class="doc-section" id="licences">
    <h2>Licences</h2>
    <p>Regroupez librement des séries (mangas et animés) sous une licence nommée : par exemple un manga et ses deux saisons animées.</p>
    <ul>
        <li>Une série appartient à une seule licence ; seules les séries en collection peuvent être ajoutées.</li>
        <li>Vignette : celle de la première série membre qui en a une, sinon le logo.</li>
        <li>Membres ordonnés (boutons ↑/↓), ajout et retrait.</li>
        <li>Côté public, le bouton « 📚 Licence » de la fiche ouvre la liste ordonnée.</li>
        <li>L'outil « Groupage de licences » suggère des regroupements.</li>
    </ul>
    <?php doc_figure('licences', 'La page des licences'); ?>
</section>

<!-- ═══════════════════════════ Côté public ═══════════════════════════ -->

<section class="doc-section" id="public">
    <h2>Accueil public</h2>
    <p>Vos visiteurs parcourent les deux collections avec la recherche, le tri et les filtres. Un clic sur une série ouvre sa fiche (informations, tomes ou épisodes, critique, licence). La légende du menu explique les couleurs et les pictogrammes.</p>
    <?php doc_figure('accueil-public', 'La page d\'accueil publique'); ?>
    <?php doc_figure('fiche-serie', 'La fiche d\'une série'); ?>
</section>

<section class="doc-section" id="personnalites">
    <h2>Personnalités</h2>
    <p>Annuaire public des contributeurs de la Mangathèque. Une personnalité regroupe tous les contributeurs portant exactement le même nom : deux orthographes donnent deux personnalités.</p>
    <ul>
        <li>Cartes avec vignette (série où la personne compte le plus de tomes, la plus ancienne à égalité), nombre de séries et rôles. Une vignette issue d'une série mature est floutée.</li>
        <li>Tri par nom, nombre de séries ou de rôles ; filtre par rôle avec compteur.</li>
        <li>Un clic sur une carte, ou sur un nom n'importe où sur le site, ouvre la liste de ses séries et rôles.</li>
        <li>Respecte le mode privé et le masquage des séries matures.</li>
    </ul>
    <?php doc_figure('personnalites', 'L\'annuaire des personnalités'); ?>
</section>

<section class="doc-section" id="statistiques">
    <h2>Statistiques</h2>
    <ul>
        <li><strong>Mangathèque</strong> : séries, tomes, valeur de la collection, collectors, prêts, lues ailleurs, répartition par statut… Auteurs et éditeurs sont comptés séparément ; les autres contributeurs sont regroupés, avec un filtre par rôle.</li>
        <li><strong>Animethèque</strong> : séries, épisodes, répartition par statut, genre, format et studio, favoris, notes, revisionnages, temps total de visionnage (durée réelle Anilist, sinon durée par format réglée dans les options).</li>
    </ul>
    <?php doc_figure('statistiques', 'La page des statistiques'); ?>
</section>

<section class="doc-section" id="historique">
    <h2>Historique</h2>
    <p>Journal des tomes lus et épisodes vus, jour par jour, du plus récent au plus ancien.</p>
    <ul>
        <li>Une carte par série et par jour, numéros condensés en plages (« 1 à 5, 8 »), cliquable vers la fiche.</li>
        <li>Relectures et revisionnages ont leur carte, datée de la dernière augmentation du compteur (date posée automatiquement, jamais rétroactivement).</li>
        <li>Recherche par nom (titres alternatifs compris), qui charge les jours plus anciens au besoin.</li>
        <li>Filtre par collection ; 30 jours affichés puis « Afficher plus ».</li>
        <li>Respecte le mode privé et le masquage mature ; la page peut être masquée dans les options.</li>
    </ul>
    <?php doc_figure('historique', 'La page Historique'); ?>
</section>

<section class="doc-section" id="recapitulatif">
    <h2>Récapitulatif annuel</h2>
    <p>Bilan public d'une année de lectures et de visionnages : chiffres clés, temps passé, mois par mois, rythme, séries et genres de l'année, pile à lire, trophées, et la liste filtrable de toutes les séries.</p>
    <ul>
        <li>Chaque année révolue ayant une activité reste consultable ; l'année en cours s'y ajoute en décembre. L'adresse contient l'année, chaque bilan se partage donc séparément.</li>
        <li>Tout est calculé à partir des dates de lecture et de visionnage : corriger une date met le bilan à jour. Un tome ou épisode terminé sans date n'est compté dans aucune année.</li>
        <li><strong>Débutée</strong> : premier tome ou épisode dans l'année. <strong>Poursuivie</strong> : commencée avant. <strong>Finie</strong> : terminée, dernière lecture dans l'année. <strong>Arrêtée</strong> : abandonnée, rattachée à l'année de la dernière lecture (l'abandon n'est pas daté). <strong>Relue / revue</strong> : dernière relecture ou dernier revisionnage dans l'année.</li>
        <li>Les ajouts en masse (import, rattrapage de saisie) sont écartés : toute journée dépassant 16 heures de lecture et de visionnage, et les ajouts de plus de 60 tomes le même jour. Une phrase signale les lectures mises de côté.</li>
        <li>Les commentaires varient selon l'activité, évitent de se répéter d'une année à l'autre et font écho aux habitudes de toutes les années.</li>
        <li>Les critiques apparaissent dans l'année de la dernière lecture de la série : leur date de rédaction n'est pas enregistrée. Celles masquées dans les options n'y figurent pas.</li>
        <li>Respecte le mode privé et le masquage mature ; la page peut être renommée ou masquée dans les options.</li>
    </ul>
</section>

<section class="doc-section" id="profil">
    <h2>Profil</h2>
    <p>La page « Profil » vous présente à vos visiteurs.</p>
    <ul>
        <li>Photo, pseudo (qui signe les critiques), biographie en Markdown, liens sociaux illimités avec icône et couleur.</li>
        <li><strong>Mise en lumière</strong> : jusqu'à 5 mangas et 5 animés, dans l'ordre voulu (↑/↓), enregistrés immédiatement.</li>
        <li>Le bouton « Qui suis-je ? » (Accueil, Statistiques, Historique, Récapitulatif annuel) n'apparaît que si le profil est renseigné. Les séries d'une collection privée ou masquée n'y figurent pas.</li>
    </ul>
    <?php doc_figure('qui-suis-je', 'La modale « Qui suis-je ? »'); ?>
</section>

<section class="doc-section" id="apercu-liens">
    <h2>Aperçu de lien</h2>
    <p>Un lien partagé (Discord, réseaux sociaux…) affiche un titre, une description et une vignette.</p>
    <ul>
        <li>Pages publiques : nom, description et vignette du site, avec le nombre de séries et de tomes ou épisodes. Une collection privée n'expose jamais sa taille.</li>
        <li>Lien d'une critique : son titre, un extrait et la vignette de la série (le logo pour une série mature).</li>
        <li>Pages d'administration : toujours l'aperçu de l'accueil.</li>
    </ul>
</section>

<!-- ═══════════════════════════ Réglages ═══════════════════════════ -->

<section class="doc-section" id="options">
    <h2>Options</h2>
    <p>Page « Options » (icône engrenage). Le sommaire à droite mène à chaque section et permet d'enregistrer.</p>
    <ul>
        <li>Nom, description et titres des pages.</li>
        <li>Liens personnalisés illimités dans le menu public, avec icône et couleur au choix.</li>
        <li>Vignette par défaut.</li>
        <li>Thème.</li>
        <li><strong>Visibilité</strong>, par collection : mode privé, masquage des séries matures, masquage des critiques. En mode privé, le bouton reste au menu mais la page n'affiche qu'un message, sans décompte. Les pages « Historique » et « Récapitulatif annuel » se masquent séparément.</li>
        <li>Statistiques : temps de lecture et valeur d'un tome par catégorie, durée d'un épisode par format.</li>
        <li>Synchronisation Anilist : fréquences de vérification et de nouvel essai.</li>
        <li>Babengas (facultatif).</li>
        <li>Mot de passe administrateur.</li>
    </ul>
    <?php doc_figure('options', 'La page des options'); ?>
</section>

<section class="doc-section" id="themes">
    <h2>Thèmes</h2>
    <p>Deux thèmes fournis : « Sombre » (par défaut) et « Clair ». Pour ajouter le vôtre, déposez <code>assets/css/_variables-&lt;nom&gt;.css</code> en suivant le schéma des thèmes d'origine : il apparaît automatiquement dans la liste.</p>
</section>

<section class="doc-section" id="securite">
    <h2>Sécurité</h2>
    <ul>
        <li>Nouvel identifiant de session à chaque connexion, identifiants inconnus refusés, autres sessions fermées au changement de mot de passe.</li>
        <li>8 échecs de connexion en 15 minutes depuis une même IP bloquent temporairement la connexion par mot de passe.</li>
        <li>Protection CSRF sur l'administration : les écritures venues d'un autre site sont refusées, un lien externe avec paramètres est ramené à la page nue.</li>
        <li>Pages d'administration non affichables dans un cadre d'un autre site.</li>
        <li><code>generate_password.php</code> ne fonctionne que sans mot de passe défini (ou sur réinitialisation explicite).</li>
        <li>Connexion SSO <a href="#vestikan">Vestikan</a> facultative.</li>
    </ul>
</section>

<!-- ═══════════════════════════ Outils ═══════════════════════════ -->

<section class="doc-section" id="outils-mangatheque">
    <h2>Outils de la Mangathèque</h2>
    <p>Les outils sont réunis sur la page « Outils » (icône clé à molette), teintés par domaine : rose pour les mangas, bleu pour les animés, brun pour le mutualisé, violet pour le site.</p>
    <?php doc_figure('outils', 'La page des outils'); ?>
    <dl>
        <dt>Vérification via MangaUpdates</dt>
        <dd>Détecte les tomes manquants (décompte VF privilégié), avec progression en direct, filtres et ajout des tomes.</dd>
        <dt>Vérification via Babengas</dt>
        <dd>Visible si <a href="#babengas">Babengas</a> est activé. Chaque série porte un lien vers sa fiche Manga News.</dd>
        <dt>Vérification des mangas</dt>
        <dd>Repère les anomalies : doublons, numéros manquants, mauvais tag « dernier », statut différent de MangaUpdates, plus de tomes que la référence (Manga News ou MangaUpdates), prêts orphelins, contributeur sans rôle… Propose une édition rapide. L'analyse se lance au clic ; une série modifiée est marquée « ✓ Modifiée » sans relancer l'analyse.</dd>
        <dt>Association MangaUpdates</dt>
        <dd>Cherche la fiche de chaque série sans URL (titre + auteur), avec validation avant enregistrement et exclusion possible de catégories (les light-novels, par exemple). Récupère aussi les genres manquants.</dd>
    </dl>
    <?php doc_figure('verification-mangas', 'La vérification des mangas'); ?>
</section>

<section class="doc-section" id="outils-animetheque">
    <h2>Outils de l'Animethèque</h2>
    <dl>
        <dt>Synchronisation via Anilist</dt>
        <dd>Lance la synchronisation des animés en cours ; le forçage ignore le délai habituel.</dd>
        <dt>Import Anilist</dt>
        <dd>Importe la liste animée d'un compte public, avec aperçu avant écriture (voir <a href="#anilist">Anilist</a>).</dd>
        <dt>Vérification des animés</dt>
        <dd>Compare chaque fiche à Anilist sur ce que la synchronisation ne couvre pas, avec validation avant correction.</dd>
    </dl>
    <?php doc_figure('import-anilist', 'L\'aperçu d\'un import Anilist'); ?>
</section>

<section class="doc-section" id="outils-mutualises">
    <h2>Outils mutualisés</h2>
    <dl>
        <dt>Export vers Anilist</dt>
        <dd>Crée les fichiers à importer sur Anilist (voir <a href="#export-anilist">Export</a>).</dd>
        <dt>Groupage de licences</dt>
        <dd>Repère les séries sans licence qui semblent liées (nom, titres alternatifs, auteur ou studio commun). Chaque suggestion se valide une à une : nouvelle licence, rattachement à une existante (détectée ou choisie), ou ignorée. Seuil de similarité réglable, avec un repère tiré de vos licences. Analyse locale.</dd>
    </dl>
</section>

<section class="doc-section" id="outils-site">
    <h2>Outils du site</h2>
    <dl>
        <dt>Sauvegardes</dt>
        <dd>Archives ZIP (base, images, configuration Vestikan) à créer, télécharger ou supprimer, et export JSON des données.</dd>
        <dt>Vérification d'intégrité du site</dt>
        <dd>Compare l'instance au dépôt, au tag de votre version (sinon à la plus récente, en le signalant) : fichiers « OK », « Modifié » ou « Manquant », et fichiers étrangers au dépôt. Contrôle aussi Vestikan, Babengas, l'API Anilist, les permissions, les fichiers interdits, les doublons, les images orphelines, l'accès aux dossiers sensibles, la base et les thèmes. Le bilan se télécharge ou se copie, sans adresses, noms de sauvegardes ni titres.</dd>
        <dt>Vider le cache</dt>
        <dd>Force les navigateurs à recharger styles et scripts après une mise à jour, sans toucher aux sessions ni aux données. Fonctionne même sans droit d'écriture sur <code>assets/</code>.</dd>
        <dt>Documentation</dt>
        <dd>Cette page.</dd>
    </dl>
    <?php doc_figure('integrite', 'La vérification d\'intégrité'); ?>
</section>

<!-- ═══════════════════════════ Services ═══════════════════════════ -->

<section class="doc-section" id="anilist">
    <h2>Intégration Anilist</h2>
    <p><a href="https://anilist.co" target="_blank" rel="noopener">Anilist</a> <strong>fait autorité</strong> sur les données factuelles des animés : rien ne se saisit à la main, une erreur se corrige sur Anilist puis remonte par synchronisation ou vérification. Aucune clé d'API n'est nécessaire ; une liste privée reste inaccessible.</p>

    <h3>Données récupérées</h3>
    <p>Titres (romaji, anglais, natif, synonymes), studios, format, genres traduits, statut de diffusion, nombre et durée des épisodes, indicateur adulte, vignette, lien, prochaine diffusion. Lors d'un import de liste : statut, progression, note, revisionnages, dates, listes personnalisées et favoris.</p>

    <h3>Champs d'une fiche animé</h3>
    <table>
        <thead><tr><th>Champ</th><th>Modifiable dans Lengas</th></tr></thead>
        <tbody>
            <tr><td>Titre affiché</td><td>Par sélection parmi les titres alternatifs (les titres à virgule découpés par Anilist sont recollés)</td></tr>
            <tr><td>Studios, format, genres, diffusion, lien</td><td>Non</td></tr>
            <tr><td>Vignette</td><td>Image personnelle possible ; la retirer réaffiche celle d'Anilist</td></tr>
            <tr><td>Contenu mature</td><td>Précoché d'après Anilist, jamais recoché ensuite</td></tr>
            <tr><td>Favorite, visionnage abandonné, note</td><td>Oui</td></tr>
            <tr><td>Éditions physiques</td><td>Oui</td></tr>
            <tr><td>Épisodes</td><td>Statut et date uniquement</td></tr>
        </tbody>
    </table>

    <h3>Synchronisation automatique</h3>
    <ul>
        <li>Concerne les séries en cours de diffusion dont le visionnage n'est pas abandonné, même pas encore commencées.</li>
        <li>Lancée une fois à l'ouverture de l'Animethèque, en arrière-plan, série par série, avec un bandeau d'avancement.</li>
        <li>Met à jour les nouveaux épisodes (« à voir ») et le statut de diffusion, rien d'autre.</li>
        <li>Délai de 12 h par série (réglable de 1 h à 72 h) ; 4 h après un échec (30 min à 24 h, jamais plus que le délai principal).</li>
    </ul>

    <h3>Import de masse</h3>
    <p>Par pseudo public, saisi à chaque fois. Un aperçu (destinations, filtres, liste décochable) précède toute écriture.</p>
    <table>
        <thead><tr><th>Statut Anilist</th><th>Destination</th><th>Traitement</th></tr></thead>
        <tbody>
            <tr><td>Terminé</td><td>Animethèque</td><td>Tous les épisodes terminés</td></tr>
            <tr><td>En cours</td><td>Animethèque</td><td>Terminés jusqu'à la progression</td></tr>
            <tr><td>Revisionnage</td><td>Animethèque</td><td>Tous terminés + compteur</td></tr>
            <tr><td>Abandonné, en pause</td><td>Animethèque</td><td>Progression + « visionnage abandonné »</td></tr>
            <tr><td>À voir</td><td>Liste d'envies</td><td>Aucun épisode créé</td></tr>
            <tr><td>Pas encore diffusée</td><td>Liste d'envies</td><td>Prioritaire sur le statut</td></tr>
        </tbody>
    </table>
    <p>Relancer l'import met à jour sans écraser vos personnalisations.</p>

    <h3>Vérification</h3>
    <p>La « Vérification des animés » compare titres alternatifs, studios, format, genres, nombre d'épisodes et vignette. Rien n'est corrigé sans validation, et vos personnalisations ne sont jamais écrasées.</p>

    <h3>Quota</h3>
    <p>Anilist autorise 90 requêtes par minute : le connecteur temporise pour rester en dessous et respecte <code>Retry-After</code>. Une indisponibilité donne un message clair.</p>
</section>

<section class="doc-section" id="export-anilist">
    <h2>Export vers Anilist</h2>
    <p>Anilist n'importe que le format <strong>MyAnimeList</strong> (XML), depuis <a href="https://anilist.co/settings/import" target="_blank" rel="noopener">Paramètres → Import</a>. L'outil produit un fichier pour les animés et un pour les mangas, en deux temps.</p>

    <h3>1. Préparation</h3>
    <ul>
        <li>Progression en direct, reprise possible.</li>
        <li>Animés : association exacte.</li>
        <li>Mangas : recherche par titre avec score de confiance. Sous 70 %, « À vérifier » et décoché ; chaque association se corrige à la main (autre résultat, URL, identifiant ou « Aucune correspondance »).</li>
        <li>Les associations sont mémorisées. « Relancer les recherches » retente les douteuses, « Oublier toutes les associations » repart de zéro.</li>
    </ul>

    <h3>2. Téléchargement</h3>
    <p>Aperçu par type (cases, filtres, recherche), puis un fichier XML par type.</p>
    <table>
        <thead><tr><th>Lengas</th><th>Fichier exporté</th></tr></thead>
        <tbody>
            <tr><td>Statut</td><td>Plan to Watch/Read, Watching/Reading, Completed, Dropped</td></tr>
            <tr><td>Tomes lus, épisodes vus</td><td>Progression</td></tr>
            <tr><td>Première et dernière date de lecture</td><td>Date de début et de fin (si terminée)</td></tr>
            <tr><td>Relectures, revisionnages</td><td>Nombre de relectures</td></tr>
            <tr><td>Notation (facultatif)</td><td>☺️ 8/10, 😑 5/10, 😠 3/10</td></tr>
            <tr><td>Liste d'envies (facultatif)</td><td>Plan to Watch / Read</td></tr>
        </tbody>
    </table>
    <p>Une fiche sans équivalent MyAnimeList est signalée « non exportable ». La collection n'est jamais modifiée.</p>
</section>

<section class="doc-section" id="babengas">
    <h2>Vérifier les sorties françaises avec Babengas</h2>
    <p><a href="https://git.crystalyx.net/Esenjin_Asakha/Babengas" target="_blank" rel="noopener">Babengas</a> est un microservice Docker qui interroge Manga News pour connaître les tomes <strong>parus en France</strong> et le statut de la VF, là où MangaUpdates suit surtout l'édition d'origine. Mangathèque uniquement, et <strong>facultatif</strong> : sans configuration, la fonctionnalité reste invisible.</p>

    <h3>Mise en place</h3>
    <ol>
        <li>Installer Babengas (2.0.0 minimum) sur une machine à IP résidentielle, exposée en HTTPS par un reverse proxy : voir son <a href="https://git.crystalyx.net/Esenjin_Asakha/Babengas/src/branch/main/README.md" target="_blank" rel="noopener">README</a>.</li>
        <li>Renseigner son URL et sa clé dans « Options » → « Babengas ».</li>
        <li>L'outil « Vérification via Babengas » apparaît.</li>
    </ol>

    <h3>URL Manga News</h3>
    <p>Chaque série à vérifier a besoin de l'URL de sa fiche série, one-shots compris :</p>
    <pre><code>https://www.manga-news.com/index.php/serie/March-comes-in-like-a-lion</code></pre>
    <p>Les fiches VO (<code>/serie-vo/…</code>) et les fiches de tome sont refusées ; les sous-pages d'une série sont ramenées à la fiche principale.</p>

    <h3>Fonctionnement</h3>
    <ul>
        <li>Environ 120 séries par heure, par courtoisie envers Manga News.</li>
        <li>La campagne continue en arrière-plan : vous pouvez fermer la page.</li>
        <li>Décompte et statut VF sont mis en cache ; une série terminée en VF et possédée en entier n'est plus interrogée.</li>
        <li>L'outil d'intégrité signale les fichiers absents, l'activation réelle et la réponse du service.</li>
    </ul>
</section>

<section class="doc-section" id="vestikan">
    <h2>Se connecter avec Vestikan</h2>
    <p>Connexion SSO <strong>facultative</strong>, en complément du mot de passe. Sans <code>vestikan/vestikan-config.php</code>, le site fonctionne normalement.</p>
    <ul>
        <li>Configuré, il ajoute le bouton « Se connecter avec Vestikan » à la page de connexion.</li>
        <li>Son état est visible dans les options, sous le mot de passe, et dans l'outil d'intégrité (configuration et réponse du serveur).</li>
        <li><a href="https://git.crystalyx.net/Esenjin_Asakha/Vestikan/src/branch/main/INTEGRATION.md" target="_blank" rel="noopener">Guide d'intégration</a> et <a href="https://git.crystalyx.net/Esenjin_Asakha/Vestikan/src/branch/main/README.md" target="_blank" rel="noopener">installation de Vestikan</a>.</li>
        <li><code>vestikan-config.php</code> contient un secret : ne le versionnez jamais.</li>
    </ul>
</section>

<!-- ═══════════════════════════ Référence ═══════════════════════════ -->

<section class="doc-section" id="structure">
    <h2>Structure des fichiers</h2>
<pre><code>lengas/
├── index.php, stats.php, historique.php, recapitulatif.php, personnalites.php   # Pages publiques
├── admin.php              # Administration des collections
├── login.php, logout.php  # Connexion
├── config.php             # Configuration, base de données, migrations
├── babengas-ping.php      # Test Babengas (facultatif)
├── pages/                 # Prêts, envies, critiques, licences, profil, options, outils
│   └── outils/            # Un fichier par outil, plus le socle commun (_*.php)
├── includes/              # Authentification, aides, API externes, menus, thèmes, aperçus de lien
├── fonctions/             # Logique métier (séries, tomes, animés, prêts, critiques…)
│   └── tools/             # Fonctions de chaque outil
├── assets/
│   ├── css/               # Styles et thèmes
│   ├── img/               # Logo, favicon, captures de cette documentation
│   └── js/                # Scripts publics ; admin/ et admin/tools/
├── vestikan/              # SSO (facultatif)
├── uploads/               # Images des séries et photo de profil (0774)
├── saves/                 # Sauvegardes (0774)
└── bdd/                   # lengas.db (dossier 0774, base 0660)</code></pre>
</section>

<section class="doc-section" id="credits">
    <h2>Crédits</h2>
    <ul>
        <li>Développé avec l'aide de <a href="https://claude.ai/" target="_blank" rel="noopener">Claude</a>.</li>
        <li>API <a href="https://api.mangaupdates.com/" target="_blank" rel="noopener">MangaUpdates</a> et <a href="https://anilist.co/" target="_blank" rel="noopener">Anilist</a>.</li>
        <li><a href="https://www.jsdelivr.com/" target="_blank" rel="noopener">JSDelivr</a> ; icônes <a href="https://pictogrammers.com/library/mdi/" target="_blank" rel="noopener">Material Design Icons</a> (via Iconify), hébergées localement.</li>
        <li><a href="https://git.crystalyx.net/Esenjin_Asakha/Vestikan" target="_blank" rel="noopener">Vestikan</a> et <a href="https://git.crystalyx.net/Esenjin_Asakha/Babengas" target="_blank" rel="noopener">Babengas</a> (facultatifs).</li>
    </ul>
</section>

</div>

<?php
render_page_toc([
    'Prise en main' => [
        'presentation' => 'Présentation',
        'installation' => 'Installation',
        'mise-a-jour'  => 'Mise à jour',
        'importer'     => 'Importer une base',
    ],
    'Collection' => [
        'mangatheque' => 'Mangathèque',
        'animetheque' => 'Animethèque',
        'statuts'     => 'Statuts et notation',
        'recherche'   => 'Recherche et filtres',
        'envies'      => 'Liste d\'envies',
        'prets'       => 'Prêts',
        'critiques'   => 'Critiques',
        'licences'    => 'Licences',
    ],
    'Côté public' => [
        'public'        => 'Accueil',
        'personnalites' => 'Personnalités',
        'statistiques'  => 'Statistiques',
        'historique'    => 'Historique',
        'recapitulatif' => 'Récapitulatif annuel',
        'profil'        => 'Profil',
        'apercu-liens'  => 'Aperçu de lien',
    ],
    'Réglages' => [
        'options'  => 'Options',
        'themes'   => 'Thèmes',
        'securite' => 'Sécurité',
    ],
    'Outils' => [
        'outils-mangatheque' => 'Mangathèque',
        'outils-animetheque' => 'Animethèque',
        'outils-mutualises'  => 'Mutualisés',
        'outils-site'        => 'Site',
    ],
    'Services' => [
        'anilist'        => 'Anilist',
        'export-anilist' => 'Export vers Anilist',
        'babengas'       => 'Babengas',
        'vestikan'       => 'Vestikan',
    ],
    'Référence' => [
        'structure' => 'Structure des fichiers',
        'credits'   => 'Crédits',
    ],
]);
?>
</div>

<?= asset_js_tag('assets/js/admin/page-toc.js') ?>

<?php
require __DIR__ . '/_layout_foot.php';
