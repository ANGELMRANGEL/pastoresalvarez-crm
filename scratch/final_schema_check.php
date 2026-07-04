<?php
require_once __DIR__ . '/../includes/db_connection.php';
$res = $conn->query("DESCRIBE mensajes_whatsapp");
if($res){
    while($row = $res->fetch_assoc()) {
        echo "{$row['Field']} ({$row['Type']})\n";
    }
} else {
    echo "Table does not exist\n";
}
?>
