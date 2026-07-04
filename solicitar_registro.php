<?php
// solicitar_registro.php
// Script temporal fuera de la estructura para fácil borrado.
// Envía un mensaje manual a cada obrero para que agregue el número.

require_once __DIR__ . '/includes/db_connection.php';
require_once __DIR__ . '/api/whatsapp/whatsapp_helper.php';

// Manejo de envío individual vía AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'enviar') {
    header('Content-Type: application/json');

    $cedula = $_POST['cedula'] ?? '';
    $nombre = $_POST['nombre'] ?? '';
    $telefono = $_POST['telefono'] ?? '';

    if (empty($cedula) || empty($nombre) || empty($telefono)) {
        echo json_encode(['success' => false, 'message' => 'Datos incompletos.']);
        exit;
    }

    // Limpiar el nombre para usar solo el primer nombre de forma cercana
    $primerNombre = explode(' ', trim($nombre))[0];

    // Construir el mensaje exacto solicitado
    $mensaje = "Bendiciones {$primerNombre} 👋, este es el nuevo número de la App de la Red Alvarez, es importante lo registres en tus contactos 📲 para que funcione correctamente 🙏.\n\n¿Me confirmas que lo agregaste? 👍";

    // Enviar mensaje usando el helper existente
    $res = enviarMensajeWhatsApp($telefono, $mensaje);

    if ($res['success']) {
        echo json_encode(['success' => true, 'message' => 'Mensaje enviado con éxito.']);
    } else {
        echo json_encode(['success' => false, 'message' => $res['message'] ?? 'Error desconocido al enviar.']);
    }
    exit;
}

// Acción para vaciar el historial vía AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'vaciar_historial') {
    header('Content-Type: application/json');
    if ($conn->query("TRUNCATE TABLE mensajes_whatsapp")) {
        echo json_encode(['success' => true, 'message' => 'Historial vaciado con éxito (TRUNCATE).']);
    } else {
        // Alternativa si falla por claves foráneas
        if ($conn->query("DELETE FROM mensajes_whatsapp")) {
            echo json_encode(['success' => true, 'message' => 'Historial vaciado con éxito (DELETE).']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error: ' . $conn->error]);
        }
    }
    exit;
}

// Obtener lista de obreros activos con teléfono
$sql = "SELECT O.cedula, A.nombre, A.apellido, A.telefono 
        FROM OBREROS O 
        JOIN ALMAS A ON O.cedula = A.cedula 
        WHERE O.activo = 1 AND A.telefono IS NOT NULL AND A.telefono != '' 
        ORDER BY A.nombre ASC";
$result = $conn->query($sql);

$obreros = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        // Normalizar teléfono para confrontar con el historial
        $phone_normalized = normalizeVEPhone($row['telefono']);
        $obreros[] = [
            'cedula' => $row['cedula'],
            'nombre' => $row['nombre'] . ' ' . $row['apellido'],
            'primer_nombre' => explode(' ', trim($row['nombre']))[0],
            'telefono' => $row['telefono'],
            'telefono_normalizado' => $phone_normalized,
            'enviado' => false // Se verificará abajo
        ];
    }
}

// Consultar teléfonos a los que ya se les ha enviado mensajes para marcarlos como enviados
$enviados = [];
$sql_history = "SELECT DISTINCT phone FROM mensajes_whatsapp";
$res_history = $conn->query($sql_history);
if ($res_history) {
    while ($row = $res_history->fetch_assoc()) {
        $enviados[$row['phone']] = true;
    }
}

