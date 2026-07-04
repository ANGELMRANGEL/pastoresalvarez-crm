<?php
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';

$response = [
    'success' => true,
    'vias_llegada' => [],
    'rangos_edad' => [],
    'obreros' => [],
    'redes' => [],
    'telefono_coordinador' => ''
];

// Obtener Vías de Llegada
$sql_vias = "SELECT nombre FROM VIA_LLEGADA_ALCANCE ORDER BY FIELD(nombre, 'En persona (Dx1)', 'Recinto', 'Atalaya x1 (Ax1)', 'Lampara', 'Misión 70 (M70)', 'Familia ganando Familias (FgF)', 'Redes Sociales', 'Toma Evangelística', '¡Ven y Ve!', 'Reforma', 'Otros')";
$result_vias = $conn->query($sql_vias);
if ($result_vias) {
    while($row = $result_vias->fetch_assoc()) {
        $response['vias_llegada'][] = $row['nombre'];
    }
}

// Obtener Rangos de Edad
$sql_rangos = "SELECT id, rango FROM RANGO_EDAD ORDER BY id";
$result_rangos = $conn->query($sql_rangos);
if ($result_rangos) {
    while($row = $result_rangos->fetch_assoc()) {
        $response['rangos_edad'][] = $row;
    }
}

// Obtener Obreros (para Alcance)
$sql_obreros = "SELECT o.cedula, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), ' ', SUBSTRING_INDEX(a.apellido, ' ', 1)) AS nombre_completo 
                FROM OBREROS o 
                JOIN ALMAS a ON o.cedula = a.cedula WHERE o.activo = 1 AND o.hacedor = 1 ORDER BY nombre_completo";
$result_obreros = $conn->query($sql_obreros);
if ($result_obreros) {
    while($row = $result_obreros->fetch_assoc()) {
        $response['obreros'][] = $row;
    }
}

// Obtener Redes (para PIR)
$sql_redes = "SELECT id, red FROM REDES ORDER BY red";
$result_redes = $conn->query($sql_redes);
if ($result_redes) {
    while($row = $result_redes->fetch_assoc()) {
        $response['redes'][] = $row;
    }
}

// Obtener teléfono del Coordinador
$sql_coord = "SELECT a.telefono 
              FROM USUARIOS u 
              JOIN ALMAS a ON u.cedula = a.cedula 
              WHERE u.rol = 'Coordinador Toma de Datos' 
                 OR u.rol_secundario = 'Coordinador Toma de Datos' 
                 OR u.rol_terciario = 'Coordinador Toma de Datos' 
                 OR u.rol = 'Coordinador Territorial'
                 OR u.rol_secundario = 'Coordinador Territorial'
                 OR u.rol_terciario = 'Coordinador Territorial'
              LIMIT 1";
$result_coord = $conn->query($sql_coord);
if ($result_coord && $result_coord->num_rows > 0) {
    $row_coord = $result_coord->fetch_assoc();
    $response['telefono_coordinador'] = $row_coord['telefono'];
}

$conn->close();
echo json_encode($response);
