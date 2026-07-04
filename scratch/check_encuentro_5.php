<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once '../includes/db_connection.php';

$evento_id = 5;

$sql = "
    SELECT e.id, e.alma_id, a.nombre, a.apellido, e.confirma, e.pago, e.asistio
    FROM ENCUENTRISTAS e
    JOIN ALMAS a ON e.alma_id = a.alma_id
    WHERE e.encuentro_id = ?
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $evento_id);
$stmt->execute();
$res = $stmt->get_result();

echo "Registros en ENCUENTRISTAS para encuentro_id = 5:\n";
$total = 0;
while ($row = $res->fetch_assoc()) {
    $total++;
    echo "ID: {$row['id']} | Alma ID: {$row['alma_id']} | Nombre: {$row['nombre']} {$row['apellido']} | Confirma: " . (var_export($row['confirma'], true)) . " | Pago: {$row['pago']} | Asistió: {$row['asistio']}\n";
}
echo "Total: $total registros.\n";

$conn->close();
?>
