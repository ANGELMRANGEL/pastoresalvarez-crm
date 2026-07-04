<?php
require_once '../../../includes/db_connection.php';
$result = $conn->query("DESCRIBE OBREROS");
while ($row = $result->fetch_assoc()) {
    echo $row['Field'] . "\n";
}
