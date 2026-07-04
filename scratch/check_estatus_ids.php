<?php
require_once __DIR__ . '/../includes/db_connection.php';

echo "=== ESTATUS_DE_ACOMPANAMIENTO ===\n";
$res1 = $conn->query("SELECT id, estatus FROM ESTATUS_DE_ACOMPANAMIENTO");
print_r($res1->fetch_all(MYSQLI_ASSOC));

echo "\n=== ESTATUS_DE_FORMACION ===\n";
$res2 = $conn->query("SELECT id, estatus FROM ESTATUS_DE_FORMACION");
print_r($res2->fetch_all(MYSQLI_ASSOC));
