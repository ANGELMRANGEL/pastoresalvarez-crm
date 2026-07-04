<?php
require_once __DIR__ . '/../includes/db_connection.php';

$res_tables = $conn->query("SHOW TABLES");
$tables = [];
while ($row = $res_tables->fetch_row()) {
    $tables[] = $row[0];
}

foreach ($tables as $t) {
    try {
        $res = $conn->query("SHOW CREATE TABLE `$t`");
        if ($row = $res->fetch_assoc()) {
            echo "=======================================\n";
            echo "--- ESTRUCTURA DE LA TABLA $t ---\n";
            echo $row['Create Table'] . "\n";
        }
        
        $res_count = $conn->query("SELECT COUNT(*) FROM `$t`");
        $count_row = $res_count->fetch_row();
        echo "CANTIDAD DE REGISTROS: " . $count_row[0] . "\n";
        echo "=======================================\n\n";
    } catch (Exception $e) {
        echo "Error al obtener tabla $t: " . $e->getMessage() . "\n\n";
    }
}
