// Toute modale s'ouvre en haut : le navigateur conserve sinon la position de
// défilement de la précédente ouverture.
// On s'appuie sur l'animation d'ouverture de `.modal` (_modals.css) : elle
// redémarre à chaque passage de display:none à display:flex, quelle que soit
// la façon dont la modale a été ouverte (classe ou style).
document.addEventListener('animationstart', (e) => {
    const modal = e.target;
    if (!modal.classList || !modal.classList.contains('modal')) return;

    // La modale elle-même et toutes ses zones internes défilantes.
    [modal, ...modal.querySelectorAll('*')].forEach((el) => {
        if (el.scrollTop > 0) el.scrollTop = 0;
    });
});
