<?php
/**
 * Copie ce fichier en "config.php" et remplis les valeurs.
 * config.php ne doit jamais être partagé (il contient tes accès).
 */
return [
    // Base MySQL créée dans le cPanel o2switch (Bases de données MySQL).
    // Sur o2switch, le nom de la base et l'utilisateur sont préfixés par ton identifiant cPanel.
    'db_dsn'  => 'mysql:host=localhost;dbname=IDENTIFIANT_daybydesign;charset=utf8mb4',
    'db_user' => 'IDENTIFIANT_daybydesign',
    'db_pass' => 'MOT_DE_PASSE_DE_LA_BASE',

    // Hash de ton mot de passe de connexion au site.
    // Laisse vide au premier lancement : le site te proposera d'en générer un
    // et t'affichera la ligne à coller ici.
    'password_hash' => '',

    'timezone' => 'Europe/Paris',
];
