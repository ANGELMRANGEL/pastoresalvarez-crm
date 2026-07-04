<?php
// app/api/push_helper.php

// Asegúrate de que la ruta al autoload de composer sea correcta
require_once __DIR__ . '/../../../vendor/autoload.php';
use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

if (!class_exists('Minishlink\WebPush\WebPush')) {
    die(json_encode(['success' => false, 'message' => 'Error crítico: La librería WebPush no está instalada correctamente. Ejecuta "composer require minishlink/web-push" en la raíz del servidor.']));
}

function log_push_debug($msg) {
    $logFile = __DIR__ . '/../../cache/push_debug.log';
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND);
}

function getGoogleAccessToken() {
    $jsonFile = __DIR__ . '/../../../includes/creds-firebase.json';
    if (!file_exists($jsonFile)) {
        error_log("FCM Error: No existe el archivo de credenciales en $jsonFile");
        return null;
    }

    $data = json_decode(file_get_contents($jsonFile), true);
    $client_email = $data['client_email'];
    $private_key = $data['private_key'];

    $header = json_encode(['alg' => 'RS256', 'typ' => 'JWT']);
    $now = time();
    $payload = json_encode([
        'iss' => $client_email,
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token',
        'exp' => $now + 3600,
        'iat' => $now
    ]);

    $base64UrlHeader = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($header));
    $base64UrlPayload = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($payload));

    $signature = '';
    openssl_sign($base64UrlHeader . "." . $base64UrlPayload, $signature, $private_key, "SHA256");
    $base64UrlSignature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));

    $jwt = $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS => 'grant_type=urn:ietf:params:oauth:grant-type:jwt-bearer&assertion=' . $jwt
    ]);
    $response = curl_exec($ch);
    $responseData = json_decode($response, true);
    curl_close($ch);

    return $responseData['access_token'] ?? null;
}

function sendPushNotification($conn, $cedula, $title, $body, $url = '/app/seguimiento.php') {
    $auth = [
        'VAPID' => [
            'subject' => 'mailto:admin@sistemadevida.org',
            'publicKey' => 'BClMcHw5X5N6Ygnuy_-vfYSsqJwwTWXe1YWZmf2vnCSifIbLSdcH8h_iCixMbT0g00kPBp6-OwtzuI5Scr-VaZY',
            'privateKey' => 'yVAqp9O7RuGLBfvY_F2fipn9ihw5xrTAy7EbdmoCIU8',
        ],
    ];

    $any_success = false;
    $results = [];

    // --- 1. GUARDAR EN HISTORIAL UI ---
    try {
        $stmtHist = $conn->prepare("INSERT INTO user_notifications (cedula, title, message, url) VALUES (?, ?, ?, ?)");
        if ($stmtHist) {
            $stmtHist->bind_param("ssss", $cedula, $title, $body, $url);
            $stmtHist->execute();
            $stmtHist->close();
        }
    } catch (Exception $e) { error_log("Push Historial Error: " . $e->getMessage()); }

    // --- 2. OBTENER TODAS LAS SUSCRIPCIONES (WEB Y NATIVAS) ---
    $webSubscriptions = [];
    $nativeTokens = [];

    $stmt = $conn->prepare("SELECT endpoint, public_key, auth_token FROM push_subscriptions WHERE cedula = ?");
    $stmt->bind_param("s", $cedula); 
    $stmt->execute();
    $res = $stmt->get_result();

    while ($row = $res->fetch_assoc()) {
        if (strpos($row['endpoint'], 'native:') === 0) {
            // Es un token de la App Android
            $nativeTokens[] = str_replace('native:', '', $row['endpoint']);
        } else {
            // Es Web Push estándar
            $webSubscriptions[] = Subscription::create([
                'endpoint' => $row['endpoint'], 
                'publicKey' => $row['public_key'], 
                'authToken' => $row['auth_token'],
            ]);
        }
    }
    $stmt->close();

    // --- 3. COMPATIBILIDAD CON TABLA OBREROS (LEGACY) ---
    $stmt_fcm = $conn->prepare("SELECT fcm_token FROM OBREROS WHERE cedula = ? AND fcm_token IS NOT NULL");
    $stmt_fcm->bind_param("s", $cedula); 
    $stmt_fcm->execute();
    $res_fcm = $stmt_fcm->get_result();
    while ($row_fcm = $res_fcm->fetch_assoc()) {
        if (!in_array($row_fcm['fcm_token'], $nativeTokens)) {
            $nativeTokens[] = $row_fcm['fcm_token'];
        }
    }
    $stmt_fcm->close();

    // --- 4. EJECUTAR ENVÍOS WEB PUSH ---
    if (!empty($webSubscriptions)) {
        $webPush = new WebPush($auth);
        $payload = json_encode([
            'title' => $title, 
            'body' => $body, 
            'url' => $url,
            'icon' => '/assets/images/mono.png',
            'badge' => '/assets/images/mono.png'
        ]);
        foreach ($webSubscriptions as $subscription) {
            $webPush->queueNotification($subscription, $payload);
        }
        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) { 
                $any_success = true; 
                $results[] = "Web: OK"; 
                log_push_debug("WebPush Exitosa para cedula: $cedula");
            } else if ($report->isSubscriptionExpired()) {
                $endpoint = $report->getRequest()->getUri()->__toString();
                log_push_debug("WebPush Caducada (Eliminando): $endpoint");
                $del = $conn->prepare("DELETE FROM push_subscriptions WHERE endpoint = ?");
                $del->bind_param("s", $endpoint); $del->execute(); $del->close();
            } else {
                log_push_debug("WebPush Error: " . $report->getReason());
                error_log("WebPush Error: " . $report->getReason());
            }
        }
    }

    // --- 5. EJECUTAR ENVÍOS FCM V1 (APP NATIVA) ---
    if (!empty($nativeTokens)) {
        $accessToken = getGoogleAccessToken();
        if ($accessToken) {
            foreach ($nativeTokens as $token) {
                if (empty($token)) continue;
                $fcm_payload = [
                    'message' => [
                        'token' => $token,
                        'notification' => ['title' => $title, 'body' => $body],
                        'data' => [
                            'title' => $title,
                            'body' => $body,
                            'url' => $url
                        ],
                        'android' => [
                            'notification' => ['icon' => 'ic_notification_icon', 'color' => '#00d0f0']
                        ]
                    ]
                ];

                $ch = curl_init("https://fcm.googleapis.com/v1/projects/pastoresalvarez/messages:send");
                curl_setopt_array($ch, [
                    CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER => [
                        'Authorization: Bearer ' . $accessToken,
                        'Content-Type: application/json'
                    ],
                    CURLOPT_POSTFIELDS => json_encode($fcm_payload)
                ]);
                $response = curl_exec($ch);
                $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($http_code === 200) { 
                    $any_success = true; 
                    $results[] = "App: OK"; 
                    log_push_debug("FCM v1 Exitosa para cedula $cedula. Token: " . substr($token, 0, 10) . "...");
                } else { 
                    log_push_debug("FCM v1 ERROR ($http_code) - Cédula: $cedula. Respuesta: $response");
                    error_log("FCM v1 Error ($http_code) for token $token: $response"); 
                    // Si el token no es válido, podríamos considerar eliminarlo de la DB
                    if ($http_code === 404 || $http_code === 410) {
                        $full_endpoint = 'native:' . $token;
                        $conn->query("DELETE FROM push_subscriptions WHERE endpoint = '$full_endpoint'");
                    }
                }
            }
        }
    }

    return ['success' => $any_success, 'message' => $any_success ? 'Enviado.' : 'Fallo.', 'details' => $results];
}
?>