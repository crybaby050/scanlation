// Réorganisation des pages : glisser-déposer, boutons Monter/Descendre, enregistrement.
// Fonctions simples, sans classes.

var grillePages = null;
var carteGlissee = null;
var ordreInitial = [];
var ordreModifie = false;

function lireJeton() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

function idsActuels() {
    return Array.prototype.map.call(grillePages.querySelectorAll('.page-card'), function (carte) {
        return parseInt(carte.getAttribute('data-id'), 10);
    });
}

function afficherEtatOrdre(message) {
    var zone = document.getElementById('order-status');
    if (zone) { zone.textContent = message; }
}

// Met à jour les numéros affichés et la barre d'enregistrement.
function mettreAJourAffichage() {
    var cartes = grillePages.querySelectorAll('.page-card');

    Array.prototype.forEach.call(cartes, function (carte, index) {
        carte.querySelector('.page-number').textContent = 'Page ' + (index + 1);
        carte.querySelector('img').setAttribute('alt', 'Page ' + (index + 1));
    });

    ordreModifie = idsActuels().join(',') !== ordreInitial.join(',');
    document.getElementById('reorder-bar').hidden = !ordreModifie;
}

function monter(carte) {
    var precedente = carte.previousElementSibling;
    if (precedente) { grillePages.insertBefore(carte, precedente); }
}

function descendre(carte) {
    var suivante = carte.nextElementSibling;
    if (suivante) { grillePages.insertBefore(suivante, carte); }
}

function enModeLecture() {
    return grillePages.classList.contains('reading');
}

function debutGlisser(evenement) {
    var carte = evenement.target.closest ? evenement.target.closest('.page-card') : null;

    if (!carte || carte.parentNode !== grillePages || enModeLecture()) {
        evenement.preventDefault();
        return;
    }

    carteGlissee = carte;
    carte.classList.add('dragging');
    evenement.dataTransfer.effectAllowed = 'move';
    evenement.dataTransfer.setData('text/plain', carte.getAttribute('data-id'));
}

function survolGlisser(evenement) {
    if (!carteGlissee) { return; }
    evenement.preventDefault();

    var cible = evenement.target.closest('.page-card');
    if (!cible || cible === carteGlissee || cible.parentNode !== grillePages) { return; }

    var zone = cible.getBoundingClientRect();
    var apres = evenement.clientX > zone.left + zone.width / 2;

    if (apres && cible.nextElementSibling !== carteGlissee) {
        grillePages.insertBefore(carteGlissee, cible.nextElementSibling);
    } else if (!apres && cible.previousElementSibling !== carteGlissee) {
        grillePages.insertBefore(carteGlissee, cible);
    }
}

function finGlisser() {
    if (!carteGlissee) { return; }
    carteGlissee.classList.remove('dragging');
    carteGlissee = null;
    mettreAJourAffichage();
}

function restaurerOrdre() {
    var parId = {};

    Array.prototype.forEach.call(grillePages.querySelectorAll('.page-card'), function (carte) {
        parId[carte.getAttribute('data-id')] = carte;
    });
    ordreInitial.forEach(function (id) {
        grillePages.appendChild(parId[String(id)]);
    });

    afficherEtatOrdre('');
    mettreAJourAffichage();
}

function bloquerBoutonsOrdre(occupe) {
    document.getElementById('save-order').disabled = occupe;
    document.getElementById('cancel-order').disabled = occupe;
}

async function enregistrerOrdre() {
    bloquerBoutonsOrdre(true);
    afficherEtatOrdre('Enregistrement en cours.');

    try {
        var reponse = await fetch(grillePages.getAttribute('data-reorder-url'), {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': lireJeton()
            },
            body: JSON.stringify({ order: idsActuels() }),
            credentials: 'same-origin'
        });
        var data = await reponse.json().catch(function () { return null; });

        if (reponse.ok) {
            ordreInitial = idsActuels();
            mettreAJourAffichage();
            afficherEtatOrdre('Ordre enregistré.');
        } else if (reponse.status === 409) {
            afficherEtatOrdre(((data && data.message) || 'Les pages ont changé.') + ' Recharge la page pour repartir de l\'état actuel.');
        } else {
            afficherEtatOrdre((data && data.message) || 'Échec de l\'enregistrement (code ' + reponse.status + ').');
        }
    } catch (erreur) {
        afficherEtatOrdre('Connexion interrompue : l\'ordre n\'a pas été enregistré.');
    } finally {
        bloquerBoutonsOrdre(false);
    }
}

function initialiserOrdre() {
    grillePages = document.getElementById('pages-grid');

    if (!grillePages || grillePages.getAttribute('data-editable') !== '1') { return; }

    ordreInitial = idsActuels();

    grillePages.addEventListener('click', function (evenement) {
        var bouton = evenement.target.closest('[data-move]');
        if (!bouton) { return; }

        var carte = bouton.closest('.page-card');
        if (bouton.getAttribute('data-move') === 'up') { monter(carte); } else { descendre(carte); }
        mettreAJourAffichage();
    });

    grillePages.addEventListener('dragstart', debutGlisser);
    grillePages.addEventListener('dragover', survolGlisser);
    grillePages.addEventListener('drop', function (evenement) {
        if (carteGlissee) { evenement.preventDefault(); }
    });
    grillePages.addEventListener('dragend', finGlisser);

    document.getElementById('save-order').addEventListener('click', enregistrerOrdre);
    document.getElementById('cancel-order').addEventListener('click', restaurerOrdre);

    window.addEventListener('beforeunload', function (evenement) {
        if (ordreModifie) {
            evenement.preventDefault();
            evenement.returnValue = '';
        }
    });
}

document.addEventListener('DOMContentLoaded', initialiserOrdre);