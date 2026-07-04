<?php
require_once __DIR__ . '/../includes/db_connection.php';
$res = $conn->query("SELECT id, nombre_usuario, rol, rol_secundario, rol_terciario, pin FROM USUARIOS WHERE rol LIKE '%Reforma%' OR rol_secundario LIKE '%Reforma%' OR rol_terciario LIKE '%Reforma%'");
while ($row = $res->fetch_assoc()) {
    print_r($row);
}
