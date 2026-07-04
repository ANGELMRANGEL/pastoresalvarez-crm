<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db_connection.php';

header('Content-Type: text/plain; charset=utf-8');

$cedula_endrina = '20244990';

echo "=== DIAGNÓSTICO ENDRINA ===\n\n";

// Obrero
$res = $conn->query("SELECT * FROM OBREROS WHERE cedula = '$cedula_endrina'");
echo "OBREROS:\n";
print_r($res->fetch_assoc());
echo "\n";

// Alma
$res2 = $conn->query("SELECT * FROM ALMAS WHERE cedula = '$cedula_endrina'");
echo "ALMAS:\n";
print_r($res2->fetch_assoc());
echo "\n";

// Discípulos donde ella es acompañante
$res3 = $conn->query("SELECT a.nombre, a.apellido, ea.territorio_id FROM ETAPA_ACOMPANAMIENTO ea JOIN ALMAS a ON ea.alma_id = a.alma_id WHERE ea.cedula_acompanante = '$cedula_endrina'");
echo "DISCÍPULOS EN ACOMPAÑAMIENTO:\n";
while($row = $res3->fetch_assoc()) {
    print_r($row);
}
echo "\n";

// Discípulos donde ella es mentor
$res4 = $conn->query("SELECT a.nombre, a.apellido, ef.territorio_id FROM ETAPA_FORMACION ef JOIN ALMAS a ON ef.alma_id = a.alma_id WHERE ef.cedula_mentor = '$cedula_endrina'");
echo "DISCÍPULOS EN FORMACIÓN:\n";
while($row = $res4->fetch_assoc()) {
    print_r($row);
}

$conn->close();
?>
