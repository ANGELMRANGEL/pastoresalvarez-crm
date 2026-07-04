<?php
require_once __DIR__ . '/../includes/db_connection.php';
$conn->query("TRUNCATE TABLE WHATSAPP_QUEUE");
echo "COLA DE WHATSAPP VACIADA DE EMERGENCIA";
