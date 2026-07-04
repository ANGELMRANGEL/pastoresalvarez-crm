<?php
require_once dirname(__DIR__) . '/includes/db_connection.php';

$output = "";
$stmt = execute_query($conn, "SELECT id, username, nombre_usuario, cedula, rol FROM USUARIOS WHERE id = 33 OR cedula = 12453341 OR nombre_usuario LIKE '%Milagro%' OR username LIKE '%Milagro%'");
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $output .= print_r($row, true) . "\n";
}

file_put_contents(dirname(__DIR__) . '/scratch/output.txt', $output);
echo "Done";
