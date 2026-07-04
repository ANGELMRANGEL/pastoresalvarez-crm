<?php
require_once __DIR__ . '/../../../includes/db_connection.php';

// --- NUEVA FUNCIÓN: Normalizar teléfonos venezolanos ---
function normalizeVEPhone($phone) {
    // 1. Eliminar todo lo que no sea número
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    // 2. Si el número ya tiene el código de país 58
    if (substr($phone, 0, 2) === '58') {
        if (strlen($phone) > 12) {
            $phone = substr($phone, 0, 12);
        }
    } 
    // 3. Si empieza con 0 (ej: 0412...), quitar el 0 y poner 58
    elseif (substr($phone, 0, 1) === '0') {
        $phone = '58' . substr($phone, 1);
    }
    // 4. Si tiene 10 dígitos (ej: 412...), asumir que es VE y poner 58
    elseif (strlen($phone) === 10) {
        $phone = '58' . $phone;
    }
    
    // Limitar a 12 caracteres (58 + 10 del móvil)
    return substr($phone, 0, 12);
}

function enviarMensajeWhatsApp($phone, $message, $imageUrl = null) {
    // --- CONFIGURACIÓN ---
    $apiKey = 'c01e28eb2bc1e22da07d6050a0d13429163eb5c5ae3535274fe35b2c2c5bbcd3';
    $apiUrl = 'https://www.wasenderapi.com/api/send-message';

    // Usar la función centralizada para asegurar formato 58...
    $phone = normalizeVEPhone($phone);
    
    // Agregar el símbolo + requerido por la API para el envío
    $apiPhone = '+' . $phone;

    $payload = [
        'to'   => $apiPhone,
        'text' => $message
    ];

    // Si hay imagen, añadirla al payload
    if ($imageUrl) {
        $payload['imageUrl'] = $imageUrl;
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey
    ]);
    
    // OPTIMIZACIÓN: Timeouts para evitar que el script PHP se cuelgue
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5); // Max 5s para conectar
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);       // Aumentado a 15s por seguridad

    // --- BLINDAJE: Retraso aleatorio (2 a 5 segundos) ---
    usleep(rand(2000000, 5000000)); 

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    // --- LOG ---
    $logMsg = date('Y-m-d H:i:s') . " | Tel: $apiPhone | Code: $httpCode | Resp: $response | Err: $curlError" . PHP_EOL;
    file_put_contents(__DIR__ . '/whatsapp_log.txt', $logMsg, FILE_APPEND);

    if ($curlError) {
        return ['success' => false, 'message' => 'Error cURL: ' . $curlError];
    }

    $responseData = json_decode($response, true);
    // WASenderAPI devuelve el ID como msgId dentro de data
    $wa_id = $responseData['data']['msgId'] ?? $responseData['data']['key']['id'] ?? null; 

    // --- GUARDAR EN BASE DE DATOS (Historial de Chat) ---
    try {
        global $conn;
        if (isset($conn)) {
            // Guardar en BD con el nuevo esquema
            $sql = "INSERT INTO mensajes_whatsapp (message_id, phone, body, direction, status) VALUES (?, ?, ?, 'OUT', 1)";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                // $phone viene normalizado del inicio de la función
                $stmt->bind_param("sss", $wa_id, $phone, $message);
                $stmt->execute();
                $stmt->close();
            }
        }
    } catch (Throwable $e) {
        error_log("DB WhatsApp Error: " . $e->getMessage());
    }

    $isSuccess = isset($responseData['success']) && ($responseData['success'] === true || $responseData['success'] === 'true');

    if ($httpCode >= 400 || !$isSuccess) {
        $msgError = $responseData['message'] ?? $responseData['error'] ?? 'Error desconocido en la API o instancia inactiva';
        return ['success' => false, 'message' => "Error API ($httpCode): " . $msgError, 'api_response' => $responseData];
    }

    return ['success' => true, 'api_response' => $responseData];
}
?>