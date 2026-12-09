// Import des images : sélection, glisser-déposer et envoi par lots.
// Fonctions simples, sans classes.

var LOT_MAX_FICHIERS = 10;
var LOT_MAX_OCTETS = 40 * 1024 * 1024;
var CLE_RESUME = 'importSummary';

var fichiersChoisis = [];
var envoiEnCours = false;

function jetonCsrf() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

function formaterTaille(octets) {
    if (octets >= 1048576) {
        return (octets / 1048576).toFixed(1).replace('.', ',') + ' Mo';
    }
    return Math.max(1, Math.round(octets / 1024)) + ' Ko';
}

// Garde tout ce qui ressemble à une image. Le serveur reste l'autorité : il vérifie le contenu réel.
function estImage(fichier) {
    return fichier.type.indexOf('image/') === 0 || /\.(jpe?g|png|webp)$/i.test(fichier.name);
}

function cleFichier(fichier) {
    return fichier.name + '|' + fichier.size + '|' + fichier.lastModified;
}

function trierNaturellement(fichiers) {
    fichiers.sort(function (a, b) {
        return a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: 'base' });
    });
}

function afficherSelection(ignores) {
    var resume = document.getElementById('selection-summary');
    var vider = document.getElementById('clear-selection');
    var total = fichiersChoisis.reduce(function (somme, fichier) { return somme + fichier.size; }, 0);
    var texte = '';

    if (fichiersChoisis.length > 0) {
        texte = fichiersChoisis.length + ' image(s) sélectionnée(s) (' + formaterTaille(total) + ').';
    }
    if (ignores > 0) {
        texte += ' ' + ignores + ' fichier(s) qui ne sont pas des images ont été ignorés.';
    }

    resume.textContent = texte;
    vider.hidden = fichiersChoisis.length === 0;
}

function ajouterFichiers(liste) {
    var ignores = 0;
    var connus = {};

    fichiersChoisis.forEach(function (fichier) { connus[cleFichier(fichier)] = true; });

    Array.prototype.forEach.call(liste, function (fichier) {
        if (!estImage(fichier)) {
            ignores++;
            return;
        }
        if (connus[cleFichier(fichier)]) {
            return;
        }
        connus[cleFichier(fichier)] = true;
        fichiersChoisis.push(fichier);
    });

    trierNaturellement(fichiersChoisis);
    afficherSelection(ignores);
}

function decouperEnLots(fichiers) {
    var lots = [];
    var courant = [];
    var octets = 0;

    fichiers.forEach(function (fichier) {
        var plein = courant.length >= LOT_MAX_FICHIERS
            || (courant.length > 0 && octets + fichier.size > LOT_MAX_OCTETS);

        if (plein) {
            lots.push(courant);
            courant = [];
            octets = 0;
        }
        courant.push(fichier);
        octets += fichier.size;
    });

    if (courant.length > 0) {
        lots.push(courant);
    }
    return lots;
}

function envoyerLot(url, lot, autoriserDoublons) {
    var donnees = new FormData();

    lot.forEach(function (fichier) { donnees.append('images[]', fichier, fichier.name); });
    if (autoriserDoublons) {
        donnees.append('allow_duplicates', '1');
    }

    return fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': jetonCsrf(), 'Accept': 'application/json' },
        body: donnees,
        credentials: 'same-origin'
    }).then(function (reponse) {
        return reponse.json().catch(function () { return null; }).then(function (data) {
            return { ok: reponse.ok, status: reponse.status, data: data };
        });
    });
}

function messageErreur(resultat) {
    var data = resultat.data || {};

    if (resultat.status === 419) { return 'La session a expiré : recharge la page puis recommence.'; }
    if (resultat.status === 401) { return 'Tu n\'es plus connecté : recharge la page.'; }
    if (resultat.status === 413) { return 'Le lot dépasse la taille acceptée par le serveur (réglage PHP post_max_size).'; }
    if (data.errors && data.errors.images && data.errors.images.length > 0) { return data.errors.images[0]; }
    if (data.message) { return data.message; }
    return 'Erreur du serveur (code ' + resultat.status + ').';
}

function basculerFormulaire(occupe) {
    document.getElementById('import-submit').disabled = occupe;
    document.getElementById('import-files').disabled = occupe;
    document.getElementById('clear-selection').disabled = occupe;
}

function afficherProgression(faits, total, message) {
    var zone = document.getElementById('import-progress');
    var barre = document.getElementById('import-bar');
    var statut = document.getElementById('import-status');

    zone.hidden = false;
    barre.style.width = (total > 0 ? Math.round((faits / total) * 100) : 0) + '%';
    statut.textContent = (message ? message + ' ' : '') + faits + ' / ' + total + ' fichier(s) traité(s).';
}

function ajouterTexte(parent, balise, texte, classe) {
    var element = document.createElement(balise);
    element.textContent = texte;
    if (classe) {
        element.className = classe;
    }
    parent.appendChild(element);
    return element;
}

