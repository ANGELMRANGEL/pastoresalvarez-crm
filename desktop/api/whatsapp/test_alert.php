<?php
// desktop/api/whatsapp/test_alert.php
require_once __DIR__ . '/../../../includes/db_connection.php';
require_once __DIR__ . '/whatsapp_helper.php';

header('Content-Type: application/json');

// Usamos el número que vimos en el Hub para la prueba
$testPhone = '584243565765';
$testMessage = "🤖 PRUEBA DE SISTEMA: Esta es una alerta automática de prueba enviada desde el motor de mensajería. Debería aparecer en tu historial de WhatsApp Web integrado ahora mismo.";

try {
    // Intentamos enviar (esto lo registrará en la BD automáticamente gracias a nuestro helper)
    $result = enviarMensajeWhatsApp($testPhone, $testMessage);
    
    if ($result['success']) {
        echo json_encode([
            'status' => 'success', 
            'message' => 'Mensaje de prueba enviado y registrado.',
            'phone' => $testPhone
        ]);
    } else {
        // Si falla el envío real (ej. API sin saldo), igual lo intentaremos registrar como "Enviado localmente" para la prueba
        $sql = "INSERT INTO mensajes_whatsapp (phone, body, direction, status) VALUES (?, ?, 'OUT', 1)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $testPhone, $testMessage);
        $stmt->execute();
        
        echo json_encode([
            'status' => 'warning', 
            'message' => 'El envío real falló (API), pero se registró localmente en el historial para la prueba.',
            'api_error' => $result['message'],
            'phone' => $testPhone
        ]);
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
