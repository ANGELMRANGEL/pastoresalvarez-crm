<?php
require_once __DIR__ . '/../includes/db_connection.php';
$tables = ['ETAPA_ALCANCE', 'ETAPA_ACOMPANAMIENTO', 'ETAPA_FORMACION'];
foreach($tables as $t) {
    echo "### $t ###\n";
    $res = $conn->query("DESCRIBE $t");
    while($row = $res->fetch_assoc()) echo $row['Field'] . "\n";
}
