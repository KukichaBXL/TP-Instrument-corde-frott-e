import { Controller } from '@hotwired/stimulus';

/*
 * Message flash en toast : flotte en haut à droite, se ferme à la demande (bouton) et, pour les succès et
 * les informations, disparaît seul après quelques secondes (mis en pause au survol et au focus).
 * Les alertes et les erreurs restent jusqu'à fermeture. Sans JavaScript, le message reste affiché en flux normal.
 */
export default class extends Controller {
    static values = { autoClose: Boolean, delay: { type: Number, default: 7000 } };

    connect() {
        this.element.parentElement?.classList.add('flashes--floating');
        const bouton = this.element.querySelector('.flash__close');
        if (bouton) {
            bouton.hidden = false;
        }

        this.element.addEventListener('mouseenter', this.pause);
        this.element.addEventListener('focusin', this.pause);
        this.element.addEventListener('mouseleave', this.resume);
        this.element.addEventListener('focusout', this.resume);
        this.resume();
    }

    disconnect() {
        clearTimeout(this.timer);
        this.element.removeEventListener('mouseenter', this.pause);
        this.element.removeEventListener('focusin', this.pause);
        this.element.removeEventListener('mouseleave', this.resume);
        this.element.removeEventListener('focusout', this.resume);
    }

    pause = () => clearTimeout(this.timer);

    resume = () => {
        clearTimeout(this.timer);
        if (this.autoCloseValue) {
            this.timer = setTimeout(() => this.close(), this.delayValue);
        }
    };

    close() {
        clearTimeout(this.timer);
        const reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.element.classList.add('is-leaving');
        setTimeout(() => this.element.remove(), reduit ? 0 : 280);
    }
}
