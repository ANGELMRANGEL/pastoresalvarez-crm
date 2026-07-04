<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once '../includes/db_connection.php';

$res_active = $conn->query("SELECT id FROM ENCUENTROS WHERE culminado = 0 LIMIT 1");
if (!$res_active || $res_active->num_rows == 0) {
    die("No active encuentro\n");
}
$meta = $res_active->fetch_assoc();
$evento_id = $meta['id'];

// Eliminar todos los registros con confirma = 0 o nulo
$sql = "DELETE FROM ENCUENTRISTAS WHERE encuentro_id = ? AND (confirma = 0 OR confirma IS NULL)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $evento_id);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

echo "Deleted $affected rows from ENCUENTRISTAS where confirma = 0/NULL for event $evento_id.\n";

$conn->close();
?>
