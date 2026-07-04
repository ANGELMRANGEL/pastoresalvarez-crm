<?php
require_once '/Volumes/MacMiniDock/Webs/pastoresalvarez.com/includes/db_connection.php';

// Asegurar que created_at tenga valor por defecto para que aparezcan arriba los nuevos
$sql = "ALTER TABLE mensajes_whatsapp MODIFY created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP";
$conn->query($sql);

// Actualizar cualquier nulo actual
$conn->query("UPDATE mensajes_whatsapp SET created_at = NOW() WHERE created_at IS NULL");

echo "Columna created_at ajustada.";
?>
