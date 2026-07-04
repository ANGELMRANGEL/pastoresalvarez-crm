<?php
require_once 'includes/db_connection.php';
$tables = ['WHATSAPP_QUEUE', 'WHATSAPP_QUEUE_LOGS', 'CORE_NOTIFICATION_LOGS'];
foreach ($tables as $t) {
    try {
        echo "Truncating $t...\n";
        $conn->query("TRUNCATE TABLE $t");
    } catch (Exception $e) {
        echo "Error truncating $t: " . $e->getMessage() . "\n";
    }
}
echo "Done.\n";
