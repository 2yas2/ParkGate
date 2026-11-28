<?php
session_start();

if (($_SESSION['role'] ?? '') !== 'gerant') {
    header('Location: connexion.php');
    exit;
}

try {
    $pdo = require __DIR__ . '/../parking_bd.php';

    $requete = $pdo->query(
        "SELECT idUtilisateur AS id, prenomAbonne AS prenom, nomAbonne AS nom
         FROM Utilisateur
         WHERE roleUtilisateur = 'abonne'
         ORDER BY nomAbonne, prenomAbonne"
    );

    $abonnes = $requete->fetchAll(PDO::FETCH_ASSOC);

    $requeteFormules = $pdo->query(
        "SELECT idFormule AS id, INITCAP(libelleFormule) AS libelle, prixFormule AS prix
        FROM Formule
        ORDER BY dureeMois"
    );

    $formules = $requeteFormules->fetchAll(PDO::FETCH_ASSOC);

    $requeteVehicules = $pdo->query(
        'SELECT immatriculation AS plaque, marqueVehicule AS marque, modeleVehicule AS modele
        FROM Vehicule
        ORDER BY immatriculation'
    );
    $vehicules = $requeteVehicules->fetchAll(PDO::FETCH_ASSOC);

    $idAbonneChoisi = filter_input(INPUT_POST, 'idAbonne', FILTER_VALIDATE_INT);

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Impossible de charger la liste des abonnés.');
}

$message = $_SESSION['messageAbonnement'] ?? '';
unset($_SESSION['messageAbonnement']);

