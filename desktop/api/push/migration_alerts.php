<?php
// desktop/api/push/migration_alerts.php
require_once __DIR__ . '/../../../includes/db_connection.php';

$sql = "ALTER TABLE AUTOMATIC_ALERTS_CONFIG 
        ADD COLUMN IF NOT EXISTS template_title VARCHAR(255) NULL,
        ADD COLUMN IF NOT EXISTS template_body TEXT NULL";

if ($conn->query($sql)) {
    echo "Migration successful: Columns added to AUTOMATIC_ALERTS_CONFIG\n";
    
    // Set default values for existing push alerts IF they are empty
    $conn->query("UPDATE AUTOMATIC_ALERTS_CONFIG SET 
        template_title = '🔴 Tienes Puntos Rojos', 
        template_body = 'Recuerda gestionar tus almas pendientes hace más de 30 días.' 
        WHERE name = 'Push Red Dots' AND template_title IS NULL");
        
    $conn->query("UPDATE AUTOMATIC_ALERTS_CONFIG SET 
        template_title = '🔵 Nueva Alma Asignada', 
        template_body = 'Se te ha asignado una nueva alma. ¡Inicia el acompañamiento hoy!' 
        WHERE name = 'Push Blue Dots' AND template_title IS NULL");
} else {
    echo "Migration failed: " . $conn->error . "\n";
}
?>
