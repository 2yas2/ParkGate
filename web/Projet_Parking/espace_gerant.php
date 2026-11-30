<?php
session_start();

if (($_SESSION['role'] ?? '') !== 'gerant') {
    header('Location: connexion.php');
    exit;
}

try {
    $pdo = require __DIR__ . '/../parking_bd.php';

    $_SESSION['jetonIncidents'] ??= bin2hex(random_bytes(32));

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nouvelleBorne'])) {
        $idBorne = strtoupper(trim(filter_input(INPUT_POST, 'nouvelleBorne') ?? ''));
        $jeton = filter_input(INPUT_POST, 'jeton') ?? '';

        if (!hash_equals($_SESSION['jetonIncidents'], $jeton)) {
            http_response_code(403);
            exit('Formulaire invalide. Rechargez la page.');
        }

        if (strlen($idBorne) > 20
            || !preg_match('/^(ENTREE|SORTIE)(?:-[0-9]+)?$/D', $idBorne, $parties)) {
            $_SESSION['erreurBorne'] = 'Identifiant invalide. Utilise ENTREE ou SORTIE, par exemple ENTREE-3.';
            header('Location: espace_gerant.php#nouvelleBorne', true, 303);
            exit;
        }

        $sens = ($parties[1] === 'ENTREE') ? 'E' : 'S';

        $pdo->beginTransaction();

        $creation = $pdo->prepare(
            'INSERT INTO Borne (idBorne, sensBorne, idParking)
            VALUES (:id, :sens, 1)
            ON CONFLICT (idBorne) DO NOTHING'
        );
        $creation->execute(['id' => $idBorne, 'sens' => $sens]);

        if ($creation->rowCount() === 0) {
            $pdo->rollBack();
            $_SESSION['erreurBorne'] = 'Cet identifiant existe déjà. Choisis-en un autre.';
            header('Location: espace_gerant.php#nouvelleBorne', true, 303);
            exit;
        }

        if ($sens === 'E') {
            $detail = $pdo->prepare('INSERT INTO BorneEntree (idBorne) VALUES (:id)');
        } else {
            $detail = $pdo->prepare('INSERT INTO BorneSortie (idBorne) VALUES (:id)');
        }

        $detail->execute(['id' => $idBorne]);
        $pdo->commit();

        header('Location: espace_gerant.php', true, 303);
        exit;
    }

    $bornes = $pdo->query('SELECT idBorne FROM Borne ORDER BY idBorne')
                ->fetchAll(PDO::FETCH_COLUMN);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bornePanne'])) {
        $borne = $_POST['bornePanne'];
        $jeton = $_POST['jeton'] ?? '';

        if (!is_string($jeton) || !hash_equals($_SESSION['jetonIncidents'], $jeton)) {
            http_response_code(403);
            exit('Formulaire invalide. Rechargez la page.');
        }

        if (!in_array($borne, $bornes, true)) {
            http_response_code(400);
            exit('Borne inconnue.');
        }

        $declaration = $pdo->prepare(
            "INSERT INTO Incident (typeIncident, idBorne)
            VALUES ('panne', :borne)"
        );
        $declaration->execute(['borne' => $borne]);

        header('Location: espace_gerant.php', true, 303);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['idIncident'])) {
        $jeton = $_POST['jeton'] ?? '';
        $idIncident = filter_input(INPUT_POST, 'idIncident', FILTER_VALIDATE_INT);

        if (!is_string($jeton) || !hash_equals($_SESSION['jetonIncidents'], $jeton)) {
            http_response_code(403);
            exit('Formulaire invalide. Rechargez la page.');
        }

        if (!$idIncident || $idIncident < 1) {
            http_response_code(400);
            exit('Numéro d’incident invalide.');
        }

        $miseAJour = $pdo->prepare(
            'UPDATE Incident
            SET incidentResolu = TRUE
            WHERE idIncident = :id AND incidentResolu = FALSE'
        );
        $miseAJour->execute(['id' => $idIncident]);

        header('Location: espace_gerant.php', true, 303);
        exit;
    }

    $requeteIncidents = $pdo->query(
        "SELECT idIncident,
                TO_CHAR(dateHeureIncident, 'DD/MM/YYYY HH24:MI') AS date,
                typeIncident AS type,
                plaqueLue AS plaque,
                idBorne AS borne
        FROM Incident
        WHERE incidentResolu = FALSE
        ORDER BY dateHeureIncident, idIncident"
    );

    $incidents = $requeteIncidents->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

    $requeteEcheances = $pdo->query(
        "SELECT CONCAT_WS(' ', u.prenomAbonne, u.nomAbonne) AS nom,
                u.emailAbonne AS email,
                TO_CHAR(a.dateFin, 'DD/MM/YYYY') AS fin
        FROM Abonnement a
        JOIN Utilisateur u ON u.idUtilisateur = a.idUtilisateur
        WHERE a.statutAbonnement = 'actif'
        AND a.dateFin BETWEEN CURRENT_DATE AND CURRENT_DATE + 15
        ORDER BY a.dateFin, u.nomAbonne"
    );

    $abonnementsARelancer = $requeteEcheances->fetchAll(PDO::FETCH_ASSOC);

    $requeteEntrees = $pdo->query(
        "SELECT TO_CHAR(CAST(dateHeureEntree AS DATE), 'DD/MM/YYYY') AS jour,
                COUNT(*) AS entrees
        FROM Stationnement
        WHERE idParking = 1
        GROUP BY CAST(dateHeureEntree AS DATE)
        ORDER BY CAST(dateHeureEntree AS DATE)"
    );

    $entreesParJour = $requeteEntrees->fetchAll(PDO::FETCH_KEY_PAIR);

    $requeteRecettes = $pdo->query(
        'SELECT INITCAP(f.libelleFormule) AS formule,
                COUNT(*) AS "nbAbonnements",
                SUM(f.prixFormule) AS recettes
        FROM Abonnement a
        JOIN Formule f ON f.idFormule = a.idFormule
        WHERE EXTRACT(YEAR FROM a.dateDebut) = 2026
        GROUP BY f.libelleFormule
        ORDER BY recettes DESC'
    );

    $recettesParFormule = $requeteRecettes->fetchAll(PDO::FETCH_ASSOC);

    $requeteJamaisVenus = $pdo->query(
        "SELECT u.prenomAbonne AS prenom, u.nomAbonne AS nom
        FROM Utilisateur u
        WHERE u.roleUtilisateur = 'abonne'
        AND EXISTS (
            SELECT 1
            FROM Abonnement a
            WHERE a.idUtilisateur = u.idUtilisateur
                AND a.statutAbonnement = 'actif'
        )
        AND NOT EXISTS (
            SELECT 1
            FROM Abonnement a
            JOIN Couvrir c ON c.idAbonnement = a.idAbonnement
            JOIN Stationnement s ON s.immatriculation = c.immatriculation
            WHERE a.idUtilisateur = u.idUtilisateur
        )
        ORDER BY u.nomAbonne, u.prenomAbonne"
    );

    $abonnesJamaisVenus = $requeteJamaisVenus->fetchAll(PDO::FETCH_ASSOC);

    $requete = $pdo->query(
        "SELECT s.immatriculation AS plaque,
                TO_CHAR(s.dateHeureEntree, 'DD/MM/YYYY HH24:MI') AS entree,
                STRING_AGG(DISTINCT u.prenomAbonne || ' ' || u.nomAbonne, ', ') AS abonne
         FROM Stationnement s
         LEFT JOIN Couvrir c ON c.immatriculation = s.immatriculation
         LEFT JOIN Abonnement a ON a.idAbonnement = c.idAbonnement
              AND CAST(s.dateHeureEntree AS DATE) BETWEEN a.dateDebut AND a.dateFin
         LEFT JOIN Utilisateur u ON u.idUtilisateur = a.idUtilisateur
         WHERE s.idParking = 1 AND s.dateHeureSortie IS NULL
         GROUP BY s.idStationnement
         ORDER BY s.dateHeureEntree"
    );

    $vehiculesPresents = $requete->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Impossible de charger les véhicules présents.');
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Espace gérant | Parking Les Tilleuls</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="conteneur">
        <h1>Espace gérant</h1>

        <?php require __DIR__ . '/bouton_deconnexion.php'; ?>

        <a href="nouvel_abonnement.php">Créer un abonnement</a>
        <a href="ajouter_vehicule.php">Ajouter un véhicule à un abonnement</a>

        <section>
            <h2>Véhicules présents dans le parking</h2>

            <?php if ($vehiculesPresents === []) { ?>
                <p>Le parking est vide.</p>
            <?php } else { ?>
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Immatriculation</th>
                            <th scope="col">Abonné</th>
                            <th scope="col">Entrée</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vehiculesPresents as $vehicule) { ?>
                            <tr>
                                <th scope="row"><?= htmlspecialchars($vehicule['plaque']) ?></th>
                                <td><?= htmlspecialchars($vehicule['abonne'] ?? 'Abonné inconnu') ?></td>
                                <td><?= htmlspecialchars($vehicule['entree']) ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
        </section>
        <section>
            <h2>Incidents à traiter</h2>

            <form method="post" action="espace_gerant.php">
                <input type="hidden" name="jeton"
                    value="<?= htmlspecialchars($_SESSION['jetonIncidents']) ?>">

                <label for="bornePanne">Borne en panne</label>
                <select id="bornePanne" name="bornePanne" required>
                    <option value="">Choisir une borne</option>
                    <?php foreach ($bornes as $borne) { ?>
                        <option value="<?= htmlspecialchars($borne) ?>">
                            <?= htmlspecialchars($borne) ?>
                        </option>
                    <?php } ?>
                </select>

                <button type="submit">Signaler une panne</button>
            </form>

            <?php if ($incidents === []) { ?>
                <p>Tous les incidents ont été traités.</p>
            <?php } else { ?>
                <table>
                    <thead>
                        <tr>
                            <th scope="col">N°</th>
                            <th scope="col">Date</th>
                            <th scope="col">Incident</th>
                            <th scope="col">Plaque lue</th>
                            <th scope="col">Borne</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($incidents as $id => $incident) { ?>
                            <tr>
                                <th scope="row"><?= (int) $id ?></th>
                                <td><?= htmlspecialchars($incident['date']) ?></td>
                                <td><?= htmlspecialchars($incident['type']) ?></td>
                                <td><?= htmlspecialchars($incident['plaque'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($incident['borne']) ?></td>
                                <td>
                                    <form method="post" action="espace_gerant.php">
                                        <input type="hidden" name="jeton" value="<?= htmlspecialchars($_SESSION['jetonIncidents']) ?>">
                                        <button type="submit" name="idIncident" value="<?= (int) $id ?>">
                                            Marquer comme résolu
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
        </section>
        <section>
            <h2>Abonnements à échéance dans les 15 prochains jours</h2>

            <?php if ($abonnementsARelancer === []) { ?>
                <p>Aucun abonnement à relancer.</p>
            <?php } else { ?>
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Abonné</th>
                            <th scope="col">E-mail</th>
                            <th scope="col">Fin de l'abonnement</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($abonnementsARelancer as $abonnement) { ?>
                            <tr>
                                <th scope="row"><?= htmlspecialchars($abonnement['nom']) ?></th>
                                <td><?= htmlspecialchars($abonnement['email']) ?></td>
                                <td><?= htmlspecialchars($abonnement['fin']) ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
        </section>
        <section>
            <h2>Statistiques du parking</h2>

            <h3>Entrées par jour</h3>

            <?php if ($entreesParJour === []) { ?>
                <p>Aucune entrée enregistrée.</p>
            <?php } else { ?>
                <ul>
                    <?php foreach ($entreesParJour as $jour => $nombre) { ?>
                        <li><?= htmlspecialchars($jour) ?> — <?= (int) $nombre ?> entrée(s)</li>
                    <?php } ?>
                </ul>
            <?php } ?>

            <h3>Recettes des abonnements commencés en 2026</h3>

            <?php if ($recettesParFormule === []) { ?>
                <p>Aucun abonnement commencé en 2026.</p>
            <?php } else { ?>
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Formule</th>
                            <th scope="col">Nombre d'abonnements</th>
                            <th scope="col">Recettes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recettesParFormule as $ligne) { ?>
                            <tr>
                                <th scope="row"><?= htmlspecialchars($ligne['formule']) ?></th>
                                <td><?= (int) $ligne['nbAbonnements'] ?></td>
                                <td><?= number_format($ligne['recettes'], 2, ',', ' ') ?>&nbsp;€</td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
            
            <h3>Abonnés actifs jamais venus</h3>

            <?php if ($abonnesJamaisVenus === []) { ?>
                <p>Aucun abonné actif dans cette situation.</p>
            <?php } else { ?>
                <ul>
                    <?php foreach ($abonnesJamaisVenus as $abonne) { ?>
                        <li><?= htmlspecialchars($abonne['prenom'] . ' ' . $abonne['nom']) ?></li>
                    <?php } ?>
                </ul>
            <?php } ?>
        </section>
        <section>
            <h2>Déclarer une borne</h2>

            <form method="post" action="espace_gerant.php">
                <input type="hidden" name="jeton"
                    value="<?= htmlspecialchars($_SESSION['jetonIncidents']) ?>">

                <p>
                    <label for="nouvelleBorne">Identifiant de la borne</label>
                    <input id="nouvelleBorne" name="nouvelleBorne" type="text"
                        placeholder="ENTREE-3" maxlength="20" required>
                </p>

                <?php if (isset($_SESSION['erreurBorne'])) { ?>
                    <p role="alert">
                        <small><?= htmlspecialchars($_SESSION['erreurBorne']) ?></small>
                    </p>
                    <?php unset($_SESSION['erreurBorne']); ?>
                <?php } ?>

                <button type="submit">Déclarer la borne</button>
            </form>
        </section>
    </main>
</body>
</html>