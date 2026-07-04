<?php
require_once '../../includes/auth_check.php';
header('Content-Type: application/json');

// Solo permitir acceso a usuarios con rol 'Admin' o 'Pastor'
if ($_SESSION['role'] !== 'Admin' && $_SESSION['role'] !== 'Pastor') {
    echo json_encode(['success' => false, 'message' => 'Acceso no autorizado.']);
    exit;
}

require_once '../../includes/db_connection.php';

$data = json_decode(file_get_contents("php://input"));

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'No se recibieron datos.']);
    exit;
}

// Asignación y limpieza de variables
$mode = $data->mode ?? 'add';
$cedula = filter_var($data->cedula ?? '', FILTER_SANITIZE_NUMBER_INT);
$nombre = trim($data->nombre_completo ?? '');
$telefono = trim($data->telefono ?? '');
$sexo = in_array($data->sexo, ['M', 'F']) ? $data->sexo : 'M';
// $activo = (int)($data->activo ?? 1); // <-- ELIMINADO
$hacedor = (int)($data->hacedor ?? 0);
$acompanante = (int)($data->acompanante ?? 0);
$mentor = (int)($data->mentor ?? 0);

if (empty($cedula) || empty($nombre)) {
    echo json_encode(['success' => false, 'message' => 'La Cédula y el Nombre Completo son obligatorios.']);
    exit;
}

// Split nombre_completo into nombre and apellido for ALMAS
$name_parts = explode(' ', $nombre, 2);
$nombre_alma = $name_parts[0];
$apellido_alma = isset($name_parts[1]) ? $name_parts[1] : '';

// --- UPSERT ALMAS table first ---
$stmt_check_alma = $conn->prepare("SELECT alma_id FROM ALMAS WHERE cedula = ?");
$stmt_check_alma->bind_param("s", $cedula);
$stmt_check_alma->execute();
$result_check_alma = $stmt_check_alma->get_result();

if ($result_check_alma->num_rows > 0) {
    $stmt_update_alma = $conn->prepare("UPDATE ALMAS SET nombre = ?, apellido = ?, telefono = ?, sexo = ? WHERE cedula = ?");
    $stmt_update_alma->bind_param("sssss", $nombre_alma, $apellido_alma, $telefono, $sexo, $cedula);
    $stmt_update_alma->execute();
    $stmt_update_alma->close();
} else {
    $stmt_insert_alma = $conn->prepare("INSERT INTO ALMAS (cedula, nombre, apellido, telefono, sexo) VALUES (?, ?, ?, ?, ?)");
    $stmt_insert_alma->bind_param("sssss", $cedula, $nombre_alma, $apellido_alma, $telefono, $sexo);
    $stmt_insert_alma->execute();
    $stmt_insert_alma->close();
}
$stmt_check_alma->close();

try {
    if ($mode === 'add') {
        // --- MODO CREAR ---
        // MODIFICADO: Se quitó 'activo' del INSERT
        $sql = "INSERT INTO OBREROS 
                    (cedula, hacedor, acompanante, mentor) 
                VALUES 
                    (?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Error al preparar la consulta: " . $conn->error);
        }
        
        $stmt->bind_param('iiii', 
            $cedula, 
            $hacedor, 
            $acompanante, 
            $mentor
            // $activo // <-- ELIMINADO
        );
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Obrero creado exitosamente.']);
        } else {
            throw new Exception("Error al crear: " . $stmt->error);
        }
        
    } elseif ($mode === 'edit') {
        // --- MODO EDITAR ---
        $cedula_original = filter_var($data->cedula_original ?? $cedula, FILTER_SANITIZE_NUMBER_INT);

        // MODIFICADO: Se quitó 'activo = ?' del UPDATE
        $sql = "UPDATE OBREROS SET 
                    cedula = ?, 
                    hacedor = ?, 
                    acompanante = ?, 
                    mentor = ? 
                WHERE 
                    cedula = ?";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Error al preparar la consulta: " . $conn->error);
        }

        $stmt->bind_param('iiiii', 
            $cedula, 
            $hacedor, 
            $acompanante, 
            $mentor,
            // $activo, // <-- ELIMINADO
            $cedula_original // Cédula original para el WHERE
        );
        
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => 'Obrero actualizado exitosamente.']);
            } else {
                echo json_encode(['success' => true, 'message' => 'No se realizaron cambios.']);
            }
        } else {
            throw new Exception("Error al actualizar: " . $stmt->error);
        }
    }

    $stmt->close();
    
} catch (Exception $e) {
    // ... [Manejo de errores existente] ...
    if ($conn->errno == 1062) { 
        echo json_encode(['success' => false, 'message' => 'Error: La cédula ' . $cedula . ' ya existe.']);
    } else {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

$conn->close();
?>