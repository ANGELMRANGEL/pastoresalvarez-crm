<?php
require_once 'includes/db_connection.php';
$res = $conn->query("DESCRIBE OBREROS");
$data = [];
while ($row = $res->fetch_assoc()) {
    $data[] = $row;
}
echo json_encode($data, JSON_PRETTY_PRINT);
?>
