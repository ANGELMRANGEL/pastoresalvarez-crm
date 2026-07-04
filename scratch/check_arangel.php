<?php
require_once __DIR__ . '/../includes/db_connection.php';
$output = "";
$res = $conn->query("SELECT id, nombre_usuario, cedula, rol, rol_secundario, rol_terciario, pin FROM USUARIOS WHERE LOWER(nombre_usuario) = 'arangel' OR id = 33");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $output .= print_r($row, true) . "\n";
    }
} else {
    $output .= "Query failed: " . $conn->error . "\n";
}
file_put_contents(__DIR__ . '/arangel_result.txt', $output);
echo "Done\n";
