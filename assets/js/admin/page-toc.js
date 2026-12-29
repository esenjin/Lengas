// ──────────────────────────────────────────────────────────────────────────
// assets/js/admin/page-toc.js — Sommaire latéral (Options, Profil)
//
// Surligne le lien de la section affichée et adoucit le défilement. Les liens
// sont de vraies ancres, générées par includes/page_toc.php.
// ──────────────────────────────────────────────────────────────────────────
(function () {
    'use strict';

    const links = Array.from(document.querySelectorAll('.page-toc-link'));
    const sections = links.map(a => document.getElementById(a.hash.slice(1)));
    if (!links.length || sections.includes(null)) return;

    // Section choisie au clic : elle reste surlignée tant que l'utilisateur ne
    // défile pas lui-même, car les dernières sections, trop courtes, ne
    // peuvent pas remonter jusqu'en haut de l'écran.
    let picked = -1;

    function refresh() {
        let current = picked;
        if (current === -1) {
            const atBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4;
            current = atBottom && window.scrollY > 0
                ? sections.length - 1
                : Math.max(0, sections.findLastIndex(s => s.getBoundingClientRect().top <= 120));
        }
        links.forEach((a, i) => {
            a.classList.toggle('is-active', i === current);
            if (i === current) a.setAttribute('aria-current', 'true');
            else a.removeAttribute('aria-current');
        });

        // Sommaire plus haut que l'écran (Documentation) : il suit la section.
        const nav = links[current].parentElement;
        if (nav.scrollHeight > nav.clientHeight) {
            const link = links[current].getBoundingClientRect();
            const box = nav.getBoundingClientRect();
            if (link.top < box.top) nav.scrollTop -= box.top - link.top;
            else if (link.bottom > box.bottom) nav.scrollTop += link.bottom - box.bottom;
        }
    }

    links.forEach((a, i) => a.addEventListener('click', e => {
        e.preventDefault();
        picked = i;
        const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        sections[i].scrollIntoView({ behavior: calm ? 'auto' : 'smooth' });
        history.replaceState(null, '', a.hash);
        refresh();
    }));

    ['wheel', 'touchmove', 'keydown', 'mousedown'].forEach(type =>
        window.addEventListener(type, e => {
            if (!(e.target.closest && e.target.closest('.page-toc'))) picked = -1;
        }, { passive: true }));

    window.addEventListener('scroll', refresh, { passive: true });
    window.addEventListener('resize', refresh);
    refresh();
})();
