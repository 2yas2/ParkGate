<?php
session_start();

if (($_SESSION['role'] ?? '') !== 'abonne') {
    header('Location: connexion.php');
    exit;
}

try {
    $pdo = require __DIR__ . '/../parking_bd.php';

    $requete = $pdo->prepare(
        "SELECT a.idAbonnement AS numero,
                INITCAP(f.libelleFormule) AS formule,
                TO_CHAR(a.dateDebut, 'DD/MM/YYYY') AS debut,
                TO_CHAR(a.dateFin, 'DD/MM/YYYY') AS fin,
                a.statutAbonnement AS statut
         FROM Abonnement a
         JOIN Formule f ON f.idFormule = a.idFormule
         WHERE a.idUtilisateur = :id
         ORDER BY a.dateDebut DESC"
    );

    $requete->execute(['id' => $_SESSION['idUtilisateur']]);
    $abonnements = $requete->fetchAll(PDO::FETCH_ASSOC);

    $requeteVehicules = $pdo->prepare(
        "SELECT DISTINCT v.immatriculation AS plaque,
                CONCAT_WS(' ', v.marqueVehicule, v.modeleVehicule) AS modele
        FROM Vehicule v
        JOIN Couvrir c ON c.immatriculation = v.immatriculation
        JOIN Abonnement a ON a.idAbonnement = c.idAbonnement
        WHERE a.idUtilisateur = :id
        ORDER BY plaque"
    );

    $requeteVehicules->execute(['id' => $_SESSION['idUtilisateur']]);
    $vehicules = $requeteVehicules->fetchAll(PDO::FETCH_ASSOC);

    $requeteStationnements = $pdo->prepare(
        "SELECT s.immatriculation AS plaque,
                TO_CHAR(s.dateHeureEntree, 'DD/MM/YYYY HH24:MI') AS entree,
                TO_CHAR(s.dateHeureSortie, 'DD/MM/YYYY HH24:MI') AS sortie
        FROM Stationnement s
        WHERE EXISTS (
            SELECT 1
            FROM Couvrir c
            JOIN Abonnement a ON a.idAbonnement = c.idAbonnement
            WHERE c.immatriculation = s.immatriculation
            AND a.idUtilisateur = :id
            AND CAST(s.dateHeureEntree AS DATE) BETWEEN a.dateDebut AND a.dateFin
        )
        ORDER BY s.dateHeureEntree DESC
        LIMIT 20"
    );

    $requeteStationnements->execute(['id' => $_SESSION['idUtilisateur']]);
    $stationnements = $requeteStationnements->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Impossible de charger les abonnements.');
}

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Espace abonné | Parking Les Tilleuls</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="conteneur">
        <h1>Mon espace abonné</h1>

        <?php require __DIR__ . '/bouton_deconnexion.php'; ?>

        <section>
            <h2>Mes abonnements</h2>

            <?php if ($abonnements === []) { ?>
                <p>Vous n’avez aucun abonnement.</p>
            <?php } else { ?>
                <table>
                    <thead>
                        <tr>
                            <th scope="col">N°</th>
                            <th scope="col">Formule</th>
                            <th scope="col">Début</th>
                            <th scope="col">Fin</th>
                            <th scope="col">Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($abonnements as $abonnement) { ?>
                            <tr>
                                <th scope="row"><?= (int) $abonnement['numero'] ?></th>
                                <td><?= htmlspecialchars($abonnement['formule']) ?></td>
                                <td><?= htmlspecialchars($abonnement['debut']) ?></td>
                                <td><?= htmlspecialchars($abonnement['fin']) ?></td>
                                <td><?= htmlspecialchars($abonnement['statut']) ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
        </section>

        <section>
            <h2>Mes véhicules</h2>

            <?php if ($vehicules === []) { ?>
                <p>Aucun véhicule rattaché à votre abonnement.</p>
            <?php } else { ?>
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Immatriculation</th>
                            <th scope="col">Modèle</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vehicules as $vehicule) { ?>
                            <tr>
                                <td><?= htmlspecialchars($vehicule['plaque']) ?></td>
                                <td><?= htmlspecialchars($vehicule['modele']) ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
        </section>
        <section>
            <h2>Mes stationnements</h2>

            <?php if ($stationnements === []) { ?>
                <p>Aucun stationnement enregistré.</p>
            <?php } else { ?>
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Immatriculation</th>
                            <th scope="col">Entrée</th>
                            <th scope="col">Sortie</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stationnements as $stationnement) { ?>
                            <tr>
                                <td><?= htmlspecialchars($stationnement['plaque']) ?></td>
                                <td><?= htmlspecialchars($stationnement['entree']) ?></td>
                                <td><?= htmlspecialchars($stationnement['sortie'] ?? 'En cours') ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
        </section>
    </main>
</body>
</html>