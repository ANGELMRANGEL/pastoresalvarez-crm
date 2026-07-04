<?php
session_start();
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';
require_once 'push_helper.php';

// Seguridad
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['Admin', 'Pastor'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$group = $input['group'] ?? '';
$title = $input['title'] ?? 'Sistema de Vida';
$message = $input['message'] ?? '';

if (empty($group) || empty($message)) {
    echo json_encode(['success' => false, 'message' => 'Faltan datos']);
    exit;
}

// Construir consulta según grupo
$sql = "";
switch ($group) {
    case 'pastores':
        $sql = "SELECT cedula FROM USUARIOS WHERE (rol IN ('Pastor', 'Pastora') OR rol_secundario IN ('Pastor', 'Pastora') OR rol_terciario IN ('Pastor', 'Pastora'))";
        break;
    case 'coordinadores':
        $sql = "SELECT cedula FROM USUARIOS WHERE (rol LIKE 'Coordinador%' OR rol_secundario LIKE 'Coordinador%' OR rol_terciario LIKE 'Coordinador%')";
        break;
    case 'mayordomos':
        $sql = "SELECT cedula FROM USUARIOS WHERE (rol = 'Mayordomo' OR rol_secundario = 'Mayordomo' OR rol_terciario = 'Mayordomo')";
        break;
    case 'enlaces':
        $sql = "SELECT cedula FROM USUARIOS WHERE (rol LIKE 'Enlace%' OR rol_secundario LIKE 'Enlace%' OR rol_terciario LIKE 'Enlace%')";
        break;
    case 'obreros':
        $sql = "SELECT cedula FROM OBREROS WHERE activo = 1";
        break;
    case 'hacedores':
        $sql = "SELECT cedula FROM OBREROS WHERE hacedor = 1 AND activo = 1";
        break;
    case 'mentores':
        $sql = "SELECT cedula FROM OBREROS WHERE mentor = 1 AND activo = 1";
        break;
    case 'acompanantes':
        $sql = "SELECT cedula FROM OBREROS WHERE acompanante = 1 AND activo = 1";
        break;
    case 'todos':
        // Unión de obreros activos y usuarios con cédula
        $sql = "SELECT cedula FROM OBREROS WHERE activo = 1 UNION SELECT cedula FROM USUARIOS WHERE cedula IS NOT NULL AND cedula != ''";
        break;
    case 'all_subscribers':
        // Todos los que tienen al menos una suscripción activa
        $sql = "SELECT DISTINCT cedula FROM push_subscriptions";
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Grupo inválido']);
        exit;
}

$result = $conn->query($sql);
$sentCount = 0;
$errors = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $cedula = $row['cedula'];
        if ($cedula) {
            // Usamos el helper existente. Nota: Esto envía uno por uno.
            // Para optimización masiva real, se debería refactorizar push_helper para batching,
            // pero esto funcionará bien para volúmenes moderados.
            $res = sendPushNotification($conn, $cedula, $title, $message);
            if ($res['success']) {
                $sentCount++;
            }
        }
    }
    echo json_encode([
        'success' => true, 
        'message' => "Proceso finalizado.",
        'sent_count' => $sentCount
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Error en consulta DB']);
}
?>