// Marcar los obreros que ya tienen registro de envío
foreach ($obreros as &$obrero) {
    if (isset($enviados[$obrero['telefono_normalizado']])) {
        $obrero['enviado'] = true;
    }
}
unset($obrero);
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro de WhatsApp - Obreros</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-color: #0b0f19;
            --card-bg: rgba(20, 30, 55, 0.6);
            --text-color: #f3f4f6;
            --accent-color: #2563eb;
            --accent-hover: #1d4ed8;
            --success-color: #10b981;
            --border-color: rgba(255, 255, 255, 0.1);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Outfit', sans-serif;
            background-color: var(--bg-color);
            color: var(--text-color);
            min-height: 100vh;
            padding: 2rem 1rem;
            background-image: radial-gradient(circle at top right, rgba(37, 99, 235, 0.15), transparent 400px),
                radial-gradient(circle at bottom left, rgba(16, 185, 129, 0.1), transparent 400px);
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
        }

        header {
            text-align: center;
            margin-bottom: 2.5rem;
        }

        h1 {
            font-size: 2.2rem;
            font-weight: 700;
            background: linear-gradient(to right, #60a5fa, #34d399);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 0.5rem;
        }

        p.subtitle {
            color: #9ca3af;
            font-size: 1rem;
        }

        .card {
            background: var(--card-bg);
            backdrop-filter: blur(12px);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            margin-bottom: 2rem;
        }

        .preview-box {
            background: rgba(0, 0, 0, 0.2);
            border-left: 4px solid var(--accent-color);
            padding: 1rem;
            border-radius: 4px 8px 8px 4px;
            margin-top: 1rem;
            font-style: italic;
            color: #d1d5db;
            white-space: pre-wrap;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border-color);
            padding: 1rem;
            border-radius: 12px;
            text-align: center;
        }

        .stat-card h3 {
            font-size: 0.9rem;
            color: #9ca3af;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 0.25rem;
        }

        .stat-card p {
            font-size: 1.8rem;
            font-weight: 700;
        }

        /* Buscador */
        .search-bar {
            width: 100%;
            padding: 0.8rem 1.2rem;
            border-radius: 10px;
            border: 1px solid var(--border-color);
            background: rgba(255, 255, 255, 0.05);
            color: white;
            font-size: 1rem;
            margin-bottom: 1.5rem;
            outline: none;
            transition: all 0.3s ease;
        }

        .search-bar:focus {
            border-color: var(--accent-color);
            box-shadow: 0 0 10px rgba(37, 99, 235, 0.2);
        }

        /* Lista de Obreros */
        .obreros-list {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .obrero-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid var(--border-color);
            padding: 1rem 1.5rem;
            border-radius: 12px;
            transition: all 0.2s ease;
        }

        .obrero-item:hover {
            background: rgba(255, 255, 255, 0.04);
            border-color: rgba(255, 255, 255, 0.15);
        }

        .obrero-info h4 {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 0.2rem;
        }

        .obrero-info p {
            font-size: 0.9rem;
            color: #9ca3af;
        }

        .btn {
            font-family: inherit;
            font-weight: 600;
            padding: 0.6rem 1.2rem;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-primary {
            background-color: var(--accent-color);
            color: white;
        }

        .btn-primary:hover:not(:disabled) {
            background-color: var(--accent-hover);
        }

        .btn-success {
            background-color: rgba(16, 185, 129, 0.15);
            color: var(--success-color);
            border: 1px solid rgba(16, 185, 129, 0.3);
            cursor: default;
        }

        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        /* Toast de notificacion */
        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            padding: 1rem 1.5rem;
            border-radius: 10px;
            background: #1f2937;
            color: white;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
            border-left: 4px solid var(--accent-color);
            transform: translateY(150%);
            transition: transform 0.3s ease;
            z-index: 1000;
        }

        .toast.show {
            transform: translateY(0);
        }

        .toast.success {
            border-left-color: var(--success-color);
        }

        .toast.error {
            border-left-color: #ef4444;
        }
    </style>
</head>

