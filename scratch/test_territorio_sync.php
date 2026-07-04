<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Conexión directa utilizando socket de MAMP
$conn = new mysqli('localhost', 'xmylirlopk_sv', 'Jesucristo8812$$$', 'xmylirlopk_sv', null, '/Applications/MAMP/tmp/mysql/mysql.sock');
if ($conn->connect_error) {
    die("Error de conexión: " . $conn->connect_error);
}

// Emular la función localmente para la prueba
function sync_stage_territorio($conn, $table, $id_or_alma_id, $is_alma_id = false)
{
    $table = strtoupper(trim($table));
    $obrero_cols = [
        'ETAPA_ALCANCE' => 'cedula_hacedor',
        'ETAPA_ACOMPANAMIENTO' => 'cedula_acompanante',
        'ETAPA_FORMACION' => 'cedula_mentor'
    ];
    $obrero_col = $obrero_cols[$table];
    $where_clause = $is_alma_id ? "t.alma_id = ?" : "t.id = ?";

    $sql = "
        UPDATE `$table` t
        JOIN ALMAS a ON t.alma_id = a.alma_id
        LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
        LEFT JOIN OBREROS assigned_o ON t.`$obrero_col` = assigned_o.cedula
        SET t.territorio_id = COALESCE(self_o.territorio_id, assigned_o.territorio_id)
        WHERE $where_clause
    ";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $id_or_alma_id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }
    return false;
}

echo "=== INICIANDO PRUEBA DE SINCRONIZACIÓN DE TERRITORIO ===\n";

// 1. Obtener dos obreros con territorios distintos
$res_obreros = $conn->query("
    SELECT o.cedula, o.territorio_id, a.nombre 
    FROM OBREROS o 
    JOIN ALMAS a ON o.cedula = a.cedula 
    WHERE o.territorio_id IS NOT NULL 
    LIMIT 2
");

$obreros = [];
while ($row = $res_obreros->fetch_assoc()) {
    $obreros[] = $row;
}

if (count($obreros) < 2) {
    die("Error: Se necesitan al menos 2 obreros con territorio asignado en la BD para realizar esta prueba.\n");
}

$obrero1 = $obreros[0];
$obrero2 = $obreros[1];

echo "Obrero 1: Cédula {$obrero1['cedula']}, Nombre: {$obrero1['nombre']}, Territorio: {$obrero1['territorio_id']}\n";
echo "Obrero 2: Cédula {$obrero2['cedula']}, Nombre: {$obrero2['nombre']}, Territorio: {$obrero2['territorio_id']}\n";

if ($obrero1['territorio_id'] == $obrero2['territorio_id']) {
    die("Advertencia: Los dos obreros tienen el mismo territorio. La prueba de cambio no será del todo ilustrativa.\n");
}

// 2. Buscar o crear una alma de prueba
$res_alma = $conn->query("SELECT alma_id FROM ALMAS WHERE cedula = '999999' LIMIT 1");
if ($res_alma && $res_alma->num_rows > 0) {
    $row = $res_alma->fetch_assoc();
    $alma_id = $row['alma_id'];
} else {
    $conn->query("
        INSERT INTO ALMAS (cedula, nombre, apellido, sexo, red_pastoral, pais, estado) 
        VALUES ('999999', 'Prueba', 'Sincronizacion', 'M', 'Pastores Alvarez', 'Venezuela', 'Aragua')
    ");
    $alma_id = $conn->insert_id;
}

echo "Alma de prueba ID: {$alma_id}\n";

// Limpiar etapa_alcance previa si existe
$conn->query("DELETE FROM ETAPA_ALCANCE WHERE alma_id = $alma_id");

// 3. Simular la inserción (Paso a Alcance)
echo "Insertando registro en ETAPA_ALCANCE con Obrero 1...\n";
$conn->query("
    INSERT INTO ETAPA_ALCANCE (alma_id, fecha_ingreso_alcance, via_llegada_alcance_id, cedula_hacedor, nombre_hacedor, estatus_alcance_id)
    VALUES ($alma_id, NOW(), 1, {$obrero1['cedula']}, '{$obrero1['nombre']}', 0)
");
$alcance_id = $conn->insert_id;
echo "Registro creado con ID: {$alcance_id}\n";

// Ejecutar manualmente la sincronización para simular el comportamiento post-request de shutdown o actualización de celda
sync_stage_territorio($conn, 'ETAPA_ALCANCE', $alcance_id);

// Verificar el territorio asignado
$res_check = $conn->query("SELECT territorio_id FROM ETAPA_ALCANCE WHERE id = $alcance_id");
$row_check = $res_check->fetch_assoc();
echo "Territorio asignado inicialmente: " . ($row_check['territorio_id'] ?? 'NULL') . " (Esperado: {$obrero1['territorio_id']})\n";

if ($row_check['territorio_id'] == $obrero1['territorio_id']) {
    echo "✅ PASÓ PRUEBA DE INSERCIÓN INICIAL.\n";
} else {
    echo "❌ FALLÓ PRUEBA DE INSERCIÓN INICIAL.\n";
}

// 4. Simular el cambio de obrero
echo "Actualizando obrero en ETAPA_ALCANCE a Obrero 2...\n";
$conn->query("
    UPDATE ETAPA_ALCANCE 
    SET cedula_hacedor = {$obrero2['cedula']}, nombre_hacedor = '{$obrero2['nombre']}' 
    WHERE id = $alcance_id
");

// Sincronizar
sync_stage_territorio($conn, 'ETAPA_ALCANCE', $alcance_id);

// Verificar
$res_check2 = $conn->query("SELECT territorio_id FROM ETAPA_ALCANCE WHERE id = $alcance_id");
$row_check2 = $res_check2->fetch_assoc();
echo "Territorio asignado post-cambio: " . ($row_check2['territorio_id'] ?? 'NULL') . " (Esperado: {$obrero2['territorio_id']})\n";

if ($row_check2['territorio_id'] == $obrero2['territorio_id']) {
    echo "✅ PASÓ PRUEBA DE CAMBIO DE OBRERO.\n";
} else {
    echo "❌ FALLÓ PRUEBA DE CAMBIO DE OBRERO.\n";
}

// Limpiar datos de prueba
$conn->query("DELETE FROM ETAPA_ALCANCE WHERE alma_id = $alma_id");
$conn->query("DELETE FROM ALMAS WHERE alma_id = $alma_id");

echo "=== FIN DE LA PRUEBA ===\n";
