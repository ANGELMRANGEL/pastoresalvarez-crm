<?php
require_once __DIR__ . '/../includes/db_connection.php';
require_once __DIR__ . '/../app/api/push/push_helper.php';

echo "=== INICIANDO PRUEBA DE NOTIFICACIONES ===\n";

// 1. Obtener todas las suscripciones registradas
$sql = "SELECT DISTINCT cedula, endpoint FROM push_subscriptions";
$res = $conn->query($sql);

if (!$res || $res->num_rows === 0) {
    echo "No hay suscripciones registradas en la base de datos (push_subscriptions está vacío).\n";
    exit;
}

echo "Se encontraron " . $res->num_rows . " suscripciones activas:\n";
$targets = [];
while ($row = $res->fetch_assoc()) {
    echo "- Cédula: {$row['cedula']} | Endpoint: " . substr($row['endpoint'], 0, 45) . "...\n";
    $targets[$row['cedula']] = true;
}

echo "\nEnviando notificación de prueba a todos los destinatarios activos...\n";

$title = "🚨 PRUEBA GLOBAL - SISTEMA";
$body = "Probando el ecosistema de notificaciones (TWA / Android) a las " . date('H:i:s');
$url = "/app/seguimiento.php";

foreach (array_keys($targets) as $cedula) {
    echo "Despachando a cédula: {$cedula}...\n";
    $result = sendPushNotification($conn, $cedula, $title, $body, $url);
    if ($result['success']) {
        echo "✅ Éxito para cédula {$cedula}\n";
    } else {
        echo "❌ Error para cédula {$cedula}: " . ($result['message'] ?? 'Error desconocido') . "\n";
        if (isset($result['debug'])) {
            print_r($result['debug']);
        }
    }
}

echo "\n=== FIN DE LA PRUEBA ===\n";
?>
