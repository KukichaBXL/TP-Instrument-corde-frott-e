<?php

declare(strict_types=1);

/**
 * Génère les images de démo (aucun téléchargement) dans fixtures/images/.
 * Usage : docker compose exec php php fixtures/generer-images.php
 */

$couleurs = [
    'violon' => [[120, 60, 30], 'Violon'],
    'alto' => [[100, 50, 35], 'Alto'],
    'violoncelle' => [[90, 40, 25], 'Violoncelle'],
    'contrebasse' => [[70, 35, 25], 'Contrebasse'],
    'archet' => [[150, 110, 60], 'Archet'],
    'accessoire' => [[60, 80, 100], 'Accessoire'],
];

foreach ($couleurs as $nom => [[$r, $g, $b], $libelle]) {
    $img = imagecreatetruecolor(800, 800);
    $fond = imagecolorallocate($img, 245, 238, 226);
    imagefill($img, 0, 0, $fond);
    $bois = imagecolorallocate($img, $r, $g, $b);
    $sombre = imagecolorallocate($img, (int) ($r / 2), (int) ($g / 2), (int) ($b / 2));
    $clair = imagecolorallocate($img, 230, 220, 200);

    if ('archet' === $nom) {
        imagesetthickness($img, 14);
        imageline($img, 100, 560, 700, 240, $bois);
        imagesetthickness($img, 4);
        imageline($img, 110, 580, 690, 270, $clair);
    } elseif ('accessoire' === $nom) {
        imagefilledrectangle($img, 220, 280, 580, 520, $bois);
        imagefilledellipse($img, 400, 400, 120, 120, $clair);
    } else {
        $echelle = ['violon' => 1.0, 'alto' => 1.1, 'violoncelle' => 1.25, 'contrebasse' => 1.4][$nom];
        $largeur = (int) (260 * $echelle);
        $hauteur = (int) (340 * $echelle);
        imagefilledrectangle($img, 385, 60, 415, 400, $sombre);
        imagefilledellipse($img, 400, 520, $largeur, $hauteur, $bois);
        imagefilledellipse($img, 400, 520, (int) ($largeur * 0.3), (int) ($hauteur * 0.15), $sombre);
        imagefilledellipse($img, 400, 60, 50, 50, $sombre);
    }

    // Libellé agrandi à partir de la police intégrée de GD.
    $texte = imagecreatetruecolor(strlen($libelle) * 9, 16);
    imagefill($texte, 0, 0, $fond);
    imagestring($texte, 5, 0, 0, $libelle, $sombre);
    imagecopyresampled($img, $texte, 40, 700, 0, 0, strlen($libelle) * 27, 48, strlen($libelle) * 9, 16);

    imagejpeg($img, __DIR__.'/images/'.$nom.'.jpg', 85);
}
