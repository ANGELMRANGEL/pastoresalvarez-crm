<?php
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

// Validar que sean los campos esperados para evitar Inyección SQL en el nombre de columna
$allowed_columns = ['confirma', 'pago', 'referencia', 'asistio', 'bautizado'];
$column = $_POST['column'] ?? null;

if (!in_array($column, $allowed_columns)) {
    echo json_encode(['status' => 'error', 'message' => 'Operación no permitida en esta columna.']);
    exit;
}

$action = $_POST['action'] ?? null; // 'insert' o 'update'
$evento_id = (int) ($_POST['evento_id'] ?? 0);
$alma_id = (int) ($_POST['alma_id'] ?? 0);
$mentor_cedula = $_POST['mentor_cedula'] ?? null;
$value = $_POST['value'] ?? null;
if ($value === 'null' || $value === 'undefined' || $value === '' || $value === 'Vacío') {
    $value = null;
}

if (empty($action) || empty($evento_id) || empty($alma_id)) {
    echo json_encode(['status' => 'error', 'message' => 'Datos incompletos.']);
    exit;
}

$conn->begin_transaction();

try {
    if ($column === 'confirma' && ($value === null || $value === '' || $value == 0)) {
        // Obtener el estatus actual de acompañamiento y formación para decidir a cuál retornar
        $stmt_current = $conn->prepare("
            SELECT 
                ea.fecha_de_encuentro,
                ea.fecha_de_bautizo,
                LOWER(TRIM(esa.estatus)) AS estatus_acomp,
                LOWER(TRIM(esf.estatus)) AS estatus_form
            FROM ALMAS a
            LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
            LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
            LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
            LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
            WHERE a.alma_id = ?
        ");
        if ($stmt_current) {
            $stmt_current->bind_param("i", $alma_id);
            $stmt_current->execute();
            $current_info = $stmt_current->get_result()->fetch_assoc();
            $stmt_current->close();
        }

        if ($current_info) {
            // Reglas de acompañamiento
            if ($current_info['estatus_acomp'] === 'pre-encuentro') {
                $conn->query("UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE LOWER(estatus) = 'en acompañamiento' LIMIT 1) WHERE alma_id = $alma_id");
            } elseif ($current_info['estatus_acomp'] === 'repite encuentro') {
                $has_fecha_encuentro = !empty($current_info['fecha_de_encuentro']) && $current_info['fecha_de_encuentro'] !== '0000-00-00';
                $has_fecha_bautizo = !empty($current_info['fecha_de_bautizo']) && $current_info['fecha_de_bautizo'] !== '0000-00-00';
                
                if (!$has_fecha_encuentro) {
                    $conn->query("UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE LOWER(estatus) = 'en acompañamiento' LIMIT 1) WHERE alma_id = $alma_id");
                } elseif (!$has_fecha_bautizo) {
                    $conn->query("UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE LOWER(estatus) = 'encuentrista' LIMIT 1) WHERE alma_id = $alma_id");
                } else {
                    $conn->query("UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE LOWER(estatus) = 'bautizado' LIMIT 1) WHERE alma_id = $alma_id");
                }
            }

            // Reglas de formación
            if ($current_info['estatus_form'] === 'repite encuentro') {
                $conn->query("UPDATE ETAPA_FORMACION SET estatus_formacion_id = (SELECT id FROM ESTATUS_DE_FORMACION WHERE LOWER(estatus) = 'en formación' LIMIT 1) WHERE alma_id = $alma_id");
            }
        }

        // Si desconfirma (No o Pendiente), se elimina de encuentristas
        $sql_delete = "DELETE FROM ENCUENTRISTAS WHERE alma_id = ? AND encuentro_id = ?";
        $stmt_delete = $conn->prepare($sql_delete);
        if (!$stmt_delete)
            throw new Exception("Error al preparar DELETE: " . $conn->error);
        $stmt_delete->bind_param("ii", $alma_id, $evento_id);
        if (!$stmt_delete->execute())
            throw new Exception("Error al ejecutar DELETE: " . $stmt_delete->error);
        $stmt_delete->close();


    } else {
        if ($action === 'insert') {
            // Comprobar si ya existe
            $stmt_check = $conn->prepare("SELECT id FROM ENCUENTRISTAS WHERE encuentro_id = ? AND alma_id = ?");
            if (!$stmt_check)
                throw new Exception("Error al preparar SELECT check: " . $conn->error);
            $stmt_check->bind_param("ii", $evento_id, $alma_id);
            $stmt_check->execute();
            $existing = $stmt_check->get_result()->fetch_assoc();
            $stmt_check->close();

            if ($existing) {
                // Ya existe, simplemente actualizamos la columna
                $sql_update = "UPDATE ENCUENTRISTAS SET $column = ? WHERE id = ?";
                $stmt_update = $conn->prepare($sql_update);
                if (!$stmt_update)
                    throw new Exception("Error al preparar UPDATE fallback: " . $conn->error);
                $stmt_update->bind_param("si", $value, $existing['id']);
                if (!$stmt_update->execute())
                    throw new Exception("Error al ejecutar UPDATE fallback: " . $stmt_update->error);
                $stmt_update->close();
            } else {
                // No existe, insertamos normalmente
                $sql_insert = "INSERT INTO ENCUENTRISTAS (encuentro_id, alma_id, cedula, $column) VALUES (?, ?, ?, ?)";
                $stmt_insert = $conn->prepare($sql_insert);
                if (!$stmt_insert)
                    throw new Exception("Error al preparar INSERT: " . $conn->error);

                $stmt_insert->bind_param("iiss", $evento_id, $alma_id, $mentor_cedula, $value);
                if (!$stmt_insert->execute())
                    throw new Exception("Error al ejecutar INSERT: " . $stmt_insert->error);
                $stmt_insert->close();
            }


        } elseif ($action === 'update') {
            $sql_update = "UPDATE ENCUENTRISTAS SET $column = ? WHERE alma_id = ? AND encuentro_id = ?";
            $stmt_update = $conn->prepare($sql_update);
            if (!$stmt_update)
                throw new Exception("Error al preparar UPDATE: " . $conn->error);

            $stmt_update->bind_param("sii", $value, $alma_id, $evento_id);
            if (!$stmt_update->execute())
                throw new Exception("Error al ejecutar UPDATE: " . $stmt_update->error);
            $stmt_update->close();
        }
    }

    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Guardado con éxito.']);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => 'Error en la transacción: ' . $e->getMessage()]);
}

$conn->close();
?>