<?php
require_once __DIR__ . '/../includes/db_connection.php';

if (!isset($conn)) {
    die("Could not find $conn variable in db_connection.php\n");
}


echo "Fixing territory IDs...\n";

// 1. Update OBREROS: set territorio_id to 18 where it is 0 or NULL
$stmt1 = $conn->query("UPDATE OBREROS SET territorio_id = 18 WHERE territorio_id IS NULL OR territorio_id = 0");
echo "OBREROS updated: " . $conn->affected_rows . " rows\n";

// 2. Update USUARIOS: set territorio_id to 18 where it is 0 or NULL
$stmt2 = $conn->query("UPDATE USUARIOS SET territorio_id = 18 WHERE territorio_id IS NULL OR territorio_id = 0");
echo "USUARIOS updated: " . $conn->affected_rows . " rows\n";

echo "Done.\n";
