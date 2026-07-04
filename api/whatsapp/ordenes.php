<?php
header('Content-Type: application/json');

// Iniciar sesión para acceder a las variables de usuario.
session_start();

// 1. --- SEGURIDAD ---
if (!isset($_SESSION['user_id'])) {
    http_response_code(403); // Forbidden
    echo json_encode(['success' => false, 'message' => 'Acceso no autorizado.']);
    exit;
}

// Solo Gerencia y Cajero pueden ver los pedidos
if (!in_array($_SESSION['user_role'], ['Gerencia', 'Cajero'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acceso denegado a esta sección.']);
    exit;
}

date_default_timezone_set('America/Caracas');

require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../core/db_connector.php';
require_once __DIR__ . '/whatsapp_helper.php'; // Incluir helper

$conn = DBConnector::getConnection('admin');
if (!$conn) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo conectar a la base de datos de administración.']);
    exit;
}

// --- 0. Obtener conteo de mensajes no leídos (Mapa: Teléfono -> Cantidad) ---
$unread_map = [];
/* 
// Comentado temporalmente hasta asegurar la columna 'leido'
try {
    // Asumimos que la tabla mensajes_whatsapp existe y tiene la columna 'leido'
    $res_unread = $conn->query("SELECT phone, COUNT(*) as total FROM mensajes_whatsapp WHERE direction = 'IN' AND leido = 0 GROUP BY phone");
    if ($res_unread) {
        while ($row = $res_unread->fetch_assoc()) {
            $unread_map[$row['phone']] = $row['total'];
        }
    }
} catch (Exception $e) {
    // Ignorar errores si la tabla aún no está lista
}
*/

function getUnreadCount($phone, $map) {
    if (!$phone) return 0;
    // Usar la misma normalización que el resto del sistema
    $clean = normalizeVEPhone($phone);
    return $map[$clean] ?? 0;
}

// --- 1. Obtener Pedidos de Hoy para la tabla ---
$query_hoy = "
    SELECT 
        p.id, p.total, p.estado, p.fecha_hora, p.items_json, p.area,
        c.nombre AS nombre_cliente, c.telefono AS telefono_cliente
    FROM pedidos p
    JOIN clientes c ON p.cliente_id = c.cliente_id
    WHERE DATE(p.fecha_hora) = CURDATE()
    ORDER BY p.fecha_hora DESC
";

$result_hoy = $conn->query($query_hoy);
$pedidos_hoy = [];
if ($result_hoy) {
    while($row = $result_hoy->fetch_assoc()) {
        $items_data = json_decode($row['items_json'] ?? '[]', true);
        $row['items'] = $items_data;
        $row['detalles'] = $items_data;
        $row['unread_count'] = getUnreadCount($row['telefono_cliente'], $unread_map);
        $pedidos_hoy[] = $row;
    }
}

// --- 2. Calcular Estadísticas para el Resumen (basado en pedidos de hoy) ---
$total_ventas_hoy = 0;
$pedidos_por_area = [];
$item_counts = [];

foreach ($pedidos_hoy as $pedido) {
    if ($pedido['estado'] !== 'Cancelado') {
        $total_ventas_hoy += (float)$pedido['total'];
        $area_pedido = $pedido['area'] ?? 'Desconocida';
        $pedidos_por_area[$area_pedido] = ($pedidos_por_area[$area_pedido] ?? 0) + 1;
        $items_for_stats = json_decode($pedido['items_json'] ?? '[]', true);
        if (is_array($items_for_stats)) {
            foreach ($items_for_stats as $item) {
                $nombre_item = $item['nombre'] ?? 'Item Desconocido';
                $item_counts[$nombre_item] = ($item_counts[$nombre_item] ?? 0) + 1;
            }
        }
    }
}

arsort($item_counts);
$top_items = array_slice($item_counts, 0, 5, true);

// --- 3. Obtener Pedidos Activos para la Vista de Cajero ---
$query_activos = "
    SELECT 
        p.id, p.total, p.estado, p.fecha_hora, p.items_json, p.area,
        c.nombre AS nombre_cliente, c.telefono AS telefono_cliente
    FROM pedidos p
    JOIN clientes c ON p.cliente_id = c.cliente_id
    WHERE p.estado NOT IN ('Finalizado', 'Cancelado')
    ORDER BY p.fecha_hora ASC
";
$result_activos = $conn->query($query_activos);
$pedidos_activos = [];
if ($result_activos) {
    while($row = $result_activos->fetch_assoc()) {
        $items_data = json_decode($row['items_json'] ?? '[]', true);
        $row['items'] = $items_data;
        $row['detalles'] = $items_data;
        $row['unread_count'] = getUnreadCount($row['telefono_cliente'], $unread_map);
        $pedidos_activos[] = $row;
    }
}

// --- 4. Obtener Órdenes Finalizadas y Canceladas del día ---
$query_finalizadas = "SELECT p.id, p.total, p.estado, p.fecha_hora, p.items_json, p.area, c.nombre AS nombre_cliente, c.telefono AS telefono_cliente FROM pedidos p JOIN clientes c ON p.cliente_id = c.cliente_id WHERE p.estado = 'Finalizado' ORDER BY p.fecha_hora DESC;";
$result_finalizadas = $conn->query($query_finalizadas);
$pedidos_finalizados = $result_finalizadas ? $result_finalizadas->fetch_all(MYSQLI_ASSOC) : [];
// Adjuntar conteo a finalizadas
foreach ($pedidos_finalizados as &$p) {
    $p['unread_count'] = getUnreadCount($p['telefono_cliente'], $unread_map);
}

$query_canceladas = "SELECT p.id, p.total, p.estado, p.fecha_hora, p.items_json, p.area, c.nombre AS nombre_cliente, c.telefono AS telefono_cliente FROM pedidos p JOIN clientes c ON p.cliente_id = c.cliente_id WHERE p.estado = 'Cancelado' ORDER BY p.fecha_hora DESC;";
$result_canceladas = $conn->query($query_canceladas);
$pedidos_cancelados = $result_canceladas ? $result_canceladas->fetch_all(MYSQLI_ASSOC) : [];
// Adjuntar conteo a canceladas
foreach ($pedidos_cancelados as &$p) {
    $p['unread_count'] = getUnreadCount($p['telefono_cliente'], $unread_map);
}

// --- 5. Construir la respuesta final ---
$resumen = [
    'total_ventas_hoy' => $total_ventas_hoy,
    'total_pedidos_hoy' => count($pedidos_hoy),
    'ticket_promedio' => count($pedidos_hoy) > 0 ? $total_ventas_hoy / count($pedidos_hoy) : 0,
    'pedidos_por_area' => $pedidos_por_area,
    'top_items' => $top_items,
    'total_finalizadas' => count($pedidos_finalizados),
    'total_canceladas' => count($pedidos_cancelados)
];

$data_pedidos = [
    'hoy' => $pedidos_hoy,
    'resumen' => $resumen,
    'cajero' => $pedidos_activos,
    'finalizadas' => $pedidos_finalizados,
    'canceladas' => $pedidos_cancelados
];

echo json_encode(['success' => true, 'data' => ['pedidos' => $data_pedidos]]);
$conn->close();
?>