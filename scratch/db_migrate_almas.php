<?php
require_once __DIR__ . '/../includes/db_connection.php';

try {
    // Verificar columna whatsapp
    $check_wa = $conn->query("SHOW COLUMNS FROM `ALMAS` LIKE 'whatsapp'");
    if ($check_wa->num_rows === 0) {
        $conn->query("ALTER TABLE `ALMAS` ADD COLUMN `whatsapp` TINYINT(1) DEFAULT 0 AFTER `telefono`");
        echo "Columna 'whatsapp' agregada con éxito.<br>";
    } else {
        echo "La columna 'whatsapp' ya existe.<br>";
    }

    // Verificar columna propio
    $check_propio = $conn->query("SHOW COLUMNS FROM `ALMAS` LIKE 'propio'");
    if ($check_propio->num_rows === 0) {
        $conn->query("ALTER TABLE `ALMAS` ADD COLUMN `propio` TINYINT(1) DEFAULT 0 AFTER `whatsapp`");
        echo "Columna 'propio' agregada con éxito.<br>";
    } else {
        echo "La columna 'propio' ya existe.<br>";
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
