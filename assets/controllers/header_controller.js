import { Controller } from '@hotwired/stimulus';

/*
 * En-tête collant : ajoute `is-scrolled` dès que la page défile (le CSS adoucit alors l'en-tête : fond plus
 * opaque, filet, ombre, logo réduit) et pilote le menu déplié sur mobile.
 * La hauteur de l'en-tête ne change jamais : aucun saut de mise en page.
 * Sans JavaScript : le bouton de menu reste caché (hidden) et la navigation est toujours visible.
 */
export default class extends Controller {
    static targets = ['menu', 'toggle'];

    connect() {
        this.ticking = false;
        this.onScroll = () => {
            if (this.ticking) {
                return;
            }
            this.ticking = true;
            requestAnimationFrame(() => {
                this.ticking = false;
                this.update();
            });
        };
        this.onKeydown = (event) => {
            if (event.key === 'Escape' && this.isOpen()) {
                this.closeMenu();
                this.toggleTarget.focus();
            }
        };

        window.addEventListener('scroll', this.onScroll, { passive: true });
        document.addEventListener('keydown', this.onKeydown);
        this.element.classList.add('is-enhanced');
        if (this.hasToggleTarget) {
            this.toggleTarget.hidden = false;
        }
        this.update();
    }

    disconnect() {
        window.removeEventListener('scroll', this.onScroll);
        document.removeEventListener('keydown', this.onKeydown);
    }

    update() {
        // Deux seuils (hystérésis) pour éviter le clignotement autour de la limite
        const scrolled = this.element.classList.contains('is-scrolled');
        if (!scrolled && window.scrollY > 24) {
            this.element.classList.add('is-scrolled');
        } else if (scrolled && window.scrollY < 8) {
            this.element.classList.remove('is-scrolled');
        }
    }

    toggleMenu() {
        this.isOpen() ? this.closeMenu() : this.openMenu();
    }

    openMenu() {
        this.element.classList.add('is-menu-open');
        this.toggleTarget.setAttribute('aria-expanded', 'true');
    }

    closeMenu() {
        this.element.classList.remove('is-menu-open');
        this.toggleTarget.setAttribute('aria-expanded', 'false');
    }

    isOpen() {
        return this.element.classList.contains('is-menu-open');
    }
}
