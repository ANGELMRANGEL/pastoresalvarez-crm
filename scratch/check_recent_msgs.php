<?php
require_once '/Volumes/MacMiniDock/Webs/pastoresalvarez.com/includes/db_connection.php';
$res = $conn->query("SELECT * FROM mensajes_whatsapp ORDER BY id DESC LIMIT 5");
while($row = $res->fetch_assoc()) {
    print_r($row);
}
?>
