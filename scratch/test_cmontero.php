<?php
require_once '../includes/db_connection.php';

header('Content-Type: text/plain');

echo "--- DIAGNÓSTICO USUARIO CMontero ---\n\n";

// 1. Buscar en USUARIOS
echo "Buscando en tabla USUARIOS:\n";
$stmt = $conn->prepare("SELECT * FROM USUARIOS WHERE LOWER(nombre_usuario) LIKE LOWER(?) OR cedula = ?");
$search = '%CMontero%';
$cedula_search = is_numeric('CMontero') ? (int)'CMontero' : 0;
$stmt->bind_param("si", $search, $cedula_search);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        echo "ID: " . $row['id'] . "\n";
        echo "Usuario: " . $row['nombre_usuario'] . "\n";
        echo "Cédula: " . $row['cedula'] . "\n";
        echo "PIN en BD: " . $row['pin'] . "\n";
        echo "Rol: " . $row['rol'] . "\n";
        echo "Rol Secundario: " . $row['rol_secundario'] . "\n";
        echo "Rol Terciario: " . $row['rol_terciario'] . "\n";
        echo "¿PIN coincide con 310777?: " . ($row['pin'] === '310777' ? 'SÍ' : 'NO') . "\n";
        echo "---------------------------\n";
    }
} else {
    echo "No se encontró ningún usuario con ese nombre en la tabla USUARIOS.\n\n";
}
$stmt->close();

// 2. Buscar en OBREROS y ALMAS
echo "Buscando en tablas OBREROS / ALMAS:\n";
$stmt2 = $conn->prepare("SELECT O.cedula, O.pin, O.hacedor, O.Activo, A.nombre, A.apellido 
                        FROM OBREROS O 
                        JOIN ALMAS A ON O.cedula = A.cedula 
                        WHERE LOWER(A.nombre) LIKE LOWER(?) OR LOWER(A.apellido) LIKE LOWER(?)");
$name_search = '%CMontero%';
$stmt2->bind_param("ss", $name_search, $name_search);
$stmt2->execute();
$res2 = $stmt2->get_result();

if ($res2->num_rows > 0) {
    while ($row2 = $res2->fetch_assoc()) {
        echo "Cédula: " . $row2['cedula'] . "\n";
        echo "Nombre: " . $row2['nombre'] . " " . $row2['apellido'] . "\n";
        echo "PIN en BD: " . $row2['pin'] . "\n";
        echo "Activo: " . ($row2['Activo'] == 1 ? 'Sí' : 'No') . "\n";
        echo "Hacedor: " . ($row2['hacedor'] == 1 ? 'Sí' : 'No') . "\n";
        echo "¿PIN coincide con 310777?: " . ($row2['pin'] === '310777' ? 'SÍ' : 'NO') . "\n";
        echo "---------------------------\n";
    }
} else {
    echo "No se encontró ningún obrero con ese nombre o apellido.\n\n";
}
$stmt2->close();

$conn->close();
