<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

// --- Función de Búsqueda (GET) ---
function handleGetRequest($conn) {
    $query = $_GET['q'] ?? '';
    if (strlen($query) < 3) {
        echo json_encode(['status' => 'success', 'results' => []]);
        return;
    }

    $search_term = "%{$query}%";
    // Busca almas que NO estén ya en la tabla de servidores
    $sql = "
        SELECT 
            a.alma_id, 
            a.cedula, 
            CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) AS nombre_completo 
        FROM 
            ALMAS a
        LEFT JOIN 
            SERVIDORES s ON a.alma_id = s.alma_id
        WHERE 
            s.alma_id IS NULL 
            AND (a.cedula LIKE ? OR CONCAT(a.nombre, ' ', a.apellido) LIKE ?)
        LIMIT 10;
    ";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Error al preparar la búsqueda: " . $conn->error);
    }
    $stmt->bind_param("ss", $search_term, $search_term);
    $stmt->execute();
    $result = $stmt->get_result();
    $results = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    echo json_encode(['status' => 'success', 'results' => $results]);
}

// --- Función de Creación (POST) ---
function handlePostRequest($conn) {
    $alma_id = $_POST['alma_id'] ?? null;
    if (!$alma_id) {
        throw new Exception("Debe seleccionar un Alma.");
    }

    // 1. Verificar si el servidor ya existe
    $stmt_check = $conn->prepare("SELECT id FROM SERVIDORES WHERE alma_id = ?");
    $stmt_check->bind_param("i", $alma_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    if ($result_check->num_rows > 0) {
        throw new Exception("Esta persona ya está registrada como servidor.");
    }
    $stmt_check->close();

    // 2. Función auxiliar para buscar IDs de los dropdowns
    function getLookupId($conn, $table, $column, $value) {
        if (empty(trim($value))) {
            return null;
        }
        $sql = "SELECT id FROM `$table` WHERE `$column` = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Error preparando búsqueda de ID: " . $conn->error);
        }
        $stmt->bind_param("s", $value);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $stmt->close();
            return $row['id'];
        }
        $stmt->close();
        return null; 
    }

    // 3. Obtener los IDs de todos los campos
    $fijo_id = getLookupId($conn, 'AREAS_SERVICIO', 'area_servicio', $_POST['fijo'] ?? null);
    $rol_fijo_id = getLookupId($conn, 'ROLES_SERVIDOR', 'rol_servidor', $_POST['rol_fijo'] ?? null);
    
    $flotante1_id = getLookupId($conn, 'AREAS_SERVICIO', 'area_servicio', $_POST['flotante1'] ?? null);
    $rol_flotante1_id = getLookupId($conn, 'ROLES_SERVIDOR', 'rol_servidor', $_POST['rol_flotante1'] ?? null);

    $flotante2_id = getLookupId($conn, 'AREAS_SERVICIO', 'area_servicio', $_POST['flotante2'] ?? null);
    $rol_flotante2_id = getLookupId($conn, 'ROLES_SERVIDOR', 'rol_servidor', $_POST['rol_flotante2'] ?? null);

    $flotante3_id = getLookupId($conn, 'AREAS_SERVICIO', 'area_servicio', $_POST['flotante3'] ?? null);
    $rol_flotante3_id = getLookupId($conn, 'ROLES_SERVIDOR', 'rol_servidor', $_POST['rol_flotante3'] ?? null);

    // 4. Ejecutar el INSERT
    $sql_insert = "
        INSERT INTO SERVIDORES (
            alma_id, 
            fijo, rol_fijo_id,
            flotante1, rol_flotante1_id,
            flotante2, rol_flotante2_id,
            flotante3, rol_flotante3_id
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?);
    ";
    
    $stmt_insert = $conn->prepare($sql_insert);
    if (!$stmt_insert) {
        throw new Exception("Error al preparar la inserción: " . $conn->error);
    }

    $stmt_insert->bind_param("iiiiiiiii", 
        $alma_id, 
        $fijo_id, $rol_fijo_id,
        $flotante1_id, $rol_flotante1_id,
        $flotante2_id, $rol_flotante2_id,
        $flotante3_id, $rol_flotante3_id
    );

    if ($stmt_insert->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Servidor añadido con éxito.']);
    } else {
        throw new Exception("Error al guardar el registro: " . $stmt_insert->error);
    }
    $stmt_insert->close();
}

// --- Función de Eliminación (DELETE) ---
function handleDeleteRequest($conn) {
    $id = $_GET['id'] ?? null;

    if (!$id) {
        throw new Exception("ID de servidor no proporcionado.");
    }

    // Elimina de la tabla SERVIDORES (la persona sigue existiendo en ALMAS)
    $sql = "DELETE FROM SERVIDORES WHERE id = ?";
    $stmt = $conn->prepare($sql);
    
    if (!$stmt) {
        throw new Exception("Error al preparar la eliminación: " . $conn->error);
    }

    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Servidor eliminado correctamente.']);
    } else {
        throw new Exception("Error al eliminar el registro: " . $stmt->error);
    }
    $stmt->close();
}

// --- Enrutador Principal ---
try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        handleGetRequest($conn);
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        handlePostRequest($conn);
    } elseif ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        handleDeleteRequest($conn);
    } else {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Método no permitido.']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error inesperado: ' . $e->getMessage()]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>