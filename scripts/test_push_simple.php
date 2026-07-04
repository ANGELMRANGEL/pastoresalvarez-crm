<?php
// test_push_simple.php
// Habilitar reporte de errores para depuración
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Incluir archivos necesarios
// Ajusta las rutas si mueves este archivo de la raíz
require_once 'includes/db_connection.php';
require_once 'app/api/push_helper.php';

$userId = $_GET['user_id'] ?? null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Push Notification</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; padding: 20px; max-width: 500px; margin: 0 auto; background-color: #f4f4f9; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        h2 { margin-top: 0; color: #333; }
        label { display: block; margin-bottom: 5px; font-weight: bold; color: #555; }
        input[type="text"] { width: 100%; padding: 10px; margin-bottom: 15px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }
        button { background-color: #003764; color: white; border: none; padding: 10px 15px; border-radius: 4px; cursor: pointer; width: 100%; font-size: 16px; }
        button:hover { background-color: #0056b3; }
        .result { margin-top: 20px; padding: 15px; border-radius: 4px; }
        .success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        pre { white-space: pre-wrap; word-wrap: break-word; font-size: 0.9em; margin-top: 10px; }
    </style>
</head>
<body>
    <div class="card">
        <h2>🔔 Prueba de Notificación Push</h2>
        <p>Envía una notificación de prueba a un usuario para verificar la configuración VAPID y el Service Worker.</p>
        
        <form method="GET">
            <label for="user_id">Cédula del Usuario:</label>
            <input type="text" id="user_id" name="user_id" value="<?php echo htmlspecialchars($userId ?? ''); ?>" placeholder="Ej: 12345678" required>
            <button type="submit">Enviar Prueba</button>
        </form>

        <?php if ($userId): ?>
            <div class="result <?php echo isset($result) && !$result['success'] ? 'error' : ''; ?>">
                <?php
                // Datos de la notificación de prueba
                $title = "¡Hola! 👋";
                $body = "Esta es una prueba enviada desde el servidor a las " . date('H:i:s') . ". Si lees esto, ¡funciona!";
                $url = '/app/seguimiento.html';

                echo "<strong>Procesando envío para:</strong> " . htmlspecialchars($userId) . "<br>";

                // Intentar enviar
                try {
                    if (isset($conn)) {
                        $result = sendPushNotification($conn, $userId, $title, $body, $url);
                        
                        if ($result['success']) {
                            echo "<div class='success' style='margin-top:10px; padding:10px;'>";
                            echo "<strong>✅ Éxito:</strong> La notificación fue enviada al servicio push.";
                            echo "<br><small>Detalles:<br>• " . implode('<br>• ', $result['details']) . "</small>";
                            echo "</div>";
                        } else {
                            echo "<div class='error' style='margin-top:10px; padding:10px;'>";
                            echo "<strong>❌ Error:</strong> " . htmlspecialchars($result['message']);
                            echo "</div>";
                        }
                    } else {
                        echo "<div class='error'>Error: No hay conexión a la base de datos.</div>";
                    }
                } catch (Exception $e) {
                    echo "<div class='error'><strong>Excepción:</strong> " . htmlspecialchars($e->getMessage()) . "</div>";
                }
                ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>