import { Controller } from '@hotwired/stimulus';

/*
 * Bascule clair / sombre.
 * Sans JavaScript, le bouton reste caché (attribut hidden) et le site suit la préférence système.
 * Le choix est conservé dans le cookie `theme` (light | dark), relu côté serveur par base.html.twig.
 */
export default class extends Controller {
    connect() {
        this.element.hidden = false;
        this.refresh();
    }

    toggle() {
        const next = this.effectiveTheme() === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = next;

        const secure = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `theme=${next}; path=/; max-age=31536000; SameSite=Lax${secure}`;

        this.refresh();
    }

    effectiveTheme() {
        const forced = document.documentElement.dataset.theme;
        if (forced === 'light' || forced === 'dark') {
            return forced;
        }

        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    refresh() {
        const dark = this.effectiveTheme() === 'dark';
        // Le libellé annonce l'action (pas d'aria-pressed : un libellé qui change
        // en plus d'un état « enfoncé » serait ambigu pour les lecteurs d'écran).
        this.element.textContent = dark ? 'Mode clair' : 'Mode sombre';
    }
}
