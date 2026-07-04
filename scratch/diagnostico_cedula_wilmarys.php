<?php
require_once __DIR__ . '/../includes/db_connection.php';

$cedula = '23791162';

echo "=== REGISTROS EN ALMAS CON CEDULA $cedula ===\n";
$stmt1 = $conn->prepare("SELECT alma_id, nombre, apellido, cedula FROM ALMAS WHERE cedula = ?");
$stmt1->bind_param("s", $cedula);
$stmt1->execute();
print_r($stmt1->get_result()->fetch_all(MYSQLI_ASSOC));

echo "\n=== REGISTROS EN ENCUENTRISTAS CON CEDULA $cedula ===\n";
$stmt2 = $conn->prepare("SELECT * FROM ENCUENTRISTAS WHERE cedula = ? OR alma_id IN (SELECT alma_id FROM ALMAS WHERE cedula = ?)");
$stmt2->bind_param("ss", $cedula, $cedula);
$stmt2->execute();
print_r($stmt2->get_result()->fetch_all(MYSQLI_ASSOC));
