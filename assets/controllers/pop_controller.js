import { Controller } from '@hotwired/stimulus';

/*
 * Petit « pop » quand l'attribut data-count change (compteur du panier, re-rendu par le composant Live).
 * Le morphing du DOM conserve l'élément : on observe donc l'attribut plutôt que de compter sur un nouveau nœud.
 */
export default class extends Controller {
    connect() {
        this.observer = new MutationObserver(() => {
            this.element.classList.remove('is-pop');
            // Relecture forcée de la mise en page pour relancer l'animation CSS
            void this.element.offsetWidth;
            this.element.classList.add('is-pop');
        });
        this.observer.observe(this.element, { attributes: true, attributeFilter: ['data-count'] });
    }

    disconnect() {
        this.observer?.disconnect();
    }
}
