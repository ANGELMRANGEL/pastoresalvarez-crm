<?php
// Usar ruta absoluta para evitar errores de inclusión desde consola
$db_path = '/Volumes/MacMiniDock/Webs/pastoresalvarez.com/includes/db_connection.php';
require_once $db_path;

echo "--- Análisis de Coincidencias ---\n";

// 1. Ver qué hay en FAMILIAS
$res_f = $conn->query("SELECT id, representante_nombre, representante_cedula, es_mayordomo FROM FAMILIAS");
echo "Tabla FAMILIAS:\n";
while($f = $res_f->fetch_assoc()) {
    echo "ID: {$f['id']} | Nombre: {$f['representante_nombre']} | Cedula: [{$f['representante_cedula']}] | Es Mayordomo: {$f['es_mayordomo']}\n";
}

// 2. Ver qué hay en USUARIOS con rol Mayordomo
$res_u = $conn->query("SELECT cedula, nombre_usuario, rol, rol_secundario FROM USUARIOS WHERE rol LIKE '%Mayordomo%' OR rol_secundario LIKE '%Mayordomo%'");
echo "Tabla USUARIOS (Mayordomos):\n";
while($u = $res_u->fetch_assoc()) {
    echo "Usuario: {$u['nombre_usuario']} | Cedula: [{$u['cedula']}] | Rol: {$u['rol']} | Rol Sec: {$u['rol_secundario']}\n";
}

// 3. Ver por qué no coinciden (comparación de strings)
echo "Comparación Directa:\n";
$res_f->data_seek(0);
while($f = $res_f->fetch_assoc()) {
    $res_u->data_seek(0);
    while($u = $res_u->fetch_assoc()) {
        if (trim($f['representante_cedula']) == trim($u['cedula'])) {
            echo "¡COINCIDENCIA ENCONTRADA! Cedula: {$f['representante_cedula']}. Aplicando UPDATE manual... ";
            $conn->query("UPDATE FAMILIAS SET es_mayordomo = 1 WHERE id = " . $f['id']);
            echo "OK.\n";
        }
    }
}
?>
