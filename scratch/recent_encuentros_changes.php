<?php
require_once __DIR__ . '/../includes/db_connection.php';

header('Content-Type: text/plain; charset=utf-8');

$referencia_id = 4;
$target_evento_id = 5;

echo "=== ALMAS EN EVENTO ID $target_evento_id CON ESTATUS 'ENCUENTRISTA' (CON ÚLTIMO ESTATUS POSTERIOR AL EVENTO ID $referencia_id O SIN FECHA DE ENCUENTRO) ===\n\n";

// Obtener fecha del evento de referencia
$stmt_ref = $conn->prepare("SELECT fecha, nombre_evento FROM ENCUENTROS WHERE id = ?");
$stmt_ref->bind_param("i", $referencia_id);
$stmt_ref->execute();
$res_ref = $stmt_ref->get_result();
$fecha_ref = '0000-00-00';
$nombre_ref = '';
if ($row_ref = $res_ref->fetch_assoc()) {
    $fecha_ref = $row_ref['fecha'];
    $nombre_ref = $row_ref['nombre_evento'];
}
$stmt_ref->close();

echo "Evento de Referencia: $nombre_ref (ID $referencia_id) | Fecha: $fecha_ref\n";
echo "Evento Evaluado: ID $target_evento_id\n\n";

$sql = "
    SELECT a.nombre, a.apellido, ea.fecha_ultimo_estatus_acompanamiento, ea.fecha_de_encuentro, esa.estatus,
           esf.estatus AS estatus_formacion, ef.id AS tiene_formacion
    FROM ETAPA_ACOMPANAMIENTO ea
    JOIN ALMAS a ON ea.alma_id = a.alma_id
    JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
    JOIN ENCUENTRISTAS e ON ea.alma_id = e.alma_id
    LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
    LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
    WHERE e.encuentro_id = ? 
      AND esa.estatus = 'Encuentrista' 
      AND (
        ea.fecha_ultimo_estatus_acompanamiento > ? 
        OR ea.fecha_de_encuentro IS NULL 
        OR ea.fecha_de_encuentro = '0000-00-00' 
        OR ea.fecha_de_encuentro = ''
      )
    ORDER BY ea.fecha_ultimo_estatus_acompanamiento DESC, a.nombre ASC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("is", $target_evento_id, $fecha_ref);
$stmt->execute();
$res = $stmt->get_result();

$formacion_count = 0;

if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $full_name = trim($row['nombre'] . ' ' . $row['apellido']);
        $f_enc = (!empty($row['fecha_de_encuentro']) && $row['fecha_de_encuentro'] !== '0000-00-00') ? $row['fecha_de_encuentro'] : 'SIN FECHA';
        
        if ($row['tiene_formacion']) {
            $form_info = $row['estatus_formacion'];
            $formacion_count++;
        } else {
            $form_info = "no hay en formacion";
        }
        
        echo "Nombre: $full_name | Estatus: {$row['estatus']} | F. Último Estatus: {$row['fecha_ultimo_estatus_acompanamiento']} | F. Encuentro: $f_enc | Formación: $form_info\n";
    }
} else {
    echo "No se encontraron registros.\n";
}

echo "\n=== RESUMEN DE FORMACIÓN ===\n";
if ($formacion_count === 0) {
    echo "ninguno en formacion\n";
} else {
    echo "Total en formación: $formacion_count\n";
}

$stmt->close();
$conn->close();
?>
