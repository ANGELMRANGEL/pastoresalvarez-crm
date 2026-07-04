<?php
require_once __DIR__ . '/../includes/db_connection.php';
header('Content-Type: text/plain; charset=utf-8');

echo "=== DIAGNÓSTICO DE CÉDULAS EN ENCUENTROS ===\n\n";

// 1. Buscar los últimos 3 encuentros para tener contexto
$res_encuentros = $conn->query("SELECT id, nombre_evento, fecha, culminado FROM ENCUENTROS ORDER BY id DESC LIMIT 3");
if (!$res_encuentros) {
    die("Error al consultar encuentros: " . $conn->error);
}

$encuentros = [];
while ($row = $res_encuentros->fetch_assoc()) {
    $encuentros[] = $row;
}

if (empty($encuentros)) {
    die("No se encontraron encuentros registrados en la base de datos.");
}

foreach ($encuentros as $evt) {
    echo "Encuentro: [ID: {$evt['id']}] {$evt['nombre_evento']} ({$evt['fecha']}) - " . ($evt['culminado'] ? "Culminado" : "Activo") . "\n";
    
    // 1. Contar en ENCUENTRISTAS directamente
    $stmt1 = $conn->prepare("SELECT COUNT(*) FROM ENCUENTRISTAS WHERE encuentro_id = ?");
    $stmt1->bind_param("i", $evt['id']);
    $stmt1->execute();
    $row1 = $stmt1->get_result()->fetch_row();
    $stmt1->close();
    echo "  Total filas en tabla ENCUENTRISTAS: {$row1[0]}\n";
    
    // 2. Contar con asistio = 1
    $stmt2 = $conn->prepare("SELECT COUNT(*) FROM ENCUENTRISTAS WHERE encuentro_id = ? AND asistio = 1");
    $stmt2->bind_param("i", $evt['id']);
    $stmt2->execute();
    $row2 = $stmt2->get_result()->fetch_row();
    $stmt2->close();
    echo "  Filas con asistio = 1: {$row2[0]}\n";
    
    // 3. Contar confirmados (confirma = 1)
    $stmt3 = $conn->prepare("SELECT COUNT(*) FROM ENCUENTRISTAS WHERE encuentro_id = ? AND confirma = 1");
    $stmt3->bind_param("i", $evt['id']);
    $stmt3->execute();
    $row3 = $stmt3->get_result()->fetch_row();
    $stmt3->close();
    echo "  Filas con confirma = 1: {$row3[0]}\n";
    
    // 4. Detalle JOIN ALMAS
    $sql = "SELECT e.alma_id, a.nombre, a.apellido, a.cedula, e.asistio, e.confirma 
            FROM ENCUENTRISTAS e 
            JOIN ALMAS a ON e.alma_id = a.alma_id 
            WHERE e.encuentro_id = ? 
            ORDER BY a.nombre, a.apellido";
            
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo "  Error al preparar consulta: " . $conn->error . "\n\n";
        continue;
    }
    $stmt->bind_param("i", $evt['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $total = 0;
    $sin_cedula = 0;
    $detalles = "";
    
    while ($row = $result->fetch_assoc()) {
        $total++;
        $cedula = $row['cedula'];
        $es_invalida = ($cedula === null || $cedula === '' || (int)$cedula === 0);
        
        if ($es_invalida) {
            $sin_cedula++;
            $detalles .= "  - [Alma ID: {$row['alma_id']}] {$row['nombre']} {$row['apellido']} | Cédula: '" . ($cedula ?? 'NULL') . "' | Asistió: {$row['asistio']} | Confirma: {$row['confirma']}\n";
        }
    }
    $stmt->close();
    
    echo "  Total participantes (con JOIN ALMAS): $total\n";
    echo "  Participantes sin cédula (0, NULL o vacía): $sin_cedula\n";
    if ($sin_cedula > 0) {
        echo "  Detalles:\n" . $detalles;
    }
    echo "\n--------------------------------------------------\n\n";
}

$conn->close();
?>
