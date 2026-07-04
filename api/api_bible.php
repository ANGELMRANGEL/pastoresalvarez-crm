<?php
// /Volumes/MacMini Dock/Webs/pastoresalvarez.com/api_bible.php

// 1. Configuración de Errores
ini_set('display_errors', 0);
error_reporting(E_ALL);

register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && ($error['type'] === E_ERROR || $error['type'] === E_PARSE)) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Error Fatal PHP', 'details' => $error['message']]);
    }
});

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

// 2. Conexión a Base de Datos
$servername = getenv('DB_HOST') ?: "localhost"; 
$username = getenv('DB_USER') ?: "xmylirlopk_sv";
$password = getenv('DB_PASS') ?: "Jesucristo8812$$$";
$dbname = getenv('DB_NAME') ?: "xmylirlopk_sv";

// Tu clave oficial de la captura de pantalla
$api_key = 'y50ez5VwbW4zKIwKISlLWMW6DkQZRIr0iqA7Fo9chQHzlLYi';
$version_id = '149';

$conn = new mysqli($servername, $username, $password, $dbname);

if (!$conn->connect_error) {
    $conn->set_charset("utf8mb4");
    $sql = "SELECT meta_key, meta_value FROM inicio_config WHERE meta_key IN ('yv_api_key', 'yv_version_id')";
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if ($row['meta_key'] === 'yv_api_key' && !empty($row['meta_value'])) {
                $api_key = $row['meta_value'];
            }
            if ($row['meta_key'] === 'yv_version_id' && !empty($row['meta_value'])) {
                $version_id = $row['meta_value'];
            }
        }
    }
    $conn->close();
}

$usfm = $_GET['usfm'] ?? '';

// --- FASE 1: VERSÍCULO DEL DÍA (Basado en documentación oficial) ---
if (empty($usfm)) {
    $day_of_year = date('z') + 1;
    $vod_url = "https://api.youversion.com/v1/verse_of_the_days/{$day_of_year}";
    
    $ch_vod = curl_init();
    curl_setopt($ch_vod, CURLOPT_URL, $vod_url);
    curl_setopt($ch_vod, CURLOPT_RETURNTRANSFER, true);
    curl_group_headers($ch_vod, $api_key); // Función auxiliar para headers
    
    $vod_response = curl_exec($ch_vod);
    $vod_http_code = curl_getinfo($ch_vod, CURLINFO_HTTP_CODE);
    curl_close($ch_vod);

    if ($vod_http_code === 200) {
        $vod_data = json_decode($vod_response, true);
        // Según docs: { "day": X, "passage_id": "USFM" }
        $usfm = $vod_data['passage_id'] ?? '';
    }
}

if (empty($usfm)) { $usfm = 'PSA.23.1'; }

// --- FASE 3: OBTENER EL TEXTO DEL VERSÍCULO ---
$url = "https://api.youversion.com/v1/bibles/{$version_id}/passages/{$usfm}";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_group_headers($ch, $api_key);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code === 200) {
    $data = json_decode($response, true);
    // Verificación flexible de la respuesta de pasaje
    $content = $data['content'] ?? $data['data']['content'] ?? '';
    $reference = $data['reference'] ?? $data['data']['reference'] ?? $usfm;
    
    if ($content) {
        echo json_encode(['content' => $content, 'reference' => $reference]);
        exit;
    }
}

// Fallback a Bible-API si YouVersion falla (Manteniendo tu lógica original)
// ... (Aquí sigue tu código de Bible-API que ya tenías) ...

// Función auxiliar para no repetir configuración de Curl
function curl_group_headers($ch, $key) {
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "X-YouVersion-App-Key: $key",
        "Accept: application/json",
        "Accept-Language: es"
    ]);
    curl_setopt($ch, CURLOPT_USERAGENT, 'RedAlvarezApp/1.0');
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
}
?>