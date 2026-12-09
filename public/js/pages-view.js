// Mode lecture : affiche les pages en colonne, à pleine largeur, dans l'ordre.

function basculerModeLecture() {
    var grille = document.getElementById('pages-grid');
    var bouton = document.getElementById('toggle-reading');
    var lecture = grille.classList.toggle('reading');

    Array.prototype.forEach.call(grille.querySelectorAll('img'), function (image) {
        image.setAttribute('src', image.getAttribute(lecture ? 'data-full' : 'data-thumb'));
    });

    bouton.textContent = lecture ? 'Mode grille' : 'Mode lecture';
    window.scrollTo(0, 0);
}

function initialiserModeLecture() {
    var bouton = document.getElementById('toggle-reading');

    if (bouton) {
        bouton.addEventListener('click', basculerModeLecture);
    }
}

document.addEventListener('DOMContentLoaded', initialiserModeLecture);