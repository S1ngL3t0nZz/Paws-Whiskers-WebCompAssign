<?php
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

echo json_encode([
    'loggedIn' => isLoggedIn(),
    'isAdmin' => isAdmin(),
    'fullName' => $_SESSION['full_name'] ?? null,
]);