$_SESSION['jetonAbonnement'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nouvelAbonne = ($_POST['idAbonne'] ?? '') === 'nouveau';
    $idAbonne = filter_input(INPUT_POST, 'idAbonne', FILTER_VALIDATE_INT);
    $idFormule = filter_input(INPUT_POST, 'idFormule', FILTER_VALIDATE_INT);
    $choixVehicule = filter_input(INPUT_POST, 'immatriculation') ?? '';
    $nouveauVehicule = ($choixVehicule === 'nouveau');

    if ($nouveauVehicule) {
        $plaque = strtoupper(trim(filter_input(INPUT_POST, 'nouvellePlaque') ?? ''));
        $marque = trim(filter_input(INPUT_POST, 'marque') ?? '');
        $modele = trim(filter_input(INPUT_POST, 'modele') ?? '');
    } else {
        $plaque = $choixVehicule;
    }
    $debut = filter_input(INPUT_POST, 'dateDebut') ?? '';
    $fin = filter_input(INPUT_POST, 'dateFin') ?? '';
    $jeton = filter_input(INPUT_POST, 'jeton') ?? '';

    if (!hash_equals($_SESSION['jetonAbonnement'], $jeton)) {
        $message = 'Rechargez le formulaire avant de réessayer.';
    } elseif ((!$nouvelAbonne && !$idAbonne) || !$idFormule || $plaque === '') {
        $message = 'Choisissez un abonné, une formule et un véhicule.';
    } elseif ($debut === '' || $fin === '' || $debut < '2020-01-01' || $fin <= $debut) {
        $message = 'Vérifiez les dates : la fin doit être après le début.';
    } else {
        try {
            $pdo->beginTransaction();

            if ($nouvelAbonne) {
                $prenom = trim(filter_input(INPUT_POST, 'nouveauPrenom') ?? '');
                $nom = trim(filter_input(INPUT_POST, 'nouveauNom') ?? '');
                $email = trim(filter_input(INPUT_POST, 'nouvelEmail') ?? '');
                $login = trim(filter_input(INPUT_POST, 'nouveauLogin') ?? '');
                $motDePasse = filter_input(INPUT_POST, 'nouveauMdp') ?? '';

                if ($prenom === '' || $nom === '' || $motDePasse === '') {
                    throw new DomainException('Renseignez le prénom, le nom et le mot de passe.');
                }

                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new DomainException('Adresse e-mail invalide.');
                }

                if (!preg_match('/^[a-z0-9]{1,30}$/D', $login)) {
                    throw new DomainException('Identifiant invalide : utilisez des minuscules ou des chiffres.');
                }

                $creationAbonne = $pdo->prepare(
                    "INSERT INTO Utilisateur
                        (prenomAbonne, nomAbonne, emailAbonne, login, motDePasse, roleUtilisateur)
                    VALUES (:prenom, :nom, :email, :login, :hash, 'abonne')
                    ON CONFLICT DO NOTHING
                    RETURNING idUtilisateur"
                );

                $creationAbonne->execute([
                    'prenom' => $prenom,
                    'nom' => $nom,
                    'email' => $email,
                    'login' => $login,
                    'hash' => password_hash($motDePasse, PASSWORD_DEFAULT)
                ]);

                $idAbonne = $creationAbonne->fetchColumn();

                if ($idAbonne === false) {
                    throw new DomainException('Cet identifiant ou cette adresse e-mail est déjà utilisé.');
                }
            }

            if (!$nouveauVehicule) {
                $verrou = $pdo->prepare(
                    'SELECT immatriculation
                    FROM Vehicule
                    WHERE immatriculation = :plaque
                    FOR UPDATE'
                );
                $verrou->execute(['plaque' => $plaque]);

                if ($verrou->fetchColumn() === false) {
                    throw new DomainException('Ce véhicule est introuvable.');
                }

                $verification = $pdo->prepare(
                    'SELECT 1
                    FROM Couvrir c
                    JOIN Abonnement a ON a.idAbonnement = c.idAbonnement
                    WHERE c.immatriculation = :plaque
                    AND a.idUtilisateur <> :abonne
                    LIMIT 1'
                );
                $verification->execute(['plaque' => $plaque, 'abonne' => $idAbonne]);

                if ($verification->fetchColumn() !== false) {
                    throw new DomainException('Ce véhicule est déjà rattaché à un autre abonné.');
                }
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
            }

            $creation = $pdo->prepare(
                "INSERT INTO Abonnement (idUtilisateur, idFormule, dateDebut, dateFin)
                 SELECT idUtilisateur, :formule, :debut, :fin
                 FROM Utilisateur
                 WHERE idUtilisateur = :abonne AND roleUtilisateur = 'abonne'
                 RETURNING idAbonnement"
            );
            $creation->execute([
                'abonne' => $idAbonne,
                'formule' => $idFormule,
                'debut' => $debut,
                'fin' => $fin
            ]);

            $idAbonnement = $creation->fetchColumn();

            if ($idAbonnement === false) {
                $pdo->rollBack();
                $message = 'Abonné introuvable.';
            } else {
                $liaison = $pdo->prepare(
                    'INSERT INTO Couvrir (idAbonnement, immatriculation)
                     VALUES (:abonnement, :plaque)'
                );
                $liaison->execute([
                    'abonnement' => $idAbonnement,
                    'plaque' => $plaque
                ]);

                $pdo->commit();
                unset($_SESSION['jetonAbonnement']);
                $_SESSION['messageAbonnement'] = "Abonnement n° $idAbonnement enregistré.";

                header('Location: nouvel_abonnement.php', true, 303);
                exit;
            }
        } catch (DomainException $e) {
            $pdo->rollBack();
            $message = $e->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $message = 'Impossible d’enregistrer cet abonnement.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nouvel abonnement | Parking Les Tilleuls</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="conteneur">
        <a href="espace_gerant.php">Retour à l'espace gérant</a>
        <h1>Nouvel abonnement</h1>

        <form method="post" action="nouvel_abonnement.php">
            <input type="hidden" name="jeton" value="<?= htmlspecialchars($_SESSION['jetonAbonnement']) ?>">
            <p>
                <label for="abonne">Abonné</label>
                <select id="abonne" name="idAbonne" required>
                    <option value="">Choisir un abonné</option>
                    <option value="nouveau">Ajouter un nouvel abonné</option>
                    <?php foreach ($abonnes as $abonne) { ?>
                        <option value="<?= (int) $abonne['id'] ?>"
                            <?= (int) $abonne['id'] === $idAbonneChoisi ? 'selected' : '' ?>>
                            <?= htmlspecialchars($abonne['prenom'] . ' ' . $abonne['nom']) ?>
                        </option>
                    <?php } ?>
                </select>
            </p>

            <details>
                <summary>Informations à remplir pour un nouvel abonné</summary>

                <p>
                    <label for="nouveauPrenom">Prénom</label>
                    <input id="nouveauPrenom" name="nouveauPrenom" type="text" maxlength="30">
                </p>
                <p>
                    <label for="nouveauNom">Nom</label>
                    <input id="nouveauNom" name="nouveauNom" type="text" maxlength="40">
                </p>
                <p>
                    <label for="nouvelEmail">E-mail</label>
                    <input id="nouvelEmail" name="nouvelEmail" type="email" maxlength="100">
                </p>
                <p>
                    <label for="nouveauLogin">Identifiant</label>
                    <input id="nouveauLogin" name="nouveauLogin" type="text" maxlength="30">
                </p>
                <p>
                    <label for="nouveauMdp">Mot de passe</label>
                    <input id="nouveauMdp" name="nouveauMdp" type="password"
                        autocomplete="new-password">
                </p>
            </details>

            <p>
                <label for="formule">Formule</label>
                <select id="formule" name="idFormule" required>
                    <option value="">Choisir une formule</option>
                    <?php foreach ($formules as $formule) { ?>
                        <option value="<?= (int) $formule['id'] ?>">
                            <?= htmlspecialchars($formule['libelle']) ?> —
                            <?= number_format($formule['prix'], 2, ',', ' ') ?> €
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

            <p>
                <label for="debut">Date de début</label>
                <input id="debut" name="dateDebut" type="date" min="2020-01-01" required>
            </p>

            <p>
                <label for="fin">Date de fin</label>
                <input id="fin" name="dateFin" type="date" required>
            </p>

            <button type="submit">Enregistrer l'abonnement</button>
        </form>

        <?php if ($message !== '') { ?>
            <p><?= htmlspecialchars($message) ?></p>
        <?php } ?>
    </main>
</body>
</html>