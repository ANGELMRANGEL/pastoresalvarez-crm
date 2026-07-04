<?php
require_once __DIR__ . '/../includes/db_connection.php';

echo "=== REGISTROS DE WILMARYS LIENDO ===\n";
$stmt = $conn->prepare("SELECT alma_id, nombre, apellido, cedula FROM ALMAS WHERE nombre LIKE '%Wilmarys%' AND apellido LIKE '%Liendo%'");
$stmt->execute();
$almas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
print_r($almas);

if (!empty($almas)) {
    $alma_id = $almas[0]['alma_id'];
    
    echo "\n=== REGISTROS EN ETAPA_ACOMPANAMIENTO ===\n";
    $stmt2 = $conn->prepare("SELECT * FROM ETAPA_ACOMPANAMIENTO WHERE alma_id = ?");
    $stmt2->bind_param("i", $alma_id);
    $stmt2->execute();
    print_r($stmt2->get_result()->fetch_all(MYSQLI_ASSOC));

    echo "\n=== REGISTROS EN ETAPA_FORMACION ===\n";
    $stmt3 = $conn->prepare("SELECT * FROM ETAPA_FORMACION WHERE alma_id = ?");
    $stmt3->bind_param("i", $alma_id);
    $stmt3->execute();
    print_r($stmt3->get_result()->fetch_all(MYSQLI_ASSOC));

    echo "\n=== REGISTROS EN ENCUENTRISTAS ===\n";
    $stmt4 = $conn->prepare("SELECT * FROM ENCUENTRISTAS WHERE alma_id = ?");
    $stmt4->bind_param("i", $alma_id);
    $stmt4->execute();
    print_r($stmt4->get_result()->fetch_all(MYSQLI_ASSOC));
}
