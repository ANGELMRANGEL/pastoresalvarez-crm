<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/../includes/db_connection.php';

echo "### ALERT CONFIGURATION ###\n";
$res = $conn->query("SELECT id, name, script_path FROM AUTOMATIC_ALERTS_CONFIG");
if ($res) {
    while($row = $res->fetch_assoc()) {
        echo "ID: " . $row['id'] . " | Name: " . $row['name'] . " | Path: " . $row['script_path'] . "\n";
    }
}
