<?php
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
session_start();
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';

if ($conn->connect_error) {
    http_response_code(500);
    die(json_encode(["error" => "Error de conexión: " . $conn->connect_error]));
}

$output = [];

try {
    
    $sql_obreros = "SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo, A.telefono, A.sexo as Sexo, A.sector as Sector, A.fecha_nacimiento 
                    FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula 
                    WHERE O.hacedor = 1 AND O.activo = 1";
    $result_obreros = $conn->query($sql_obreros);

    if ($result_obreros->num_rows > 0) {
        while ($obrero = $result_obreros->fetch_assoc()) {
            $edad = '';
            if (!empty($obrero['fecha_nacimiento']) && $obrero['fecha_nacimiento'] !== '0000-00-00') {
                $birthDate = new DateTime($obrero['fecha_nacimiento']);
                $today = new DateTime();
                $edad = $today->diff($birthDate)->y;
            }

            $obrero_data = [
                'cedula' => $obrero['cedula'],
                'nombre_completo' => $obrero['nombre_completo'],
                'telefono' => $obrero['telefono'],
                'Sexo' => $obrero['Sexo'],
                'Sector' => $obrero['Sector'],
                'Edad' => $edad,
                'dots' => [
                    'green' => 0,
                    'yellow' => 0,
                    'orange' => 0,
                    'blue' => 0,
                    'red' => 0
                ]
            ];

            // CORRECCIÓN: El nombre de la tabla ahora es ETAPA_ALCANCE
            $sql_almas_count = "
                SELECT
                    EA.estatus_alcance_id,
                    COUNT(EA.alma_id) as count
                FROM
                    ETAPA_ALCANCE EA 
                WHERE
                    EA.cedula_hacedor = ?
                GROUP BY
                    EA.estatus_alcance_id
            ";
            $stmt_almas_count = $conn->prepare($sql_almas_count);
            $stmt_almas_count->bind_param("i", $obrero['cedula']);
            $stmt_almas_count->execute();
            $result_almas_count = $stmt_almas_count->get_result();

            while ($row = $result_almas_count->fetch_assoc()) {
                switch ($row['estatus_alcance_id']) {
                    case 4: $obrero_data['dots']['green'] += $row['count']; break;
                    case 3: $obrero_data['dots']['yellow'] += $row['count']; break;
                    case 2: $obrero_data['dots']['orange'] += $row['count']; break;
                    case 1: $obrero_data['dots']['blue'] += $row['count']; break;
                    case 5: $obrero_data['dots']['red'] += $row['count']; break;
                }
            }
            $stmt_almas_count->close();
            $output[] = $obrero_data;
        }
    }

} catch (Exception $e) {
    http_response_code(500);
    error_log("Error in get_hacedores_activos.php: " . $e->getMessage());
    echo json_encode(["error" => "Error interno del servidor: " . $e->getMessage()]);
    $conn->close();
    exit();
}

echo json_encode($output);
$conn->close();
?>