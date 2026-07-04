<?php
require_once '/Volumes/MacMiniDock/Webs/pastoresalvarez.com/includes/db_connection.php';
$res = $conn->query("SHOW CREATE TABLE mensajes_whatsapp");
$row = $res->fetch_assoc();
echo "TABLE mensajes_whatsapp:\n" . $row['Create Table'] . "\n\n";

$res = $conn->query("SHOW CREATE TABLE whatsapp_messages");
$row = $res->fetch_assoc();
echo "TABLE whatsapp_messages:\n" . $row['Create Table'] . "\n\n";
?>
