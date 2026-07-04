<?php
require_once 'includes/db_connection.php';
$tables = ['ESTATUS_DE_ALCANCE', 'ESTATUS_DE_ACOMPANAMIENTO', 'ESTATUS_DE_FORMACION'];
foreach ($tables as $table) {
    echo "--- $table ---\n";
    $result = $conn->query("SELECT * FROM $table");
    while ($row = $result->fetch_assoc()) {
        print_r($row);
    }
}
