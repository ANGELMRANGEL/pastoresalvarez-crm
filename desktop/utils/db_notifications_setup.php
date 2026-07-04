<?php
require_once '../../includes/db_connection.php';
// Forzar 127.0.0.1 si es CLI para evitar problemas de socket en Mac
if (php_sapi_name() === 'cli' && $servername === 'localhost') {
    $conn = new mysqli('127.0.0.1', $username, $password, $dbname);
}

$sql = "CREATE TABLE IF NOT EXISTS user_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cedula VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    url VARCHAR(555) DEFAULT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cedula (cedula),
    INDEX idx_read (is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

if ($conn->query($sql) === TRUE) {
    echo "Tabla 'user_notifications' creada con éxito.";
} else {
    echo "Error creando tabla: " . $conn->error;
}
?>
