<?php
session_start();

if (($_SESSION['role'] ?? '') !== 'gerant') {
    header('Location: connexion.php');
    exit;
}

try {
    $pdo = require __DIR__ . '/../parking_bd.php';

    $requeteAbonnements = $pdo->query(
        "SELECT a.idAbonnement AS id, u.prenomAbonne AS prenom, u.nomAbonne AS nom,
            INITCAP(f.libelleFormule) AS formule, f.nbVehiculesMax AS maximum,
            COUNT(c.immatriculation) AS nombre
        FROM Abonnement a
        JOIN Utilisateur u ON u.idUtilisateur = a.idUtilisateur
        JOIN Formule f ON f.idFormule = a.idFormule
        LEFT JOIN Couvrir c ON c.idAbonnement = a.idAbonnement
        WHERE a.statutAbonnement = 'actif'
        GROUP BY a.idAbonnement, u.prenomAbonne, u.nomAbonne, f.libelleFormule, f.nbVehiculesMax
        ORDER BY u.nomAbonne, u.prenomAbonne, a.idAbonnement"
    );
    $abonnements = $requeteAbonnements->fetchAll(PDO::FETCH_ASSOC);

    $requeteVehicules = $pdo->query(
        'SELECT immatriculation AS plaque, marqueVehicule AS marque, modeleVehicule AS modele
        FROM Vehicule
        ORDER BY immatriculation'
    );
    $vehicules = $requeteVehicules->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Impossible de charger la liste des abonnements.');
}

$message = $_SESSION['messageVehicule'] ?? '';
unset($_SESSION['messageVehicule']);

