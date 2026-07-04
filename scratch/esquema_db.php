<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once '../includes/db_connection.php';

header('Content-Type: text/plain; charset=utf-8');

echo "=== DIAGNÓSTICO ESTRUCTURA DB GESTIÓN ===\n\n";

// Listar tablas
$res = $conn->query("SHOW TABLES");
while ($row = $res->fetch_row()) {
    $table = $row[0];
    echo "Tabla: $table\n";
    $fields = $conn->query("DESCRIBE `$table`");
    if ($fields) {
        while ($f = $fields->fetch_assoc()) {
            echo "  - " . $f['Field'] . " (" . $f['Type'] . ")\n";
        }
    }
    echo "\n";
}

$conn->close();
?>
