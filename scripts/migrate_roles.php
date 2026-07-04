<?php
// /tmp/migrate_roles.php

require_once __DIR__ . '/../includes/db_connection.php';

echo "Starting role migration...\n";

// Update the 3 role columns in USUARIOS table
$stmt = $conn->prepare("UPDATE USUARIOS SET rol = 'Coordinador Territorial' WHERE rol = 'Mayordomo'");
$stmt->execute();
$affected1 = $stmt->affected_rows;
$stmt->close();

$stmt = $conn->prepare("UPDATE USUARIOS SET rol_secundario = 'Coordinador Territorial' WHERE rol_secundario = 'Mayordomo'");
$stmt->execute();
$affected2 = $stmt->affected_rows;
$stmt->close();

$stmt = $conn->prepare("UPDATE USUARIOS SET rol_terciario = 'Coordinador Territorial' WHERE rol_terciario = 'Mayordomo'");
$stmt->execute();
$affected3 = $stmt->affected_rows;
$stmt->close();

echo "Migration complete.\n";
echo "Affected rows (rol): $affected1\n";
echo "Affected rows (rol_secundario): $affected2\n";
echo "Affected rows (rol_terciario): $affected3\n";

$conn->close();
?>
