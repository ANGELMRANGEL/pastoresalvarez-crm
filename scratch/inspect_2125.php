<?php
// Diagnóstico seguro para comprobar quiénes son los Mayordomos en la tabla LAMPARAS
require_once __DIR__ . '/../includes/db_connection.php';

header('Content-Type: text/plain; charset=utf-8');

echo "=========================================================\n";
echo "DIAGNÓSTICO: MAYORDOMOS REGISTRADOS EN LA TABLA LAMPARAS\n";
echo "=========================================================\n\n";

$sql = "SELECT id, representante_nombre, representante_cedula, es_mayordomo, territorio_id FROM LAMPARAS WHERE es_mayordomo = 1";
$res = $conn->query($sql);
if ($res) {
    echo "Se encontraron " . $res->num_rows . " registros con es_mayordomo = 1:\n\n";
    while ($row = $res->fetch_assoc()) {
        echo "   - ID: " . $row['id'] . "\n";
        echo "     Nombre: " . $row['representante_nombre'] . "\n";
        echo "     Cédula: " . $row['representante_cedula'] . "\n";
        echo "     Territorio ID: " . ($row['territorio_id'] ?? 'NULL') . "\n\n";
    }
} else {
    echo "Error al ejecutar la consulta: " . $conn->error . "\n";
}

echo "=========================================================\n";
echo "FIN DEL DIAGNÓSTICO\n";
echo "=========================================================\n";
