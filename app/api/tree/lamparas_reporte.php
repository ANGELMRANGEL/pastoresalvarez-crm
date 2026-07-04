<?php
ini_set('session.cookie_path', '/');
session_start();

if (empty($_SESSION['user_rol']) && !empty($_SESSION['role'])) {
    $_SESSION['user_rol'] = $_SESSION['role'];
}
if (in_array($_SESSION['user_rol'], ['Coordinador Territorial', 'Coordinador Reforma', 'Coordinador Reforma Kids'])) {
    $_SESSION['user_rol'] = 'Mayordomo';
}
if (empty($_SESSION['user_id']) && !empty($_SESSION['userid'])) {
    $_SESSION['user_id'] = $_SESSION['userid'];
}
if (empty($_SESSION['user_cedula']) && !empty($_SESSION['cedula'])) {
    $_SESSION['user_cedula'] = $_SESSION['cedula'];
}

require_once '../../../includes/db_connection.php';

header('Content-Type: application/json');
ini_set('display_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_error.log');

if ($conn->connect_error) {
    error_log("DB Connection Error: " . $conn->connect_error);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error interno del servidor [Code: DBConnect]']);
    exit;
}

if (!isset($_SESSION['user_rol'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'No autorizado.']);
    exit;
}

$action = $_GET['action'] ?? '';
$user_rol = $_SESSION['user_rol'];
$user_cedula = $_SESSION['user_cedula'] ?? '';
$user_id = $_SESSION['user_id'] ?? '';

$isPastor = in_array($user_rol, ['Pastor', 'Pastora', 'Admin']);
$isMayordomo = ($user_rol === 'Mayordomo');

try {
    if ($action === 'get_territories') {
        if (!$isPastor) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Acceso denegado.']);
            exit;
        }

        // Obtener territorios con contadores de lámparas
        $sql = "
            SELECT 
                t.id_territorio, 
                t.territorio AS nombre_territorio,
                COALESCE(SUM(CASE WHEN l.id IS NOT NULL THEN 1 ELSE 0 END), 0) AS total,
                COALESCE(SUM(CASE WHEN l.id IS NOT NULL AND le.status_color = 'green' THEN 1 ELSE 0 END), 0) AS green,
                COALESCE(SUM(CASE WHEN l.id IS NOT NULL AND le.status_color = 'yellow' THEN 1 ELSE 0 END), 0) AS yellow,
                COALESCE(SUM(CASE WHEN l.id IS NOT NULL AND (le.status_color = 'red' OR le.status_color IS NULL) THEN 1 ELSE 0 END), 0) AS red
            FROM TERRITORIOS t
            LEFT JOIN LAMPARAS l ON t.id_territorio = l.territorio_id
            LEFT JOIN (
                SELECT 
                    lampara_id, 
                    CASE 
                        WHEN MAX(fecha) IS NULL THEN 'red'
                        WHEN DATEDIFF(CURRENT_DATE, MAX(fecha)) <= 15 THEN 'green'
                        WHEN DATEDIFF(CURRENT_DATE, MAX(fecha)) <= 29 THEN 'yellow'
                        ELSE 'red'
                    END AS status_color
                FROM LAMPARAS_ENCENDIDOS
                GROUP BY lampara_id
            ) le ON l.id = le.lampara_id
            GROUP BY t.id_territorio, t.territorio
            ORDER BY t.territorio ASC
        ";

        $result = $conn->query($sql);
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = [
                'id_territorio' => (int)$row['id_territorio'],
                'nombre' => $row['nombre_territorio'],
                'subtext' => 'Territorio',
                'counts' => [
                    'green' => (int)$row['green'],
                    'yellow' => (int)$row['yellow'],
                    'red' => (int)$row['red'],
                    'total' => (int)$row['total']
                ]
            ];
        }

        echo json_encode(['success' => true, 'data' => $data]);
        exit;
    } 
    
    elseif ($action === 'get_lamps') {
        $territorio_id = 0;

        if ($isMayordomo) {
            // Auto-detectar territorio del Mayordomo
            $stmt = $conn->prepare("SELECT id_territorio FROM TERRITORIOS WHERE mayordomo_id = ?");
            $stmt->bind_param("s", $user_cedula);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $territorio_id = (int)$row['id_territorio'];
            }
            $stmt->close();
        } else {
            $territorio_id = (int)($_GET['territorio_id'] ?? 0);
        }

        if ($territorio_id <= 0) {
            echo json_encode(['success' => true, 'data' => []]);
            exit;
        }

        // Obtener lámparas
        $stmt = $conn->prepare("
            SELECT 
                l.id, 
                l.apellido_familia, 
                l.representante_nombre, 
                l.representante_telefono,
                l.latitud,
                l.longitud,
                l.es_familiar, 
                l.es_congregacional, 
                l.es_mayordomo,
                MAX(le.fecha) AS fecha_ultimo_encendido,
                COALESCE(
                    ROUND(
                        DATEDIFF(MAX(le.fecha), MIN(le.fecha)) / NULLIF(COUNT(le.id) - 1, 0),
                        1
                    ),
                    0
                ) AS promedio_dias,
                CASE 
                    WHEN MAX(le.fecha) IS NULL THEN 'red'
                    WHEN DATEDIFF(CURRENT_DATE, MAX(le.fecha)) <= 15 THEN 'green'
                    WHEN DATEDIFF(CURRENT_DATE, MAX(le.fecha)) <= 29 THEN 'yellow'
                    ELSE 'red'
                END AS dot_color
            FROM LAMPARAS l
            LEFT JOIN LAMPARAS_ENCENDIDOS le ON l.id = le.lampara_id
            WHERE l.territorio_id = ?
            GROUP BY l.id
            ORDER BY l.apellido_familia ASC, l.representante_nombre ASC
        ");
        $stmt->bind_param("i", $territorio_id);
        $stmt->execute();
        $result = $stmt->get_result();

        $data = [];
        while ($row = $result->fetch_assoc()) {
            $tipo = 'Familiar';
            if ((int)$row['es_congregacional'] === 1) {
                $tipo = 'Congregacional';
            } elseif ((int)$row['es_mayordomo'] === 1) {
                $tipo = 'Territorial';
            }

            if ($tipo === 'Familiar') {
                $apellido = !empty($row['apellido_familia']) ? $row['apellido_familia'] : $row['representante_nombre'];
                $nombre = "Familia " . $apellido;
            } else {
                $nombre = $tipo . " - " . $row['representante_nombre'];
            }

            $ultimo_encendido = $row['fecha_ultimo_encendido'];
            $subtext = $ultimo_encendido ? "Encendido: " . date("d/m/Y", strtotime($ultimo_encendido)) : "Nunca encendida";

            $data[] = [
                'id' => (int)$row['id'],
                'nombre' => $nombre,
                'representante_nombre' => $row['representante_nombre'],
                'representante_telefono' => $row['representante_telefono'],
                'apellido_familia' => $row['apellido_familia'],
                'latitud' => $row['latitud'],
                'longitud' => $row['longitud'],
                'subtext' => $subtext,
                'fecha_ultimo_encendido' => $row['fecha_ultimo_encendido'],
                'promedio_dias' => (float)$row['promedio_dias'],
                'dot_color' => $row['dot_color']
            ];
        }
        $stmt->close();

        echo json_encode(['success' => true, 'data' => $data]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Acción no permitida.']);
} catch (Exception $e) {
    error_log("Error in lamparas_reporte.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error interno de servidor.']);
}
?>
