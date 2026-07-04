<?php
require_once '../../../includes/db_connection.php';
echo "--- ALMAS ---\n";
$result = $conn->query("DESCRIBE ALMAS");
while ($row = $result->fetch_assoc()) echo $row['Field'] . "\n";
echo "\n--- RANGO_EDAD ---\n";
$result = $conn->query("DESCRIBE RANGO_EDAD");
if ($result) while ($row = $result->fetch_assoc()) echo $row['Field'] . "\n";
echo "\n--- RANGOS_EDAD ---\n";
$result = $conn->query("DESCRIBE RANGOS_EDAD");
if ($result) while ($row = $result->fetch_assoc()) echo $row['Field'] . "\n";
