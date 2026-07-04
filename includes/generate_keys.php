<?php
require_once '../vendor/autoload.php';

use Minishlink\WebPush\VAPID;

try {
    $keys = VAPID::createVapidKeys();
    echo "<h3>Claves VAPID Generadas (Copia y pega esto en tu configuración):</h3>";
    echo "<strong>Public Key:</strong> " . $keys['publicKey'] . "<br>";
    echo "<strong>Private Key:</strong> " . $keys['privateKey'] . "<br>";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
