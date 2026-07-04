<?php
require_once __DIR__ . '/../includes/db_connection.php';

echo "Intentando vaciar la tabla mensajes_whatsapp..." . PHP_EOL;

if ($conn->query("TRUNCATE TABLE mensajes_whatsapp")) {
    echo "¡Éxito! La tabla mensajes_whatsapp ha sido vaciada completamente." . PHP_EOL;
} else {
    echo "Error al vaciar la tabla: " . $conn->error . PHP_EOL;
    // Intentar con DELETE si TRUNCATE falla por restricciones de clave foránea
    if ($conn->query("DELETE FROM mensajes_whatsapp")) {
        echo "¡Éxito! Se eliminaron todos los registros usando DELETE." . PHP_EOL;
    } else {
        echo "Error alternativo con DELETE: " . $conn->error . PHP_EOL;
    }
}
?>
