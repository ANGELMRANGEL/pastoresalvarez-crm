<?php
require_once __DIR__ . '/../includes/db_connection.php';

$sql = "
    SELECT 
        o.cedula,
        a.nombre,
        a.apellido,
        o.territorio_id,
        t.territorio
    FROM OBREROS o
    JOIN ALMAS a ON o.cedula = a.cedula
    LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio
    WHERE o.cedula = 20244990
";
$res = $conn->query($sql);
if ($res && $row = $res->fetch_assoc()) {
    print_r($row);
} else {
    echo "No encontrado o error: " . $conn->error;
}
?>
