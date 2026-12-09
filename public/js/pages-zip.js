// Import d'une archive ZIP : envoi avec progression, puis affichage du résumé.
// Le résumé est passé à la page rechargée via sessionStorage, dans le même format que pages-upload.js.

var CLE_RESUME_ZIP = 'importSummary';

function jetonCsrfZip() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

function afficherStatutZip(message, erreur) {
    var zone = document.getElementById('zip-status');
    zone.textContent = message;
    zone.className = erreur ? 'error' : 'muted';
}

function basculerFormulaireZip(occupe) {
    document.getElementById('zip-submit').disabled = occupe;
    document.getElementById('zip-file').disabled = occupe;
}

function afficherProgressionZip(pourcentage) {
    document.getElementById('zip-progress').hidden = false;
    document.getElementById('zip-bar').style.width = pourcentage + '%';
}

function messageErreurZip(statut, data) {
    data = data || {};

    if (statut === 419) { return 'La session a expiré : recharge la page puis recommence.'; }
    if (statut === 401) { return 'Tu n\'es plus connecté : recharge la page.'; }
    if (statut === 413) { return 'L\'archive dépasse la taille acceptée par le serveur (réglages PHP upload_max_filesize et post_max_size).'; }
    if (data.errors && data.errors.archive && data.errors.archive.length > 0) { return data.errors.archive[0]; }
    if (data.message) { return data.message; }
    return 'Erreur du serveur (code ' + statut + ').';
}

function reponseZipRecue(requete) {
    var data = null;

    try {
        data = JSON.parse(requete.responseText);
    } catch (erreur) {
        data = null;
    }

    if (requete.status >= 200 && requete.status < 300 && data) {
        try {
            window.sessionStorage.setItem(CLE_RESUME_ZIP, JSON.stringify({
                importees: data.imported_count,
                ignorees: data.skipped,
                erreur: null,
                lotsReussis: 1
            }));
        } catch (erreur) {
            // Sans stockage, le résumé ne sera pas affiché après le rechargement.
        }
        window.location.reload();
        return;
    }

    document.getElementById('zip-progress').hidden = true;
    afficherStatutZip(messageErreurZip(requete.status, data), true);
    basculerFormulaireZip(false);
}

function envoyerArchive(formulaire, fichier) {
    var donnees = new FormData();
    donnees.append('archive', fichier, fichier.name);

    if (formulaire.querySelector('[name="allow_duplicates"]').checked) {
        donnees.append('allow_duplicates', '1');
    }

    var requete = new XMLHttpRequest();
    requete.open('POST', formulaire.getAttribute('data-url'));
    requete.setRequestHeader('X-CSRF-TOKEN', jetonCsrfZip());
    requete.setRequestHeader('Accept', 'application/json');

    requete.upload.addEventListener('progress', function (evenement) {
        if (evenement.lengthComputable) {
            var pourcentage = Math.round((evenement.loaded / evenement.total) * 100);
            afficherProgressionZip(pourcentage);
            afficherStatutZip('Envoi de l\'archive : ' + pourcentage + ' %', false);
        }
    });

    requete.upload.addEventListener('load', function () {
        afficherStatutZip('Archive envoyée, vérification et extraction en cours.', false);
    });

    requete.addEventListener('load', function () { reponseZipRecue(requete); });

    requete.addEventListener('error', function () {
        document.getElementById('zip-progress').hidden = true;
        afficherStatutZip('Connexion interrompue pendant l\'envoi.', true);
        basculerFormulaireZip(false);
    });

    basculerFormulaireZip(true);
    afficherProgressionZip(0);
    requete.send(donnees);
}

function initialiserZip() {
    var formulaire = document.getElementById('zip-form');

    if (!formulaire) { return; }

    formulaire.addEventListener('submit', function (evenement) {
        evenement.preventDefault();

        var champ = document.getElementById('zip-file');

        if (!champ.files || champ.files.length === 0) {
            afficherStatutZip('Choisis d\'abord une archive ZIP.', true);
            return;
        }

        envoyerArchive(formulaire, champ.files[0]);
    });
}

document.addEventListener('DOMContentLoaded', initialiserZip);