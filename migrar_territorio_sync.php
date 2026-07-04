<?php
require_once 'includes/db_connection.php';

echo "<h2>Migración de Base de Datos - Sincronización de Territorios en Etapas</h2>";

$tables = [
    'ETAPA_ALCANCE' => 'cedula_hacedor',
    'ETAPA_ACOMPANAMIENTO' => 'cedula_acompanante',
    'ETAPA_FORMACION' => 'cedula_mentor'
];

try {
    foreach ($tables as $table => $obrero_col) {
        echo "<h3>Procesando tabla: $table</h3>";
        
        // 1. Verificar si la columna ya existe en la tabla correspondiente
        $check = $conn->query("SHOW COLUMNS FROM `$table` LIKE 'territorio_id'");
        if ($check->num_rows == 0) {
            $sql = "ALTER TABLE `$table` ADD COLUMN territorio_id INT NULL DEFAULT NULL";
            if ($conn->query($sql)) {
                echo "<p style='color:green;'>✅ Columna 'territorio_id' añadida exitosamente a la tabla $table.</p>";
            } else {
                throw new Exception($conn->error);
            }
        } else {
            echo "<p style='color:blue;'>ℹ️ La columna 'territorio_id' ya existe en la tabla $table.</p>";
        }

        // 2. Realizar el backfill de datos para asignar el territorio_id correspondiente
        echo "<p>Ejecutando backfill de datos en $table...</p>";
        $backfill_sql = "
            UPDATE `$table` t
            JOIN ALMAS a ON t.alma_id = a.alma_id
            LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
            LEFT JOIN OBREROS assigned_o ON t.`$obrero_col` = assigned_o.cedula
            SET t.territorio_id = COALESCE(self_o.territorio_id, assigned_o.territorio_id)
        ";

        if ($conn->query($backfill_sql)) {
            $affected = $conn->affected_rows;
            echo "<p style='color:green;'>✅ Backfill completado en $table. Registros actualizados: <strong>$affected</strong>.</p>";
        } else {
            throw new Exception($conn->error);
        }
    }
    echo "<h3 style='color:green;'>🎉 ¡Migración finalizada con éxito!</h3>";
} catch (Exception $e) {
    echo "<p style='color:red;'>❌ Error en la migración: " . $e->getMessage() . "</p>";
}

echo "<p>Puedes borrar este archivo después de ejecutarlo por seguridad.</p>";
$conn->close();
?>
