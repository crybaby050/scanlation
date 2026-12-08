// Demande une confirmation avant d'envoyer un formulaire marqué data-confirm.
function confirmerSuppression(event) {
    var message = event.target.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
}

function initialiserConfirmations() {
    var formulaires = document.querySelectorAll('form[data-confirm]');
    formulaires.forEach(function (formulaire) {
        formulaire.addEventListener('submit', confirmerSuppression);
    });
}

document.addEventListener('DOMContentLoaded', initialiserConfirmations);