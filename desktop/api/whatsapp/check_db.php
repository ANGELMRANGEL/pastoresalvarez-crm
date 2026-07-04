<?php
require_once __DIR__ . '/../../../includes/db_connection.php';
header('Content-Type: text/plain');

echo "Checking Table: mensajes_whatsapp\n";
$res = $conn->query("DESCRIBE mensajes_whatsapp");
if (!$res) {
    echo "Error: " . $conn->error . "\n";
    echo "Creating table...\n";
    $sql = "CREATE TABLE IF NOT EXISTS mensajes_whatsapp (
        id INT AUTO_INCREMENT PRIMARY KEY,
        message_id VARCHAR(100) UNIQUE,
        phone VARCHAR(20),
        body TEXT,
        direction ENUM('IN', 'OUT'),
        status INT DEFAULT 0,
        leido TINYINT DEFAULT 0,
        media_url TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    if ($conn->query($sql)) echo "Table created successfully.\n";
    else echo "Failed to create table: " . $conn->error . "\n";
} else {
    while ($row = $res->fetch_assoc()) {
        echo $row['Field'] . " (" . $row['Type'] . ")\n";
    }
}
?>
