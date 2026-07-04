<?php
require_once __DIR__ . '/../includes/db_connection.php';

echo "=== ESTATUS DE ALCANCE ===\n";
$res = $conn->query("SELECT id, estatus FROM ESTATUS_DE_ALCANCE");
while ($row = $res->fetch_assoc()) {
    echo "ID: {$row['id']} | {$row['estatus']}\n";
}

echo "\n=== ESTATUS DE ACOMPAÑAMIENTO ===\n";
$res = $conn->query("SELECT id, estatus FROM ESTATUS_DE_ACOMPANAMIENTO");
while ($row = $res->fetch_assoc()) {
    echo "ID: {$row['id']} | {$row['estatus']}\n";
}

echo "\n=== ESTATUS DE FORMACIÓN ===\n";
$res = $conn->query("SELECT id, estatus FROM ESTATUS_DE_FORMACION");
while ($row = $res->fetch_assoc()) {
    echo "ID: {$row['id']} | {$row['estatus']}\n";
}
