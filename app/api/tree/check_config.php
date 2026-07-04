<?php
require_once '../../../includes/db_connection.php';
$result = $conn->query("SELECT * FROM inicio_config");
while ($row = $result->fetch_assoc()) {
    echo $row['meta_key'] . " => " . $row['meta_value'] . "\n";
}
