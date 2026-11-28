<?php
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$jeton = $_POST['jeton'] ?? '';

if (!isset($_SESSION['jetonDeconnexion'])
    || !is_string($jeton)
    || !hash_equals($_SESSION['jetonDeconnexion'], $jeton)) {
    http_response_code(403);
    exit('Demande de déconnexion invalide.');
}

$_SESSION = [];
session_destroy();

header('Location: connexion.php', true, 303);
exit;