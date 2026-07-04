<?php
require_once 'includes/db_connection.php';

echo "<h2>Migración de Base de Datos - Integración FCM</h2>";

try {
    // Verificar si la columna ya existe
    $check = $conn->query("SHOW COLUMNS FROM OBREROS LIKE 'fcm_token'");
    if ($check->num_rows == 0) {
        $sql = "ALTER TABLE OBREROS ADD COLUMN fcm_token VARCHAR(255) DEFAULT NULL";
        if ($conn->query($sql)) {
            echo "<p style='color:green;'>✅ Columna 'fcm_token' añadida exitosamente a la tabla OBREROS.</p>";
        } else {
            throw new Exception($conn->error);
        }
    } else {
        echo "<p style='color:blue;'>ℹ️ La columna 'fcm_token' ya existe en la tabla OBREROS.</p>";
    }
} catch (Exception $e) {
    echo "<p style='color:red;'>❌ Error en la migración: " . $e->getMessage() . "</p>";
}

echo "<p>Puedes borrar este archivo después de ejecutarlo por seguridad.</p>";
$conn->close();
?>
