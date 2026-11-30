<?php

try {
    $pdo = require __DIR__ . '/../parking_bd.php';

    $requete = $pdo->query(
        'SELECT INITCAP(libelleFormule) AS libelle,
                dureeMois AS duree,
                prixFormule AS prix,
                nbVehiculesMax AS vehicules
         FROM Formule
         ORDER BY dureeMois'
    );

    $formules = $requete->fetchAll(PDO::FETCH_ASSOC);

    $requeteParking = $pdo->query(
        'SELECT p.nbPlacesTotal AS capacite,
                p.nbPlacesTotal - COUNT(s.idStationnement) AS libres
        FROM Parking p
        LEFT JOIN Stationnement s ON s.idParking = p.idParking
                                AND s.dateHeureSortie IS NULL
        WHERE p.idParking = 1
        GROUP BY p.nbPlacesTotal'
    );

    $parking = $requeteParking->fetch(PDO::FETCH_ASSOC);

    if ($parking === false) {
        http_response_code(500);
        exit('Les informations du parking sont indisponibles.');
    }

    $capacite = (int) $parking['capacite'];
    $placesLibres = (int) $parking['libres'];
} catch (PDOException $e) {
    error_log($e->getMessage() . PHP_EOL, 3, __DIR__ . '/../parking-erreur.log');
    http_response_code(500);
    exit('Impossible de charger les informations du parking.');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Parking privé Les Tilleuls</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header class="bandeau">
        <div class="conteneur">
            <span class="symbole" aria-hidden="true">P</span>
            <span>Les Tilleuls</span>
            <a href="connexion.php" style="color: white;">Se connecter</a>
            <a href="inscription.php" style="color: white;">Créer un compte</a>
        </div>
    </header>

    <main class="conteneur">
        <h1>Parking privé Les Tilleuls</h1>
        <p class="adresse">12 rue des Tilleuls, 95000 Cergy</p>
        <p>Le parking est réservé aux abonnés. À l'entrée, la borne reconnaît la plaque du véhicule associé à votre abonnement.</p>

        <dl class="disponibilite">
            <div>
                <dt>Capacité du parking</dt>
                <dd><?= $capacite ?> places</dd>
            </div>
            <div>
                <dt>Places libres</dt>
                <dd><?= $placesLibres === null ? 'Information indisponible' : (int) $placesLibres ?></dd>
            </div>
        </dl>

        <section aria-labelledby="titre-formules">
            <h2 id="titre-formules">Formules d'abonnement</h2>
            <table aria-labelledby="titre-formules">
                <thead>
                    <tr>
                        <th scope="col">Formule</th>
                        <th scope="col">Durée</th>
                        <th scope="col">Véhicules max.</th>
                        <th scope="col">Prix total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($formules as $formule) { ?>
                        <tr>
                            <th scope="row"><?= htmlspecialchars($formule['libelle'], ENT_QUOTES, 'UTF-8') ?></th>
                            <td><?= (int) $formule['duree'] ?> mois</td>
                            <td><?= (int) $formule['vehicules'] ?></td>
                            <td><?= number_format($formule['prix'], 2, ',', ' ') ?>&nbsp;€</td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
            <p>Pour souscrire, créez d'abord votre compte en ligne, puis présentez-vous au gérant du parking : il choisit avec vous la formule et rattache votre véhicule à votre abonnement.</p>
            <a href="inscription.php">Créer un compte</a>
        </section>
    </main>
</body>
</html>
