import { Controller } from '@hotwired/stimulus';

/*
 * Apparition au défilement. S'applique à un conteneur : ses enfants `[data-reveal-item]` (ou, à défaut, le
 * conteneur lui-même) apparaissent en fondu et glissé quand ils entrent dans la fenêtre, avec un léger
 * décalage en cascade entre éléments d'un même lot.
 *
 * Rien n'est masqué tant que le contrôleur n'est pas connecté : sans JavaScript, ou avec « réduire les
 * animations », tout reste visible. Les éléments déjà à l'écran au chargement ne sont jamais masqués.
 */
export default class extends Controller {
    static values = { stagger: { type: Number, default: 90 } };

    connect() {
        this.items = [...this.element.querySelectorAll('[data-reveal-item]')];
        if (this.items.length === 0) {
            this.items = [this.element];
        }

        this.reset();

        const reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduit || !('IntersectionObserver' in window)) {
            return;
        }

        // Turbo met la page en cache : on retire tout état avant, pour ne jamais restaurer des éléments masqués
        this.onBeforeCache = () => this.reset();
        document.addEventListener('turbo:before-cache', this.onBeforeCache);

        const aMasquer = this.items.filter((item) => item.getBoundingClientRect().top > window.innerHeight * 0.92);
        if (aMasquer.length === 0) {
            return;
        }

        this.observer = new IntersectionObserver((entries) => this.reveler(entries), { rootMargin: '0px 0px -8% 0px', threshold: 0.05 });
        aMasquer.forEach((item) => {
            item.classList.add('reveal-pending');
            this.observer.observe(item);
        });
    }

    disconnect() {
        this.observer?.disconnect();
        this.observer = null;
        if (this.onBeforeCache) {
            document.removeEventListener('turbo:before-cache', this.onBeforeCache);
        }
    }

    reveler(entries) {
        const visibles = entries.filter((entry) => entry.isIntersecting);
        visibles.forEach((entry, index) => {
            const item = entry.target;
            this.observer.unobserve(item);
            item.style.transitionDelay = `${Math.min(index, 6) * this.staggerValue}ms`;
            item.classList.remove('reveal-pending');
            item.classList.add('reveal-shown');
            // Une fois l'entrée jouée, on rend la main au CSS de l'élément (survols, transitions propres)
            const nettoyer = () => {
                item.classList.remove('reveal-shown');
                item.style.transitionDelay = '';
            };
            item.addEventListener('transitionend', nettoyer, { once: true });
            setTimeout(nettoyer, 1400);
        });
    }

    reset() {
        this.observer?.disconnect();
        this.observer = null;
        (this.items || []).forEach((item) => {
            item.classList.remove('reveal-pending', 'reveal-shown');
            item.style.transitionDelay = '';
        });
    }
}