function afficherResume(resume) {
    var zone = document.getElementById('import-results');
    zone.textContent = '';

    ajouterTexte(zone, 'p', resume.importees + ' image(s) importée(s), ' + resume.ignorees.length + ' ignorée(s).');

    if (resume.erreur) {
        ajouterTexte(zone, 'p', resume.erreur, 'error');
    }

    if (resume.ignorees.length > 0) {
        var liste = document.createElement('ul');
        liste.className = 'report-list';
        resume.ignorees.forEach(function (element) {
            ajouterTexte(liste, 'li', element.name + ' : ' + element.reason);
        });
        zone.appendChild(liste);
    }
}

function lireResumePrecedent() {
    try {
        var brut = window.sessionStorage.getItem(CLE_RESUME);
        if (!brut) { return; }
        window.sessionStorage.removeItem(CLE_RESUME);
        afficherResume(JSON.parse(brut));
    } catch (erreur) {
        // Stockage indisponible ou contenu invalide : on ignore.
    }
}

function terminerEnvoi(resume) {
    // Au moins un lot est passé : on recharge pour afficher les pages, le résumé suit via sessionStorage.
    if (resume.lotsReussis > 0) {
        try {
            window.sessionStorage.setItem(CLE_RESUME, JSON.stringify(resume));
        } catch (erreur) {
            // Sans stockage, le résumé ne sera pas affiché après le rechargement.
        }
        window.location.reload();
        return;
    }

    // Aucun lot n'est passé : on garde la sélection pour permettre de réessayer.
    afficherResume(resume);
    envoiEnCours = false;
    basculerFormulaire(false);
}

async function lancerEnvoi(formulaire) {
    if (envoiEnCours || fichiersChoisis.length === 0) {
        return;
    }

    envoiEnCours = true;
    basculerFormulaire(true);
    document.getElementById('import-results').textContent = '';

    var url = formulaire.getAttribute('data-url');
    var doublons = formulaire.querySelector('[name="allow_duplicates"]').checked;
    var lots = decouperEnLots(fichiersChoisis);
    var total = fichiersChoisis.length;
    var traites = 0;
    var resume = { importees: 0, ignorees: [], erreur: null, lotsReussis: 0 };

    for (var i = 0; i < lots.length; i++) {
        afficherProgression(traites, total, 'Lot ' + (i + 1) + ' sur ' + lots.length + '.');

        var resultat;
        try {
            resultat = await envoyerLot(url, lots[i], doublons);
        } catch (erreur) {
            resume.erreur = 'Connexion interrompue pendant l\'envoi.';
            break;
        }

        if (!resultat.ok) {
            resume.erreur = messageErreur(resultat);
            break;
        }

        resume.lotsReussis++;
        resume.importees += resultat.data.imported_count;
        resume.ignorees = resume.ignorees.concat(resultat.data.skipped);
        traites += lots[i].length;
    }

    afficherProgression(traites, total, '');
    terminerEnvoi(resume);
}

function estGlisserFichiers(evenement) {
    return !!evenement.dataTransfer
        && Array.prototype.indexOf.call(evenement.dataTransfer.types, 'Files') !== -1;
}

function initialiserImport() {
    var formulaire = document.getElementById('import-form');
    if (!formulaire) { return; }

    var champ = document.getElementById('import-files');
    var zone = document.getElementById('drop-zone');
    var vider = document.getElementById('clear-selection');

    champ.addEventListener('change', function () {
        ajouterFichiers(champ.files);
        champ.value = '';
    });

    vider.addEventListener('click', function () {
        fichiersChoisis = [];
        afficherSelection(0);
    });

    ['dragenter', 'dragover'].forEach(function (nom) {
        zone.addEventListener(nom, function (evenement) {
            if (!estGlisserFichiers(evenement)) { return; }
            evenement.preventDefault();
            zone.classList.add('dragging');
        });
    });

    zone.addEventListener('dragleave', function (evenement) {
        if (zone.contains(evenement.relatedTarget)) { return; }
        zone.classList.remove('dragging');
    });

    zone.addEventListener('drop', function (evenement) {
        if (!estGlisserFichiers(evenement)) { return; }
        evenement.preventDefault();
        zone.classList.remove('dragging');
        ajouterFichiers(evenement.dataTransfer.files);
    });

    // Un fichier lâché en dehors de la zone ne doit pas faire quitter la page.
    window.addEventListener('dragover', function (evenement) {
        if (estGlisserFichiers(evenement)) { evenement.preventDefault(); }
    });
    window.addEventListener('drop', function (evenement) {
        if (estGlisserFichiers(evenement)) { evenement.preventDefault(); }
    });

    formulaire.addEventListener('submit', function (evenement) {
        evenement.preventDefault();

        if (fichiersChoisis.length === 0) {
            document.getElementById('import-status').textContent = 'Choisis ou glisse d\'abord des images.';
            return;
        }
        lancerEnvoi(formulaire);
    });

    lireResumePrecedent();
}

document.addEventListener('DOMContentLoaded', initialiserImport);