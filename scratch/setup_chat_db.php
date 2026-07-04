<?php
require_once __DIR__ . '/../includes/db_connection.php';

require_once __DIR__ . '/../includes/db_connection.php';

$sql1 = "CREATE TABLE IF NOT EXISTS whatsapp_chats (
    id INT AUTO_INCREMENT PRIMARY KEY,
    phone_number VARCHAR(20) NOT NULL UNIQUE,
    contact_name VARCHAR(100),
    last_message TEXT,
    last_message_time DATETIME,
    unread_count INT DEFAULT 0
)";

$sql2 = "CREATE TABLE IF NOT EXISTS whatsapp_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    phone_number VARCHAR(20) NOT NULL,
    direction ENUM('inbound', 'outbound') NOT NULL,
    message_body TEXT,
    status VARCHAR(20) DEFAULT 'sent',
    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX (phone_number)
)";

if ($conn->query($sql1)) echo "whatsapp_chats table created/exists.\n";
else echo "Error creating whatsapp_chats: " . $conn->error . "\n";

if ($conn->query($sql2)) echo "whatsapp_messages table created/exists.\n";
else echo "Error creating whatsapp_messages: " . $conn->error . "\n";

?>
