import * as bootstrap from 'bootstrap';
import './offers-search.js';

// Les notifications arrivent en toasts empilés, puis se ferment seules.
// Les erreurs de validation restent affichées jusqu'à fermeture manuelle.
document.querySelectorAll('.app-toast').forEach((toast) => {
    bootstrap.Toast.getOrCreateInstance(toast).show();
});

// Fermeture automatique des anciennes alertes encore présentes.
document.querySelectorAll('.alert[data-auto-dismiss]').forEach((alert) => {
    window.setTimeout(() => {
        bootstrap.Alert.getOrCreateInstance(alert)?.close();
    }, 6000);
});

// Validation progressive des formulaires : on garde la main sur le message
// affiché, on ajoute l'état visuel et on place le focus sur le premier champ
// invalide pour les utilisateurs au clavier.
document.querySelectorAll('form.needs-validation').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
            form.classList.add('was-validated');

            const firstInvalid = form.querySelector(':invalid');
            if (firstInvalid) {
                firstInvalid.focus();
            }
        } else {
            form.classList.add('was-validated');
        }
    });
});

// Retour visuel immédiat à l'envoi d'un formulaire valide.
// Le bouton est neutralisé pour éviter les doubles soumissions.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.classList.contains('needs-validation')) {
        return;
    }

    if (!form.checkValidity()) {
        return;
    }

    const submitter = event.submitter;
    if (!submitter || submitter.disabled) {
        return;
    }

    submitter.disabled = true;
    submitter.setAttribute('aria-busy', 'true');

    if (submitter.tagName === 'BUTTON' && !submitter.querySelector('.spinner-border')) {
        const spinner = document.createElement('span');
        spinner.className = 'spinner-border spinner-border-sm me-2';
        spinner.setAttribute('aria-hidden', 'true');
        submitter.prepend(spinner);
    }
});

