<?php
require_once __DIR__ . '/config/db.php';

$pdo = getDBConnection();
$stmt = $pdo->query("SELECT * FROM roles");
$roles = $stmt->fetchAll();

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'estado' => 'conectado',
    'roles'  => $roles
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

?>