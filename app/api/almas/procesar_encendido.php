<?php
// app/api/almas/procesar_encendido.php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../../../includes/db_connection.php';
$conn->set_charset("utf8mb4");

// 1. AUTO-MIGRACIÓN: Crear la tabla de encendidos si no existe
$table_sql = "CREATE TABLE IF NOT EXISTS LAMPARAS_ENCENDIDOS (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lampara_id INT NOT NULL,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    semana_codigo VARCHAR(10) NOT NULL,
    FOREIGN KEY (lampara_id) REFERENCES LAMPARAS(id) ON DELETE CASCADE,
    UNIQUE KEY uq_lampara_semana (lampara_id, semana_codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

if (!$conn->query($table_sql)) {
    echo json_encode(['success' => false, 'message' => 'Error al inicializar la base de datos: ' . $conn->error]);
    exit;
}

// 2. Manejo de Peticiones
$action = $_GET['action'] ?? '';

// Acción: Buscar lámparas por cédula del representante (Protección de datos)
if ($action === 'search') {
    $cedula = trim($_GET['cedula'] ?? '');
    if (empty($cedula)) {
        echo json_encode(['success' => false, 'message' => 'Cédula requerida.']);
        exit;
    }

    $stmt = $conn->prepare("
        SELECT l.id, l.apellido_familia, l.representante_nombre, l.es_congregacional, l.es_familiar, l.es_mayordomo, t.territorio AS territorio_nombre 
        FROM LAMPARAS l 
        LEFT JOIN TERRITORIOS t ON l.territorio_id = t.id_territorio 
        WHERE l.representante_cedula = ?
    ");
    $stmt->bind_param("s", $cedula);
    $stmt->execute();
    $result = $stmt->get_result();

    $lamparas = [];
    while ($row = $result->fetch_assoc()) {
        $tipo = 'Familiar';
        if ((int)$row['es_congregacional'] === 1) {
            $tipo = 'Congregacion';
        } elseif ((int)$row['es_mayordomo'] === 1) {
            $tipo = 'Territorial';
        }
        
        // Asignar nombre según la lógica de negocio especificada
        if ($tipo === 'Familiar') {
            $apellido = !empty($row['apellido_familia']) ? $row['apellido_familia'] : $row['representante_nombre'];
            $nombre = "Familia " . $apellido;
        } else {
            // Territorial y Congregacion muestran el nombre de su territorio
            $nombre = !empty($row['territorio_nombre']) ? $row['territorio_nombre'] : $row['representante_nombre'];
        }
        
        $lamparas[] = [
            'id' => $row['id'],
            'nombre' => $nombre,
            'representante' => $row['representante_nombre'],
            'tipo' => $tipo
        ];
    }
    $stmt->close();

    echo json_encode([
        'success' => true,
        'lamparas' => $lamparas
    ]);
    exit;
}

// Acción: Obtener estado de una lámpara para la semana actual
if ($action === 'status') {
    $lampara_id = (int)($_GET['lampara_id'] ?? 0);
    if ($lampara_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Lámpara no válida.']);
        exit;
    }

    $semana_codigo = date('o-W'); // Año-Semana ISO-8601 (ej: 2026-22)

    $stmt = $conn->prepare("SELECT fecha FROM LAMPARAS_ENCENDIDOS WHERE lampara_id = ? AND semana_codigo = ?");
    $stmt->bind_param("is", $lampara_id, $semana_codigo);
    $stmt->execute();
    $stmt->store_result();
    
    $encendida = $stmt->num_rows > 0;
    $fecha_encendido = null;

    if ($encendida) {
        $stmt->bind_result($fecha);
        $stmt->fetch();
        $fecha_encendido = $fecha;
    }
    $stmt->close();

    echo json_encode([
        'success' => true,
        'encendida' => $encendida,
        'semana' => $semana_codigo,
        'fecha_encendido' => $fecha_encendido
    ]);
    exit;
}

// Acción: Encender la lámpara (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lampara_id = (int)($_POST['lampara_id'] ?? 0);
    if ($lampara_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID de lámpara requerido.']);
        exit;
    }

    $semana_codigo = date('o-W');

    // Verificar si ya está encendida esta semana
    $check_stmt = $conn->prepare("SELECT id FROM LAMPARAS_ENCENDIDOS WHERE lampara_id = ? AND semana_codigo = ?");
    $check_stmt->bind_param("is", $lampara_id, $semana_codigo);
    $check_stmt->execute();
    $check_stmt->store_result();

    if ($check_stmt->num_rows > 0) {
        $check_stmt->close();
        echo json_encode(['success' => false, 'message' => 'Esta lámpara ya ha sido encendida esta semana.']);
        exit;
    }
    $check_stmt->close();

    // Insertar el nuevo encendido
    $ins_stmt = $conn->prepare("INSERT INTO LAMPARAS_ENCENDIDOS (lampara_id, semana_codigo) VALUES (?, ?)");
    $ins_stmt->bind_param("is", $lampara_id, $semana_codigo);

    if ($ins_stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => '¡Lámpara encendida con éxito para esta semana!',
            'semana' => $semana_codigo
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Error al registrar el encendido: ' . $ins_stmt->error]);
    }
    $ins_stmt->close();
    exit;
}

echo json_encode(['success' => false, 'message' => 'Acción o método no permitido.']);
exit;
?>
