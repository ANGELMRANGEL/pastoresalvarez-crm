<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

header('Content-Type: application/json');

// Validar que sean los campos esperados para evitar Inyección SQL en el nombre de columna
$allowed_columns = ['confirma', 'pago', 'referencia', 'asistio', 'bautizado'];
$column = $_POST['column'] ?? null;

if (!in_array($column, $allowed_columns)) {
    echo json_encode(['status' => 'error', 'message' => 'Operación no permitida en esta columna.']);
    exit;
}

$action = $_POST['action'] ?? null; // 'insert' o 'update'
$evento_id = (int)($_POST['evento_id'] ?? 0);
$alma_id = (int)($_POST['alma_id'] ?? 0);
$mentor_cedula = filter_var($_POST['mentor_cedula'], FILTER_SANITIZE_NUMBER_INT) ?: null;
$value = $_POST['value'] ?? null;

if (empty($action) || empty($evento_id) || empty($alma_id)) {
    echo json_encode(['status' => 'error', 'message' => 'Datos incompletos.']);
    exit;
}

$conn->begin_transaction();

try {
    if ($action === 'insert') {
        // --- ACCIÓN: INSERTAR (Promover de Candidato a Participante) ---
        
        // 1. Insertar en la tabla temporal ENCUENTRISTAS
        $sql_insert = "INSERT INTO ENCUENTRISTAS (encuentro_id, alma_id, cedula, $column) VALUES (?, ?, ?, ?)";
        $stmt_insert = $conn->prepare($sql_insert);
        if (!$stmt_insert) throw new Exception("Error al preparar INSERT: " . $conn->error);
        
        $stmt_insert->bind_param("iiis", $evento_id, $alma_id, $mentor_cedula, $value);
        if (!$stmt_insert->execute()) throw new Exception("Error al ejecutar INSERT: " . $stmt_insert->error);
        $stmt_insert->close();

        // 2. Actualizar estatus en la tabla de origen (Acompañamiento)
        // (Asumimos que 'Encuentrista' es el estatus correcto)
        $sql_update_acomp = "UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = 
            (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'Encuentrista' LIMIT 1) 
            WHERE alma_id = ? AND estatus_acompanamiento_id = 
            (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'Pre-encuentro' LIMIT 1)";
        
        $stmt_acomp = $conn->prepare($sql_update_acomp);
        if (!$stmt_acomp) throw new Exception("Error al preparar UPDATE Acomp: " . $conn->error);
        $stmt_acomp->bind_param("i", $alma_id);
        $stmt_acomp->execute();
        $stmt_acomp->close();

        // 3. Actualizar estatus en la tabla de origen (Formación)
        $sql_update_form = "UPDATE ETAPA_FORMACION SET repite_encuentro = 0 WHERE alma_id = ? AND repite_encuentro = 1";
        $stmt_form = $conn->prepare($sql_update_form);
        if (!$stmt_form) throw new Exception("Error al preparar UPDATE Form: " . $conn->error);
        $stmt_form->bind_param("i", $alma_id);
        $stmt_form->execute();
        $stmt_form->close();

    } elseif ($action === 'update') {
        // --- ACCIÓN: ACTUALIZAR (Ya es participante) ---
        
        $sql_update = "UPDATE ENCUENTRISTAS SET $column = ? WHERE alma_id = ? AND encuentro_id = ?";
        $stmt_update = $conn->prepare($sql_update);
        if (!$stmt_update) throw new Exception("Error al preparar UPDATE: " . $conn->error);
        
        $stmt_update->bind_param("sii", $value, $alma_id, $evento_id);
        if (!$stmt_update->execute()) throw new Exception("Error al ejecutar UPDATE: " . $stmt_update->error);
        $stmt_update->close();
    }

    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Guardado con éxito.']);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => 'Error en la transacción: ' . $e->getMessage()]);
}

$conn->close();
?>