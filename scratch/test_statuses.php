<?php
require_once __DIR__ . '/../includes/db_connection.php';
echo "=== ESTATUS_DE_ACOMPANAMIENTO ===\n";
$res1 = $conn->query("SELECT id, estatus FROM ESTATUS_DE_ACOMPANAMIENTO");
while ($row = $res1->fetch_assoc()) {
    echo "ID: " . $row['id'] . " | " . $row['estatus'] . "\n";
}
echo "\n=== ESTATUS_DE_FORMACION ===\n";
$res2 = $conn->query("SELECT id, estatus FROM ESTATUS_DE_FORMACION");
while ($row = $res2->fetch_assoc()) {
    echo "ID: " . $row['id'] . " | " . $row['estatus'] . "\n";
}
