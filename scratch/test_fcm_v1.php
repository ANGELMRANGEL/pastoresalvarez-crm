<?php
// scratch/test_fcm_v1.php
require_once __DIR__ . '/../app/api/push/push_helper.php';

echo "--- INICIANDO DIAGNÓSTICO DE NOTIFICACIONES ---\n";

// 1. Probar obtención de Token de Google
echo "1. Solicitando Access Token a Google... ";
$token = getGoogleAccessToken();

if ($token) {
    echo "✅ ÉXITO\n";
    echo "Token generado correctamente (vencimiento en 1 hora).\n";
} else {
    echo "❌ FALLO\n";
    echo "Revisa los logs de error del servidor.\n";
}

// 2. Verificar existencia de credenciales
echo "2. Verificando archivo de credenciales... ";
$jsonFile = __DIR__ . '/../includes/creds-firebase.json';
if (file_exists($jsonFile)) {
    echo "✅ LOCALIZADO\n";
} else {
    echo "❌ NO ENCONTRADO\n";
}

echo "--- FIN DEL DIAGNÓSTICO ---\n";
?>
