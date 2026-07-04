<?php
require_once __DIR__ . '/../includes/db_connection.php';

$sql = "SELECT a.cedula, a.nombre, a.apellido 
        FROM ALMAS a 
        JOIN OBREROS o ON a.cedula = o.cedula 
        WHERE a.nombre LIKE '%Endrina%' OR a.apellido LIKE '%Endrina%'";
$res = $conn->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        print_r($row);
    }
} else {
    echo $conn->error;
}
?>
