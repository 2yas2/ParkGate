<?php
$_SESSION['jetonDeconnexion'] ??= bin2hex(random_bytes(32));
?>

<form method="post" action="deconnexion.php">
    <input type="hidden" name="jeton"
           value="<?= htmlspecialchars($_SESSION['jetonDeconnexion']) ?>">
    <button type="submit">Se déconnecter</button>
</form>