<?php
session_start();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim(filter_input(INPUT_POST, 'login') ?? '');
    $motDePasse = filter_input(INPUT_POST, 'motDePasse') ?? '';

    try {
        $pdo = require __DIR__ . '/../parking_bd.php';

        $requete = $pdo->prepare(
            'SELECT idUtilisateur AS id, motDePasse AS hash, roleUtilisateur AS role
             FROM Utilisateur
             WHERE login = :login'
        );
        $requete->execute(['login' => $login]);
        $utilisateur = $requete->fetch(PDO::FETCH_ASSOC);

        if ($utilisateur && password_verify($motDePasse, $utilisateur['hash'])) {
            if ($utilisateur['role'] === 'gerant') {
                $pdo->exec(
                    "UPDATE Abonnement
                    SET statutAbonnement = 'expire'
                    WHERE statutAbonnement = 'actif'
                    AND dateFin < CURRENT_DATE"
                );
            }
            session_regenerate_id(true);
            $_SESSION['idUtilisateur'] = (int) $utilisateur['id'];
            $_SESSION['role'] = $utilisateur['role'];

            $page = $utilisateur['role'] === 'gerant'
                ? 'espace_gerant.php'
                : 'espace_abonne.php';

            header('Location: ' . $page, true, 303);
            exit;
        }

        $message = 'Identifiant ou mot de passe incorrect.';
    } catch (PDOException $e) {
        error_log($e->getMessage());
        http_response_code(500);
        $message = 'Connexion à la base indisponible.';
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion au parking</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="conteneur">
        <h1>Connexion</h1>

        <form action="connexion.php" method="post">
            <p>
                <label for="login">Identifiant</label>
                <input type="text" id="login" name="login" required>
            </p>

            <p>
                <label for="motDePasse">Mot de passe</label>
                <input type="password" id="motDePasse" name="motDePasse" required>
            </p>

            <button type="submit">Se connecter</button>
        </form>

        <p><?= $message ?></p>
        <a href="inscription.php">Créer un compte</a>
        <a href="index.php">Retour à l'accueil</a>
    </main>
</body>
</html>