<?php
require_once __DIR__ . '/../conexion.php';

// Let's check if there's any obvious syntax issue or DB errors.
// Turn on all error reporting
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "Testing DB connections and tables...\n";

// Let's run a test query on OBREROS and USUARIOS
$res = $conn->query("DESCRIBE USUARIOS");
while($row = $res->fetch_assoc()) {
    echo "USUARIOS: " . $row['Field'] . " - " . $row['Type'] . " - Null: " . $row['Null'] . "\n";
}

$res = $conn->query("DESCRIBE OBREROS");
while($row = $res->fetch_assoc()) {
    echo "OBREROS: " . $row['Field'] . " - " . $row['Type'] . " - Null: " . $row['Null'] . "\n";
}

$res = $conn->query("DESCRIBE TERRITORIOS");
while($row = $res->fetch_assoc()) {
    echo "TERRITORIOS: " . $row['Field'] . " - " . $row['Type'] . " - Null: " . $row['Null'] . "\n";
}
