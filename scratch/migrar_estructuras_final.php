<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

$conn = new mysqli('localhost', 'xmylirlopk_sv', 'Jesucristo8812$$$', 'xmylirlopk_sv', 8889, '/Applications/MAMP/tmp/mysql/mysql.sock');
if ($conn->connect_error) {
    die("Conexión fallida: " . $conn->connect_error);
}

echo "--- INICIANDO MIGRACIÓN Y NORMALIZACIÓN DE TABLAS (LOCALHOST + SOCKET) ---\n\n";

try {
    // Desactivar temporalmente revisión de llaves foráneas
    $conn->query("SET FOREIGN_KEY_CHECKS = 0");
    echo "✔ Desactivada revisión de llaves foráneas.\n";

    // 1. Limpieza de datos no numéricos
    $cleanups = [
        "USUARIOS" => "UPDATE USUARIOS SET cedula = NULL WHERE cedula IS NOT NULL AND (cedula = '' OR cedula REGEXP '[^0-9]')",
        "user_notifications" => "UPDATE user_notifications SET cedula = 0 WHERE cedula IS NOT NULL AND (cedula = '' OR cedula REGEXP '[^0-9]')",
        "push_subscriptions" => "UPDATE push_subscriptions SET cedula = 0 WHERE cedula IS NOT NULL AND (cedula = '' OR cedula REGEXP '[^0-9]')",
        "CORE_NOTIFICATION_LOGS" => "UPDATE CORE_NOTIFICATION_LOGS SET user_cedula = NULL WHERE user_cedula IS NOT NULL AND (user_cedula = '' OR user_cedula REGEXP '[^0-9]')",
        "LAMPARAS" => "UPDATE LAMPARAS SET cedula_mayordomo = NULL WHERE cedula_mayordomo IS NOT NULL AND (cedula_mayordomo = '' OR cedula_mayordomo REGEXP '[^0-9]')",
        "TOMADEDATOS" => "UPDATE TOMADEDATOS SET hacedor_cedula = NULL WHERE hacedor_cedula IS NOT NULL AND (hacedor_cedula = '' OR hacedor_cedula REGEXP '[^0-9]')",
        "OFRENDAS" => "UPDATE OFRENDAS SET cedula_de_identidad = NULL WHERE cedula_de_identidad IS NOT NULL AND (cedula_de_identidad = '' OR cedula_de_identidad REGEXP '[^0-9]')"
    ];

    foreach ($cleanups as $table => $sql) {
        if ($conn->query($sql)) {
            echo "✔ Datos limpiados en tabla $table.\n";
        }
    }

    // 2. Normalización de columnas a INT(11)
    $alters = [
        "USUARIOS" => "ALTER TABLE USUARIOS MODIFY COLUMN cedula INT(11) DEFAULT NULL",
        "user_notifications" => "ALTER TABLE user_notifications MODIFY COLUMN cedula INT(11) NOT NULL",
        "push_subscriptions" => "ALTER TABLE push_subscriptions MODIFY COLUMN cedula INT(11) NOT NULL",
        "CORE_NOTIFICATION_LOGS" => "ALTER TABLE CORE_NOTIFICATION_LOGS MODIFY COLUMN user_cedula INT(11) DEFAULT NULL",
        "LAMPARAS" => "ALTER TABLE LAMPARAS MODIFY COLUMN cedula_mayordomo INT(11) DEFAULT NULL",
        "TOMADEDATOS" => "ALTER TABLE TOMADEDATOS MODIFY COLUMN hacedor_cedula INT(11) DEFAULT NULL",
        "OFRENDAS" => "ALTER TABLE OFRENDAS MODIFY COLUMN cedula_de_identidad INT(11) DEFAULT NULL"
    ];

    foreach ($alters as $table => $sql) {
        if ($conn->query($sql)) {
            echo "✔ Columna de cédula alterada a INT(11) en tabla $table.\n";
        }
    }

    // 3. Eliminar index y columnas de enlaces en la tabla OBREROS
    echo "Chequeando si existe el índice idx_obreros_enlaces...\n";
    $indices = $conn->query("SHOW INDEX FROM OBREROS WHERE Key_name = 'idx_obreros_enlaces'");
    if ($indices->num_rows > 0) {
        $conn->query("ALTER TABLE OBREROS DROP KEY idx_obreros_enlaces");
        echo "✔ Eliminado índice idx_obreros_enlaces de la tabla OBREROS.\n";
    }

    $obreros_cols = $conn->query("SHOW COLUMNS FROM OBREROS LIKE 'enlace_alcance_id'");
    if ($obreros_cols->num_rows > 0) {
        $conn->query("ALTER TABLE OBREROS DROP COLUMN enlace_alcance_id, DROP COLUMN enlace_acompanamiento_id, DROP COLUMN enlace_formacion_id");
        echo "✔ Eliminadas columnas redundantes de enlaces en la tabla OBREROS.\n";
    } else {
        echo "ℹ Las columnas de enlaces ya no existen en la tabla OBREROS.\n";
    }

    // Reactivar llaves foráneas
    $conn->query("SET FOREIGN_KEY_CHECKS = 1");
    echo "✔ Reactivada revisión de llaves foráneas.\n";
    echo "\n--- MIGRACIÓN DE ESTRUCTURAS COMPLETADA CON ÉXITO ---\n";

} catch (Exception $e) {
    $conn->query("SET FOREIGN_KEY_CHECKS = 1");
    echo "\n❌ ERROR DURANTE LA MIGRACIÓN: " . $e->getMessage() . "\n";
}
$conn->close();
