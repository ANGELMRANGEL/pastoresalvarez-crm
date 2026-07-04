<?php
require_once __DIR__ . '/../includes/db_connection.php';

header('Content-Type: text/plain; charset=utf-8');

$check_ac = $conn->query("SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'Repite Encuentro'");
if ($check_ac && $check_ac->num_rows === 0) {
    $conn->query("INSERT INTO ESTATUS_DE_ACOMPANAMIENTO (estatus) VALUES ('Repite Encuentro')");
}

$check_for = $conn->query("SELECT id FROM ESTATUS_DE_FORMACION WHERE estatus = 'Repite Encuentro'");
if ($check_for && $check_for->num_rows === 0) {
    $conn->query("INSERT INTO ESTATUS_DE_FORMACION (estatus) VALUES ('Repite Encuentro')");
}

echo "=== TABLA ACOMPANAMIENTO ===\n";
$res_ac = $conn->query("SELECT id, estatus FROM ESTATUS_DE_ACOMPANAMIENTO ORDER BY id");
while ($r = $res_ac->fetch_assoc()) {
    echo "ID: " . $r['id'] . " | Estatus: " . $r['estatus'] . "\n";
}

echo "\n=== TABLA FORMACION ===\n";
$res_for = $conn->query("SELECT id, estatus FROM ESTATUS_DE_FORMACION ORDER BY id");
while ($r = $res_for->fetch_assoc()) {
    echo "ID: " . $r['id'] . " | Estatus: " . $r['estatus'] . "\n";
}
?>
