<?php
require_once __DIR__ . '/../includes/db_connection.php';
$res = $conn->query("SELECT status, COUNT(*) as total FROM WHATSAPP_QUEUE GROUP BY status");
while($row = $res->fetch_assoc()) echo $row['status'] . ": " . $row['total'] . "\n";
echo "---\n";
$res = $conn->query("SELECT * FROM WHATSAPP_QUEUE ORDER BY id DESC LIMIT 5");
while($row = $res->fetch_assoc()) {
    echo "ID: " . $row['id'] . " | Status: " . $row['status'] . " | To: " . $row['phone'] . "\n";
}
