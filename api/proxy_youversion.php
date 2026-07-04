<?php
// /Volumes/MacMini Dock/Webs/pastoresalvarez.com/api/proxy_youversion.php
// Verificación de sistema: Archivo cargado correctamente.

// Asegurar que no se impriman errores HTML que rompan el JSON
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

// Incluir conexión para leer la configuración (API Key) desde la base de datos
// Usamos __DIR__ para asegurar la ruta correcta sin importar desde dónde se llame
$db_path = __DIR__ . '/../includes/db_connection.php';

if (file_exists($db_path)) {
    // Usamos include en lugar de require para manejar el error nosotros mismos si falla
    include $db_path;
} else {
    // Si no encuentra el archivo, devolvemos un error JSON controlado
    http_response_code(500);
    echo json_encode(['error' => 'No se encontró el archivo de conexión', 'path' => $db_path]);
    exit;
}

$usfm = $_GET['usfm'] ?? '';

if (empty($usfm)) {
    http_response_code(400);
    echo json_encode(['error' => 'Falta el parámetro USFM']);
    exit;
}

// Valores por defecto (los mismos que tenías en index.php)
$api_key = 'y50ez5VwbW4zKIwKISLLWMW6DkQZRIr0iqA7Fo9chQHzlLYi';
$version_id = '149';

// Intentar obtener configuración actualizada de la base de datos
if (isset($conn) && !$conn->connect_error) {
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
}

// URL de la API de YouVersion
$url = "https://developers.youversion.com/3.0/bibles/{$version_id}/verses/{$usfm}";

// Iniciar cURL
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "X-YouVersion-Developer-Token: $api_key",
    "Accept: application/json",
    "Accept-Language: es"
]);
// Desactivar verificación SSL temporalmente si estás en localhost y tienes problemas de certificados
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true); // Seguir redirecciones si las hay

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

if ($http_code !== 200) {
    // No forzamos el código de error HTTP al navegador para que el JS pueda leer el JSON de error
    // http_response_code($http_code); 
    // Si falla, devolvemos un JSON válido con el error para que el JS lo detecte
    echo json_encode(['error' => 'Error en API externa', 'details' => $response, 'curl_error' => $curl_error]);
} else {
    echo $response;
}
?>