<?php
require_once __DIR__ . '/../includes/db_connection.php';

header('Content-Type: text/plain; charset=utf-8');

$referencia_id = 4;
$target_evento_id = 5;

echo "=== INICIANDO ACTUALIZACIÓN DE ESTATUS A 'PRE-ENCUENTRO' ===\n\n";

// Obtener fecha del evento de referencia (para buscar las personas incorrectas)
$stmt_ref = $conn->prepare("SELECT fecha FROM ENCUENTROS WHERE id = ?");
$stmt_ref->bind_param("i", $referencia_id);
$stmt_ref->execute();
$res_ref = $stmt_ref->get_result();
$fecha_ref = '0000-00-00';
if ($row_ref = $res_ref->fetch_assoc()) {
    $fecha_ref = $row_ref['fecha'];
}
$stmt_ref->close();

// Obtener ID del estatus 'Pre-Encuentro'
$res_status = $conn->query("SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'Pre-Encuentro' LIMIT 1");
$row_status = $res_status->fetch_assoc();
if (!$row_status) {
    die("Error: No se encontró el estatus 'Pre-Encuentro' en la tabla ESTATUS_DE_ACOMPANAMIENTO.\n");
}
$id_pre_encuentro = $row_status['id'];

// Obtener la lista de almas a actualizar
$sql = "
    SELECT ea.alma_id, a.nombre, a.apellido, esa.estatus
    FROM ETAPA_ACOMPANAMIENTO ea
    JOIN ALMAS a ON ea.alma_id = a.alma_id
    JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
    JOIN ENCUENTRISTAS e ON ea.alma_id = e.alma_id
    WHERE e.encuentro_id = ? 
      AND esa.estatus = 'Encuentrista' 
      AND (
        ea.fecha_ultimo_estatus_acompanamiento > ? 
        OR ea.fecha_de_encuentro IS NULL 
        OR ea.fecha_de_encuentro = '0000-00-00' 
        OR ea.fecha_de_encuentro = ''
      )
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("is", $target_evento_id, $fecha_ref);
$stmt->execute();
$res = $stmt->get_result();

$almas_a_actualizar = [];
while ($row = $res->fetch_assoc()) {
    $almas_a_actualizar[] = $row;
}
$stmt->close();

if (empty($almas_a_actualizar)) {
    echo "No hay almas que requieran actualización.\n";
    $conn->close();
    exit;
}

echo "Total almas a actualizar: " . count($almas_a_actualizar) . "\n\n";

$conn->begin_transaction();
try {
    $sql_update = "
        UPDATE ETAPA_ACOMPANAMIENTO 
        SET estatus_acompanamiento_id = ?, 
            fecha_ultimo_estatus_acompanamiento = NOW() 
        WHERE alma_id = ?
    ";
    $stmt_up = $conn->prepare($sql_update);

    foreach ($almas_a_actualizar as $alma) {
        $full_name = trim($alma['nombre'] . ' ' . $alma['apellido']);
        $stmt_up->bind_param("ii", $id_pre_encuentro, $alma['alma_id']);
        if ($stmt_up->execute()) {
            echo "ACTUALIZADO: $full_name (ID {$alma['alma_id']}) -> Pre-Encuentro\n";
        } else {
            throw new Exception("Error al actualizar ID {$alma['alma_id']}: " . $stmt_up->error);
        }
    }
    $stmt_up->close();
    $conn->commit();
    echo "\n¡Actualización completada con éxito!\n";
} catch (Exception $e) {
    $conn->rollback();
    echo "\nERROR: " . $e->getMessage() . "\nEl proceso ha sido revertido.\n";
}

$conn->close();
?>
