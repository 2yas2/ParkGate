<?php
session_start();

$espaces = ['abonne' => 'espace_abonne.php', 'gerant' => 'espace_gerant.php'];

if (isset($espaces[$_SESSION['role'] ?? ''])) {
    header('Location: ' . $espaces[$_SESSION['role']], true, 303);
    exit;
}

$message = $_SESSION['messageInscription'] ?? '';
unset($_SESSION['messageInscription']);

$_SESSION['jetonInscription'] ??= bin2hex(random_bytes(32));

$prenom = '';
$nom = '';
$email = '';
$telephone = '';
$login = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $prenom = trim(filter_input(INPUT_POST, 'prenom') ?? '');
    $nom = trim(filter_input(INPUT_POST, 'nom') ?? '');
    $email = strtolower(trim(filter_input(INPUT_POST, 'email') ?? ''));
    $telephone = preg_replace('/[\s.\-]/', '', filter_input(INPUT_POST, 'telephone') ?? '');
    $login = trim(filter_input(INPUT_POST, 'login') ?? '');
    $motDePasse = filter_input(INPUT_POST, 'motDePasse') ?? '';
    $confirmation = filter_input(INPUT_POST, 'confirmation') ?? '';
    $jeton = filter_input(INPUT_POST, 'jeton') ?? '';

    try {
        if (!hash_equals($_SESSION['jetonInscription'], $jeton)) {
            throw new DomainException('Rechargez le formulaire avant de réessayer.');
        }

        if ($prenom === '' || $nom === '') {
            throw new DomainException('Renseignez votre prénom et votre nom.');
        }

        if (mb_strlen($prenom) > 30 || mb_strlen($nom) > 40) {
            throw new DomainException('Le prénom (30 caractères) ou le nom (40 caractères) est trop long.');
        }

        if (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Adresse e-mail invalide.');
        }

        if ($telephone !== '' && !preg_match('/^[0-9]{10}$/D', $telephone)) {
            throw new DomainException('Le téléphone doit contenir 10 chiffres.');
        }

        if (!preg_match('/^[a-z0-9]{1,30}$/D', $login)) {
            throw new DomainException('Identifiant invalide : 30 minuscules ou chiffres au maximum, sans espace ni accent.');
        }

        if (strlen($motDePasse) < 8 || strlen($motDePasse) > 72) {
            throw new DomainException('Le mot de passe doit contenir entre 8 et 72 caractères.');
        }

        if (!hash_equals($motDePasse, $confirmation)) {
            throw new DomainException('Les deux mots de passe ne sont pas identiques.');
        }

        $pdo = require __DIR__ . '/../parking_bd.php';

        $creationAbonne = $pdo->prepare(
            "INSERT INTO Utilisateur
                (prenomAbonne, nomAbonne, emailAbonne, telAbonne, login, motDePasse, roleUtilisateur)
            VALUES (:prenom, :nom, :email, :telephone, :login, :hash, 'abonne')
            ON CONFLICT DO NOTHING
            RETURNING idUtilisateur"
        );

        $creationAbonne->execute([
            'prenom' => $prenom,
            'nom' => $nom,
            'email' => $email,
            'telephone' => $telephone === '' ? null : $telephone,
            'login' => $login,
            'hash' => password_hash($motDePasse, PASSWORD_DEFAULT)
        ]);

        $idAbonne = $creationAbonne->fetchColumn();

        if ($idAbonne === false) {
            throw new DomainException('Cet identifiant ou cette adresse e-mail est déjà utilisé.');
        }

        session_regenerate_id(true);
        unset($_SESSION['jetonInscription']);
        $_SESSION['idUtilisateur'] = (int) $idAbonne;
        $_SESSION['role'] = 'abonne';

        header('Location: espace_abonne.php', true, 303);
        exit;
    } catch (DomainException $e) {
        $message = $e->getMessage();
    } catch (PDOException $e) {
        error_log($e->getMessage());
        http_response_code(500);
        $message = 'Impossible de créer le compte pour le moment.';
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Créer un compte | Parking Les Tilleuls</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="conteneur">
        <h1>Créer un compte</h1>
        <p>Une fois votre compte créé, adressez-vous au gérant du parking : il y rattachera votre abonnement et votre véhicule.</p>

        <form method="post" action="inscription.php">
            <input type="hidden" name="jeton" value="<?= htmlspecialchars($_SESSION['jetonInscription']) ?>">
            <p>
                <label for="prenom">Prénom</label>
                <input id="prenom" name="prenom" type="text" maxlength="30"
                    autocomplete="given-name" value="<?= htmlspecialchars($prenom) ?>" required>
            </p>
            <p>
                <label for="nom">Nom</label>
                <input id="nom" name="nom" type="text" maxlength="40"
                    autocomplete="family-name" value="<?= htmlspecialchars($nom) ?>" required>
            </p>
            <p>
                <label for="email">E-mail</label>
                <input id="email" name="email" type="email" maxlength="100"
                    autocomplete="email" value="<?= htmlspecialchars($email) ?>" required>
            </p>
            <p>
                <label for="telephone">Téléphone (facultatif)</label>
                <input id="telephone" name="telephone" type="tel" maxlength="14"
                    placeholder="0612345678" autocomplete="tel" value="<?= htmlspecialchars($telephone) ?>">
            </p>
            <p>
                <label for="login">Identifiant (minuscules et chiffres)</label>
                <input id="login" name="login" type="text" maxlength="30" pattern="[a-z0-9]{1,30}"
                    autocomplete="username" value="<?= htmlspecialchars($login) ?>" required>
            </p>
            <p>
                <label for="motDePasse">Mot de passe (8 caractères minimum)</label>
                <input id="motDePasse" name="motDePasse" type="password" minlength="8" maxlength="72"
                    autocomplete="new-password" required>
            </p>
            <p>
                <label for="confirmation">Confirmer le mot de passe</label>
                <input id="confirmation" name="confirmation" type="password" minlength="8" maxlength="72"
                    autocomplete="new-password" required>
            </p>

            <button type="submit">Créer mon compte</button>
        </form>

        <?php if ($message !== '') { ?>
            <p><?= htmlspecialchars($message) ?></p>
        <?php } ?>

        <a href="connexion.php">J'ai déjà un compte</a>
        <a href="index.php">Retour à l'accueil</a>
    </main>
</body>
</html>
