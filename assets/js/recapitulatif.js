// assets/js/recapitulatif.js
// Page publique « Mon récapitulatif annuel » : filtre de la liste des séries,
// ouverture de la fiche d'une série (fillSeriesDetailModal et openModal,
// fournies par public.js) et défilement des chiffres clés.

document.addEventListener('DOMContentLoaded', function () {
    // ── Fiche d'une série ──────────────────────────────────────────────────
    document.querySelectorAll('.recap-page button[data-series-id]').forEach(button => {
        button.addEventListener('click', function () {
            const series = (window.allSeriesData || []).find(s => s.id === this.dataset.seriesId);
            if (!series) return;
            window.fillSeriesDetailModal(series);
            window.openModal('series-detail-modal');
        });
    });

    // ── Critique d'une série ───────────────────────────────────────────────
    document.querySelectorAll('.recap-page button[data-review-id]').forEach(button => {
        button.addEventListener('click', function () {
            const series = (window.allSeriesData || []).find(s => s.id === this.dataset.reviewId);
            if (!series) return;
            // Prépare aussi la fiche, pour le bouton « Retour à la série ».
            window.fillSeriesDetailModal(series);
            window.openSeriesReview(series);
        });
    });

    // ── Filtre de la liste ─────────────────────────────────────────────────
    const filters = document.querySelectorAll('[data-recap-filter]');
    const cards   = document.querySelectorAll('#recap-series .recap-card');
    filters.forEach(filter => {
        filter.addEventListener('click', function () {
            const wanted = this.dataset.recapFilter;
            filters.forEach(f => {
                f.classList.toggle('is-active', f === this);
                f.setAttribute('aria-pressed', f === this ? 'true' : 'false');
            });
            cards.forEach(card => {
                card.hidden = wanted !== 'all' && !card.dataset.tags.split(' ').includes(wanted);
            });
        });
    });

    // ── Chiffres qui défilent à leur apparition ────────────────────────────
    if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const DURATION = 900;
    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (!entry.isIntersecting) return;
            observer.unobserve(entry.target);
            const el     = entry.target;
            const target = Number(el.dataset.count);
            const final  = el.textContent;
            let start    = null;
            function step(now) {
                if (start === null) start = now;
                const t = Math.min(1, (now - start) / DURATION);
                if (t >= 1) { el.textContent = final; return; }
                el.textContent = Math.round(target * (1 - Math.pow(1 - t, 3))).toLocaleString('fr-FR');
                requestAnimationFrame(step);
            }
            requestAnimationFrame(step);
        });
    });
    document.querySelectorAll('[data-count]').forEach(el => observer.observe(el));
});