<body>

    <div class="container">
        <header>
            <h1>Invitación de Registro a Obreros</h1>
            <p class="subtitle">Envía de forma manual el mensaje de invitación para que registren el nuevo número.</p>
        </header>

        <div class="card">
            <h3>Vista Previa del Mensaje</h3>
            <div class="preview-box">Bendiciones <strong>{Nombre}</strong> 👋, este es el nuevo número de la App de la
                Red Alvarez, es importante lo registres en tus contactos 📲 para que funcione correctamente 🙏.

                ¿Me confirmas que lo agregaste? 👍</div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <h3>Total Obreros</h3>
                <p><?php echo count($obreros); ?></p>
            </div>
            <div class="stat-card">
                <h3>Mensaje Enviado / Chat Iniciado</h3>
                <p id="stat-sent"><?php echo count(array_filter($obreros, function ($o) {
                    return $o['enviado']; })); ?>
                </p>
            </div>
            <div class="stat-card">
                <h3>Pendientes</h3>
                <p id="stat-pending">
                    <?php echo count(array_filter($obreros, function ($o) {
                        return !$o['enviado']; })); ?></p>
            </div>
        </div>

        <input type="text" id="search" class="search-bar" placeholder="Buscar obrero por nombre o teléfono...">

        <div class="obreros-list">
            <?php foreach ($obreros as $obrero): ?>
                <div class="obrero-item" data-nombre="<?php echo htmlspecialchars(strtolower($obrero['nombre'])); ?>"
                    data-telefono="<?php echo htmlspecialchars($obrero['telefono']); ?>">
                    <div class="obrero-info">
                        <h4><?php echo htmlspecialchars($obrero['nombre']); ?></h4>
                        <p>Teléfono: <?php echo htmlspecialchars($obrero['telefono']); ?></p>
                    </div>
                    <div class="obrero-action">
                        <?php if ($obrero['enviado']): ?>
                            <button class="btn btn-success" disabled>
                                ✓ Mensaje Enviado
                            </button>
                        <?php else: ?>
                            <button class="btn btn-primary"
                                onclick="enviarMensaje(this, '<?php echo htmlspecialchars($obrero['cedula']); ?>', '<?php echo htmlspecialchars(addslashes($obrero['primer_nombre'])); ?>', '<?php echo htmlspecialchars($obrero['telefono']); ?>')">
                                Enviar Invitación
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div id="toast" class="toast"></div>

    <script>
        // Buscador interactivo
        document.getElementById('search').addEventListener('input', function (e) {
            const query = e.target.value.toLowerCase();
            const items = document.querySelectorAll('.obrero-item');

            items.forEach(item => {
                const nombre = item.getAttribute('data-nombre');
                const telefono = item.getAttribute('data-telefono');
                if (nombre.includes(query) || telefono.includes(query)) {
                    item.style.display = 'flex';
                } else {
                    item.style.display = 'none';
                }
            });
        });

        // Función para mostrar alertas toast
        function showToast(message, type = 'success') {
            const toast = document.getElementById('toast');
            toast.textContent = message;
            toast.className = 'toast ' + type + ' show';

            setTimeout(() => {
                toast.className = 'toast';
            }, 4000);
        }

        // Envío AJAX
        function enviarMensaje(btn, cedula, nombre, telefono) {
            // Deshabilitar botón durante el envío
            btn.disabled = true;
            btn.textContent = 'Enviando...';

            const formData = new FormData();
            formData.append('action', 'enviar');
            formData.append('cedula', cedula);
            formData.append('nombre', nombre);
            formData.append('telefono', telefono);

            fetch('solicitar_registro.php', {
                method: 'POST',
                body: formData
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showToast('Mensaje enviado con éxito a ' + nombre, 'success');

                        // Cambiar botón a estado completado
                        btn.className = 'btn btn-success';
                        btn.textContent = '✓ Mensaje Enviado';
                        btn.onclick = null;

                        // Actualizar contadores
                        const sentEl = document.getElementById('stat-sent');
                        const pendingEl = document.getElementById('stat-pending');

                        sentEl.textContent = parseInt(sentEl.textContent) + 1;
                        pendingEl.textContent = parseInt(pendingEl.textContent) - 1;
                    } else {
                        showToast('Error: ' + data.message, 'error');
                        btn.disabled = false;
                        btn.textContent = 'Enviar Invitación';
                    }
                })
                .catch(error => {
                    showToast('Error de conexión al servidor.', 'error');
                    btn.disabled = false;
                    btn.textContent = 'Enviar Invitación';
                    console.error(error);
                });
        }
    </script>

</body>

</html>