$_SESSION['jetonVehicule'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idAbonnement = filter_input(INPUT_POST, 'idAbonnement', FILTER_VALIDATE_INT);
    $choixVehicule = filter_input(INPUT_POST, 'immatriculation') ?? '';
    $nouveauVehicule = ($choixVehicule === 'nouveau');

    if ($nouveauVehicule) {
        $plaque = strtoupper(trim(filter_input(INPUT_POST, 'nouvellePlaque') ?? ''));
        $marque = trim(filter_input(INPUT_POST, 'marque') ?? '');
        $modele = trim(filter_input(INPUT_POST, 'modele') ?? '');
    } else {
        $plaque = $choixVehicule;
    }
    $jeton = filter_input(INPUT_POST, 'jeton') ?? '';

    if (!hash_equals($_SESSION['jetonVehicule'], $jeton)) {
        $message = 'Rechargez le formulaire avant de réessayer.';
    } elseif (!$idAbonnement || $plaque === '') {
        $message = 'Choisissez un abonnement et un véhicule.';
    } else {
        try {
            $pdo->beginTransaction();

            // Verrou sur l'abonnement : deux ajouts simultanés ne peuvent pas dépasser la limite
            $verrouAbonnement = $pdo->prepare(
                "SELECT a.idUtilisateur AS abonne, f.nbVehiculesMax AS maximum,
                    INITCAP(f.libelleFormule) AS formule
                FROM Abonnement a
                JOIN Formule f ON f.idFormule = a.idFormule
                WHERE a.idAbonnement = :abonnement AND a.statutAbonnement = 'actif'
                FOR UPDATE OF a"
            );
            $verrouAbonnement->execute(['abonnement' => $idAbonnement]);
            $abonnement = $verrouAbonnement->fetch(PDO::FETCH_ASSOC);

            if ($abonnement === false) {
                throw new DomainException('Cet abonnement est introuvable ou n’est plus actif.');
            }

            $comptage = $pdo->prepare(
                'SELECT COUNT(*) FROM Couvrir WHERE idAbonnement = :abonnement'
            );
            $comptage->execute(['abonnement' => $idAbonnement]);
            $nombre = (int) $comptage->fetchColumn();

            if ($nombre >= (int) $abonnement['maximum']) {
                throw new DomainException(
                    'La formule ' . $abonnement['formule'] . ' couvre au maximum '
                    . $abonnement['maximum'] . ' véhicule(s) : limite atteinte.'
                );
            }

            if ($nouveauVehicule) {
                if ($marque === '' || $modele === '') {
                    throw new DomainException('Renseignez la marque et le modèle du véhicule.');
                }

                $ajoutVehicule = $pdo->prepare(
                    'INSERT INTO Vehicule (immatriculation, marqueVehicule, modeleVehicule)
                    VALUES (:plaque, :marque, :modele)
                    ON CONFLICT (immatriculation) DO NOTHING'
                );
                $ajoutVehicule->execute([
                    'plaque' => $plaque,
                    'marque' => $marque,
                    'modele' => $modele
                ]);

                if ($ajoutVehicule->rowCount() === 0) {
                    throw new DomainException('Cette plaque existe déjà. Choisissez-la dans la liste.');
                }
            } else {
                $verrouVehicule = $pdo->prepare(
                    'SELECT immatriculation
                    FROM Vehicule
                    WHERE immatriculation = :plaque
                    FOR UPDATE'
                );
                $verrouVehicule->execute(['plaque' => $plaque]);

                if ($verrouVehicule->fetchColumn() === false) {
                    throw new DomainException('Ce véhicule est introuvable.');
                }

                $autreAbonne = $pdo->prepare(
                    'SELECT 1
                    FROM Couvrir c
                    JOIN Abonnement a ON a.idAbonnement = c.idAbonnement
                    WHERE c.immatriculation = :plaque
                    AND a.idUtilisateur <> :abonne
                    LIMIT 1'
                );
                $autreAbonne->execute(['plaque' => $plaque, 'abonne' => $abonnement['abonne']]);

                if ($autreAbonne->fetchColumn() !== false) {
                    throw new DomainException('Ce véhicule est déjà rattaché à un autre abonné.');
                }

                $dejaCouvert = $pdo->prepare(
                    'SELECT 1 FROM Couvrir WHERE idAbonnement = :abonnement AND immatriculation = :plaque'
                );
                $dejaCouvert->execute(['abonnement' => $idAbonnement, 'plaque' => $plaque]);

                if ($dejaCouvert->fetchColumn() !== false) {
                    throw new DomainException('Ce véhicule est déjà couvert par cet abonnement.');
                }
            }

            $liaison = $pdo->prepare(
                'INSERT INTO Couvrir (idAbonnement, immatriculation)
                VALUES (:abonnement, :plaque)'
            );
            $liaison->execute(['abonnement' => $idAbonnement, 'plaque' => $plaque]);

            $pdo->commit();
            unset($_SESSION['jetonVehicule']);
            $_SESSION['messageVehicule'] = "Véhicule $plaque rattaché à l'abonnement n° $idAbonnement ("
                . ($nombre + 1) . '/' . $abonnement['maximum'] . ').';

            header('Location: ajouter_vehicule.php', true, 303);
            exit;
        } catch (DomainException $e) {
            $pdo->rollBack();
            $message = $e->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $message = 'Impossible de rattacher ce véhicule (vérifiez le format de la plaque : AB-123-CD).';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ajouter un véhicule | Parking Les Tilleuls</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="conteneur">
        <a href="espace_gerant.php">Retour à l'espace gérant</a>
        <h1>Ajouter un véhicule à un abonnement</h1>
        <p>Chaque formule couvre un nombre limité de véhicules : mensuelle 1, trimestrielle 2, annuelle 3.</p>

        <form method="post" action="ajouter_vehicule.php">
            <input type="hidden" name="jeton" value="<?= htmlspecialchars($_SESSION['jetonVehicule']) ?>">
            <p>
                <label for="abonnement">Abonnement actif</label>
                <select id="abonnement" name="idAbonnement" required>
                    <option value="">Choisir un abonnement</option>
                    <?php foreach ($abonnements as $ligne) { ?>
                        <option value="<?= (int) $ligne['id'] ?>">
                            <?= htmlspecialchars('n° ' . $ligne['id'] . ' — ' . $ligne['prenom'] . ' ' . $ligne['nom']
                                . ' — ' . $ligne['formule'] . ' (' . $ligne['nombre'] . '/' . $ligne['maximum'] . ' véhicules)') ?>
                        </option>
                    <?php } ?>
                </select>
            </p>

            <p>
                <label for="plaque">Véhicule à rattacher</label>
                <select id="plaque" name="immatriculation" required>
                    <option value="">Choisir un véhicule</option>
                    <option value="nouveau">Ajouter un nouveau véhicule</option>
                    <?php foreach ($vehicules as $vehicule) { ?>
                        <option value="<?= htmlspecialchars($vehicule['plaque']) ?>">
                            <?= htmlspecialchars($vehicule['plaque'] . ' — ' . $vehicule['marque'] . ' ' . $vehicule['modele']) ?>
                        </option>
                    <?php } ?>
                </select>
            </p>

            <details>
                <summary>Informations à remplir pour un nouveau véhicule</summary>

                <p>
                    <label for="nouvellePlaque">Immatriculation</label>
                    <input id="nouvellePlaque" name="nouvellePlaque" type="text"
                        placeholder="AB-123-CD" maxlength="9">
                </p>
                <p>
                    <label for="marque">Marque</label>
                    <input id="marque" name="marque" type="text" maxlength="50">
                </p>
                <p>
                    <label for="modele">Modèle</label>
                    <input id="modele" name="modele" type="text" maxlength="50">
                </p>
            </details>

            <button type="submit">Rattacher le véhicule</button>
        </form>

        <?php if ($message !== '') { ?>
            <p><?= htmlspecialchars($message) ?></p>
        <?php } ?>
    </main>
</body>
</html>
