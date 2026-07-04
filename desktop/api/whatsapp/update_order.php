<?php
header('Content-Type: application/json');
// Evitar que errores de PHP rompan el JSON
ini_set('display_errors', 0);
session_start();

// 1. --- SEGURIDAD ---
// Verificar que el usuario esté autenticado.
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acceso no autorizado.']);
    exit;
}

// Solo Gerencia y Cajero pueden actualizar estados.
if (!in_array($_SESSION['user_role'], ['Gerencia', 'Cajero'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'No tienes permisos para realizar esta acción.']);
    exit;
}

// 2. --- VALIDACIÓN DE MÉTODO Y DATOS ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    echo json_encode(['success' => false, 'message' => 'Método no permitido.']);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);

$order_id = $data['order_id'] ?? null;
$new_status = $data['new_status'] ?? null;

if (!$order_id || !$new_status) {
    http_response_code(400); // Bad Request
    echo json_encode(['success' => false, 'message' => 'Faltan datos requeridos (order_id, new_status).']);
    exit;
}

// 3. --- LÓGICA DE BASE DE DATOS ---
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../core/db_connector.php';
require_once __DIR__ . '/whatsapp_helper.php'; // Incluir el helper

$conn = DBConnector::getConnection('admin');
if (!$conn) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error de conexión a la base de datos.']);
    exit;
}

$conn->begin_transaction();

// --- CORRECCIÓN DE ZONA HORARIA: Forzar la zona horaria para la conexión a la BD ---
// Esto asegura que CURRENT_TIMESTAMP() use la hora de Venezuela.
$conn->query("SET time_zone = '-04:00'");

try {
    // Actualizar el estado del pedido
    $stmt_update = $conn->prepare("UPDATE pedidos SET estado = ? WHERE id = ?");
    $stmt_update->bind_param("si", $new_status, $order_id);
    $stmt_update->execute();

    if ($stmt_update->affected_rows === 0) {
        throw new Exception('La orden no fue encontrada o el estado ya era el mismo.');
    }
    $stmt_update->close();

    // Registrar la acción en el log
    $user_id = $_SESSION['user_id'];
    $user_name = $_SESSION['user_name'];
    $action = "Cambió estado de orden #{$order_id} a '{$new_status}'";
    
    // --- SOLUCIÓN FINAL: Insertar la fecha y hora controlada por PHP ---
    $current_datetime = date('Y-m-d H:i:s');
    $stmt_log = $conn->prepare("INSERT INTO logs (usuario_id, usuario_nombre, accion, fecha_hora) VALUES (?, ?, ?, ?)");
    $stmt_log->bind_param("isss", $user_id, $user_name, $action, $current_datetime);
    $stmt_log->execute();
    $stmt_log->close();

    // --- INTEGRACIÓN WHATSAPP API (Automático) ---
    // Definir mensajes automáticos según el estado
    $wa_message = null;
    $wa_status_msg = ""; // Mensaje adicional sobre el estado del envío
    if ($new_status === 'Pedido Listo') {
        $wa_message = "Hola, tu pedido #{$order_id} está listo. 🍕 ¡Esperamos que lo disfrutes!";
    } elseif ($new_status === 'Pedido Enviado') {
        $wa_message = "Hola, tu pedido #{$order_id} va en camino con nuestro motorizado. 🛵";
    }

    if ($wa_message) {
        // Obtener teléfono del cliente
        $stmt_client = $conn->prepare("SELECT c.telefono, c.nombre FROM pedidos p JOIN clientes c ON p.cliente_id = c.cliente_id WHERE p.id = ?");
        $stmt_client->bind_param("i", $order_id);
        $stmt_client->execute();
        $res_client = $stmt_client->get_result();
        
        $telefono = null;
        if ($row = $res_client->fetch_assoc()) {
            $telefono = $row['telefono'];
            // Personalizar mensaje con nombre
            $wa_message = str_replace("Hola,", "Hola " . $row['nombre'] . ",", $wa_message);
        }
        $stmt_client->close();

        if ($telefono) {
            // Llamada DIRECTA a la función (Funciona perfecto en localhost)
            $wa_result = enviarMensajeWhatsApp($telefono, $wa_message);
            if (!$wa_result['success']) {
                // Si falla el envío, lanzamos excepción para que el catch haga rollback y no cambie el estado
                throw new Exception("Transacción detenida: WhatsApp no enviado (" . ($wa_result['message'] ?? 'Error API') . "). El estado de la orden NO ha cambiado.");
            } else {
                $wa_status_msg = " (✅ WhatsApp enviado)";
            }
        }
    }

    // Si todo fue bien, confirmar la transacción
    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Estado actualizado.' . $wa_status_msg]);

} catch (Exception $e) {
    // Si algo falla, revertir todo
    $conn->rollback();
    // Usamos 200 para que el cliente pueda leer el mensaje de error en JSON sin problemas de red
    http_response_code(200);
    echo json_encode(['success' => false, 'message' => 'Error al actualizar el estado: ' . $e->getMessage()]);
}

$conn->close();
?>