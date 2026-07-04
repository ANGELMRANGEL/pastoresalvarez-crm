<?php
require_once dirname(__DIR__) . '/includes/db_connection.php';
require_once dirname(__DIR__) . '/app/api/tree/helpers.php';

header('Content-Type: text/plain');

$enlace_ids = [33, 2]; // Milagro Velazquez (33) and Manuel Villorin (2)
$etapa = 'formacion';

echo "Testing without filter:\n";
$counts = getBatchCountsForEnlaces($conn, $enlace_ids, $etapa, false);
print_r($counts);

echo "Testing with filter [2,3,4]:\n";
$counts_f = getBatchCountsForEnlaces($conn, $enlace_ids, $etapa, [2,3,4]);
print_r($counts_f);
