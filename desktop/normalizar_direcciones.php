<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

// Solo administradores o pastores
if (!in_array($_SESSION['role'] ?? '', ['Admin', 'Pastor', 'Pastora'])) {
    http_response_code(403);
    echo "Acceso denegado.";
    exit;
}

// Inicializar tabla staging si no existe
$conn->query("CREATE TABLE IF NOT EXISTS NORMALIZACION_DIRECCIONES (
    id INT AUTO_INCREMENT PRIMARY KEY,
    alma_id INT NOT NULL,
    domicilio_original VARCHAR(255) NULL,
    estado VARCHAR(45) NULL,
    municipio VARCHAR(45) NULL,
    sector VARCHAR(100) NULL,
    barrio_urb VARCHAR(45) NULL,
    av_calle VARCHAR(45) NULL,
    casa_apto VARCHAR(45) NULL,
    nro_casa_apto VARCHAR(50) NULL,
    estatus VARCHAR(20) DEFAULT 'Pendiente', -- 'Pendiente', 'Aprobado', 'Rechazado'
    fecha_procesado TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (alma_id) REFERENCES ALMAS(alma_id) ON DELETE CASCADE
)");

// Handler para peticiones AJAX
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    $action = $_GET['ajax'];
    
    if ($action === 'process') {
        $apiKey = $_POST['api_key'] ?? '';
        if (empty($apiKey)) {
            echo json_encode(['status' => 'error', 'message' => 'Falta la API Key de Gemini.']);
            exit;
        }
        
        // Obtener registros de ALMAS que tengan domicilio desordenado (o sector desordenado) pero que NO estén ya en NORMALIZACION_DIRECCIONES (como Pendiente o Aprobado)
        $query = "SELECT a.alma_id, a.nombre, a.apellido, 
                         COALESCE(NULLIF(TRIM(a.domicilio), ''), NULLIF(TRIM(a.sector), '')) AS domicilio 
                  FROM ALMAS a
                  LEFT JOIN NORMALIZACION_DIRECCIONES nd ON a.alma_id = nd.alma_id
                  WHERE (
                      (a.domicilio IS NOT NULL AND TRIM(a.domicilio) != '') 
                      OR (a.sector IS NOT NULL AND TRIM(a.sector) != '')
                  )
                  AND (a.estado IS NULL OR TRIM(a.estado) = '' OR a.municipio IS NULL OR TRIM(a.municipio) = '')
                  AND (nd.alma_id IS NULL OR nd.estatus = 'Rechazado')
                  LIMIT 5";
        $result = $conn->query($query);
        if (!$result) {
            echo json_encode(['status' => 'error', 'message' => 'Error de BD: ' . $conn->error]);
            exit;
        }
        
        $records = $result->fetch_all(MYSQLI_ASSOC);
        if (empty($records)) {
            echo json_encode(['status' => 'success', 'done' => true, 'processed' => 0, 'message' => 'Todos los registros ya están en la cola de revisión o normalizados.']);
            exit;
        }
        
        $processedCount = 0;
        $log = [];
        
        foreach ($records as $record) {
            $alma_id = $record['alma_id'];
            $nombre = $record['nombre'] . ' ' . $record['apellido'];
            $domicilio_original = $record['domicilio'];
            
            // Petición a Gemini
            $prompt = "Analiza esta dirección de Venezuela desordenada y extrae los campos estructurados correspondientes en formato JSON.
Dirección: \"$domicilio_original\"

INSTRUCCIONES IMPORTANTES DE GEOGRAFÍA:
1. La gran mayoría de estos registros pertenecen al estado Aragua (Venezuela), principalmente a ciudades como Maracay (municipio Girardot), El Limón (municipio Mario Briceño Iragorry), La Victoria (municipio José Félix Ribas), Cagua (municipio Sucre) o Turmero (municipio Santiago Mariño).
2. Si la dirección no especifica explícitamente el estado pero menciona sectores/barrios conocidos (ej. 'Lourdes', 'Caña de Azúcar', 'El Limón', 'La Victoria', 'Piñonal', 'San Jacinto', 'Montaña Fresca', 'Saman de Guere', 'El Viñedo', 'Loma Linda', 'La Mulera'), infiere y asume que el estado es 'Aragua'.
3. Los estados de Venezuela válidos para mapear son: Aragua, Carabobo, Distrito Capital, Miranda, Guárico. Si pertenece a otro estado o país, coloca \"Otro País\".

Los municipios válidos según cada estado son:
- Aragua: Girardot, Santiago Mariño, José Félix Ribas, San Casimiro, San Sebastián, Sucre, Urdaneta, Zamora, Libertador, José Ángel Lamas, Bolívar, Santos Michelena, Mario Briceño Iragorry, Tovar, Camatagua, José Rafael Revenga, Francisco Linares Alcántara, Ocumare de la Costa de Oro.
- Carabobo: Valencia, Puerto Cabello, Juan José Mora, Guacara, San Diego, Naguanagua, Carlos Arvelo, San Joaquín, Libertador, Diego Ibarra, Montalbán, Miranda, Bejuma, Los Guayos.
- Distrito Capital: Libertador.
- Miranda: Acevedo, Andrés Bello, Baruta, Brión, Buroz, Carrizal, Chacao, Cristóbal Rojas, El Hatillo, Guaicaipuro, Independencia, Lander, Los Salias, Páez, Paz Castillo, Pedro Gual, Plaza, Simón Bolívar, Sucre, Urdaneta, Zamora.
- Guárico: Juan Germán Roscio, Francisco de Miranda, Camaguán, Chaguaramas, El Socorro, José Félix Ribas, José Tadeo Monagas, Juan José Rondón, Julián Mellado, Leonardo Infante, Ortiz, Pedro Zaraza, San Gerónimo de Guayabal, San José de Guaribe, Santa María de Ipire.

Si el estado es \"Otro País\", el municipio debe ser \"Otro\".

Devuelve estrictamente un objeto JSON con el siguiente esquema:
{
  \"estado\": \"Nombre del estado exacto o 'Otro País'\",
  \"municipio\": \"Nombre del municipio exacto o 'Otro'\",
  \"sector\": \"Sector o urbanización si se menciona, sino vacío\",
  \"barrio_urb\": \"Barrio o urbanización específica si se menciona, sino vacío\",
  \"av_calle\": \"Avenida, calle o callejón si se menciona, sino vacío\",
  \"casa_apto\": \"'Casa' o 'Apto' según corresponda, o vacío\",
  \"nro_casa_apto\": \"Número de casa o apartamento si se menciona, sino vacío\"
}";

            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash:generateContent";
            
            $dataPayload = [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt]
                        ]
                    ]
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json'
                ]
            ];
            
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($dataPayload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $apiKey
            ]);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode !== 200) {
                $errData = json_decode($response, true);
                $errDetail = $errData['error']['message'] ?? $response;
                
                // Diagnosticar modelos disponibles
                $listUrl = "https://generativelanguage.googleapis.com/v1beta/models";
                $lch = curl_init($listUrl);
                curl_setopt($lch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($lch, CURLOPT_HTTPHEADER, [
                    'x-goog-api-key: ' . $apiKey
                ]);
                $listResp = curl_exec($lch);
                curl_close($lch);
                $listObj = json_decode($listResp, true);
                $availableModels = [];
                if (isset($listObj['models'])) {
                    foreach ($listObj['models'] as $m) {
                        $availableModels[] = str_replace('models/', '', $m['name']);
                    }
                }
                $modelsStr = !empty($availableModels) ? implode(', ', $availableModels) : 'Ninguno/Llave inválida';
                
                $log[] = "Error ID $alma_id ($nombre): API Gemini retornó HTTP $httpCode. Modelos disponibles: $modelsStr. (Detalle: $errDetail)";
                continue;
            }
            
            $responseObj = json_decode($response, true);
            $jsonText = $responseObj['candidates'][0]['content']['parts'][0]['text'] ?? '';
            $extractedData = json_decode($jsonText, true);
            
            if (!$extractedData) {
                $log[] = "Error ID $alma_id ($nombre): Respuesta inválida.";
                continue;
            }
            
            $estado = trim($extractedData['estado'] ?? '');
            $municipio = trim($extractedData['municipio'] ?? '');
            $sector = trim($extractedData['sector'] ?? '');
            $barrio_urb = trim($extractedData['barrio_urb'] ?? '');
            $av_calle = trim($extractedData['av_calle'] ?? '');
            $casa_apto = trim($extractedData['casa_apto'] ?? '');
            $nro_casa_apto = trim($extractedData['nro_casa_apto'] ?? '');
            
            // Eliminar rechazos anteriores si existen
            $conn->query("DELETE FROM NORMALIZACION_DIRECCIONES WHERE alma_id = $alma_id");
            
            // Insertar en la tabla staging/temporal
            $stmt = $conn->prepare("INSERT INTO NORMALIZACION_DIRECCIONES (alma_id, domicilio_original, estado, municipio, sector, barrio_urb, av_calle, casa_apto, nro_casa_apto, estatus) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pendiente')");
            $stmt->bind_param("issssssss", $alma_id, $domicilio_original, $estado, $municipio, $sector, $barrio_urb, $av_calle, $casa_apto, $nro_casa_apto);
            
            if ($stmt->execute()) {
                $log[] = "Extraído ID $alma_id ($nombre): Agregado a cola de revisión.";
                $processedCount++;
            } else {
                $log[] = "Error al insertar en cola ID $alma_id: " . $stmt->error;
            }
            $stmt->close();
        }
        
        echo json_encode([
            'status' => 'success',
            'done' => false,
            'processed' => count($records),
            'added' => $processedCount,
            'log' => $log
        ]);
        exit;
    }
    
    if ($action === 'get_pending') {
        $query = "SELECT nd.*, a.nombre, a.apellido 
                  FROM NORMALIZACION_DIRECCIONES nd
                  JOIN ALMAS a ON nd.alma_id = a.alma_id
                  WHERE nd.estatus = 'Pendiente'
                  ORDER BY nd.id ASC";
        $result = $conn->query($query);
        $pending = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        echo json_encode(['status' => 'success', 'data' => $pending]);
        exit;
    }
    
    if ($action === 'approve') {
        $id = (int)($_POST['id'] ?? 0);
        $estado = trim($_POST['estado'] ?? '');
        $municipio = trim($_POST['municipio'] ?? '');
        $sector = trim($_POST['sector'] ?? '');
        $barrio_urb = trim($_POST['barrio_urb'] ?? '');
        $av_calle = trim($_POST['av_calle'] ?? '');
        $casa_apto = trim($_POST['casa_apto'] ?? '');
        $nro_casa_apto = trim($_POST['nro_casa_apto'] ?? '');
        
        // Obtener el alma_id de la tabla temporal
        $res = $conn->query("SELECT alma_id FROM NORMALIZACION_DIRECCIONES WHERE id = $id");
        $row = $res ? $res->fetch_assoc() : null;
        if (!$row) {
            echo json_encode(['status' => 'error', 'message' => 'No se encontró el registro en la cola.']);
            exit;
        }
        $alma_id = $row['alma_id'];
        
        $conn->begin_transaction();
        
        // 1. Actualizar la tabla principal ALMAS
        $stmt1 = $conn->prepare("UPDATE ALMAS SET estado = ?, municipio = ?, sector = ?, barrio_urb = ?, av_calle = ?, casa_apto = ?, nro_casa_apto = ? WHERE alma_id = ?");
        $stmt1->bind_param("sssssssi", $estado, $municipio, $sector, $barrio_urb, $av_calle, $casa_apto, $nro_casa_apto, $alma_id);
        
        // 2. Marcar en la tabla temporal como Aprobado
        $stmt2 = $conn->prepare("UPDATE NORMALIZACION_DIRECCIONES SET estado = ?, municipio = ?, sector = ?, barrio_urb = ?, av_calle = ?, casa_apto = ?, nro_casa_apto = ?, estatus = 'Aprobado' WHERE id = ?");
        $stmt2->bind_param("sssssssi", $estado, $municipio, $sector, $barrio_urb, $av_calle, $casa_apto, $nro_casa_apto, $id);
        
        if ($stmt1->execute() && $stmt2->execute()) {
            $conn->commit();
            echo json_encode(['status' => 'success']);
        } else {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Error al guardar los datos: ' . $conn->error]);
        }
        $stmt1->close();
        $stmt2->close();
        exit;
    }
    
    if ($action === 'reject') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $conn->prepare("UPDATE NORMALIZACION_DIRECCIONES SET estatus = 'Rechazado' WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error al rechazar: ' . $conn->error]);
        }
        $stmt->close();
        exit;
    }
}

// Estadísticas
$statQuery = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN ((domicilio IS NOT NULL AND TRIM(domicilio) != '') OR (sector IS NOT NULL AND TRIM(sector) != '')) AND (estado IS NULL OR TRIM(estado) = '' OR municipio IS NULL OR TRIM(municipio) = '') THEN 1 ELSE 0 END) as pendientes_total
    FROM ALMAS";
$stats = $conn->query($statQuery)->fetch_assoc();

$stagingStats = $conn->query("SELECT 
    SUM(CASE WHEN estatus = 'Pendiente' THEN 1 ELSE 0 END) as cola_revision,
    SUM(CASE WHEN estatus = 'Aprobado' THEN 1 ELSE 0 END) as aprobados
    FROM NORMALIZACION_DIRECCIONES")->fetch_assoc();

$pendientes_de_ia = (int)$stats['pendientes_total'] - (int)$stagingStats['cola_revision'] - (int)$stagingStats['aprobados'];
if ($pendientes_de_ia < 0) $pendientes_de_ia = 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Normalización de Direcciones con IA</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #0f172a;
            color: #f1f5f9;
            margin: 0;
            padding: 40px;
            display: flex;
            justify-content: center;
        }
        .container {
            width: 100%;
            max-width: 1000px;
            background: rgba(30, 41, 59, 0.7);
            backdrop-filter: blur(10px);
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.05);
        }
        h2 { margin-top: 0; color: #38bdf8; }
        .stats-box { display: flex; gap: 20px; margin-bottom: 25px; }
        .stat-card {
            flex: 1;
            background: rgba(15, 23, 42, 0.6);
            padding: 15px;
            border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, 0.02);
            text-align: center;
        }
        .stat-card span {
            display: block;
            font-size: 24px;
            font-weight: 600;
            color: #38bdf8;
            margin-top: 5px;
        }
        .config-section {
            display: flex;
            gap: 15px;
            align-items: flex-end;
            background: rgba(15, 23, 42, 0.4);
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 30px;
        }
        .form-group { display: flex; flex-direction: column; gap: 8px; flex: 1; }
        label { font-weight: 600; color: #94a3b8; }
        input[type="password"] {
            padding: 12px;
            border-radius: 6px;
            border: 1px solid #334155;
            background-color: #0f172a;
            color: #f1f5f9;
            font-size: 16px;
        }
        button {
            padding: 12px 20px;
            border-radius: 6px;
            border: none;
            background: linear-gradient(135deg, #0284c7, #0369a1);
            color: white;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
        }
        button:hover { background: linear-gradient(135deg, #0369a1, #075985); }
        button:disabled { background: #475569; cursor: not-allowed; }
        
        .console-box {
            background-color: #020617;
            border: 1px solid #1e293b;
            border-radius: 6px;
            padding: 15px;
            height: 120px;
            overflow-y: auto;
            font-family: monospace;
            font-size: 12px;
            color: #a7f3d0;
            margin-bottom: 30px;
        }
        .console-line { margin-bottom: 4px; }
        .console-line.error { color: #f87171; }
        
        /* Review Queue Styling */
        .queue-title { margin-top: 30px; margin-bottom: 15px; color: #38bdf8; border-bottom: 1px solid #334155; padding-bottom: 8px; }
        .review-card {
            background: rgba(15, 23, 42, 0.7);
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        .review-header { display: flex; justify-content: space-between; font-weight: 600; color: #38bdf8; }
        .original-address { background: #0f172a; padding: 10px; border-radius: 6px; border-left: 4px solid #0284c7; font-style: italic; }
        .edit-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
        .edit-group { display: flex; flex-direction: column; gap: 5px; }
        .edit-group label { font-size: 12px; color: #94a3b8; }
        .edit-group input, .edit-group select {
            padding: 8px;
            border-radius: 4px;
            border: 1px solid #475569;
            background: #0f172a;
            color: #f1f5f9;
        }
        .actions-row { display: flex; gap: 10px; justify-content: flex-end; }
        .btn-approve { background: #10b981; }
        .btn-approve:hover { background: #059669; }
        .btn-reject { background: #ef4444; }
        .btn-reject:hover { background: #dc2626; }
        
        .back-link { display: inline-block; margin-top: 20px; color: #94a3b8; text-decoration: none; }
        .back-link:hover { color: #38bdf8; }
    </style>
</head>
<body>
<div class="container">
    <h2>Normalización de Direcciones con IA</h2>
    <p>Paso 1: La IA procesa y extrae los datos desordenados a una tabla temporal. Paso 2: Revisa y aprueba aquí los resultados.</p>
    
    <div class="stats-box">
        <div class="stat-card">
            Pendientes de IA
            <span id="stat-ia-pendientes"><?php echo number_format($pendientes_de_ia); ?></span>
        </div>
        <div class="stat-card">
            Cola de Revisión
            <span id="stat-revision"><?php echo number_format($stagingStats['cola_revision'] ?? 0); ?></span>
        </div>
        <div class="stat-card">
            Aprobadas/Aplicadas
            <span><?php echo number_format($stagingStats['aprobados'] ?? 0); ?></span>
        </div>
    </div>

    <div class="config-section">
        <div class="form-group">
            <label for="gemini-api-key">Gemini API Key</label>
            <input type="password" id="gemini-api-key" placeholder="Pega tu API Key de Gemini aquí...">
        </div>
        <button id="start-btn" onclick="startProcessing()" <?php echo $pendientes_de_ia == 0 ? 'disabled' : ''; ?>>Extraer con IA</button>
    </div>

    <div class="console-box" id="console">
        <div class="console-line">> Cola lista para extraer direcciones con Gemini...</div>
    </div>

    <h3 class="queue-title">Cola de Aprobación Manual</h3>
    <div id="review-queue-container">
        <!-- Tarjetas de revisión cargadas por JS -->
        <p style="color: #94a3b8; font-style: italic;">Cargando cola de revisión...</p>
    </div>

    <a href="dashboard.php" class="back-link">← Volver al Dashboard</a>
</div>

<script>
    const estadosVenezuela = {
        "Aragua": ["Girardot", "Santiago Mariño", "José Félix Ribas", "San Casimiro", "San Sebastián", "Sucre", "Urdaneta", "Zamora", "Libertador", "José Ángel Lamas", "Bolívar", "Santos Michelena", "Mario Briceño Iragorry", "Tovar", "Camatagua", "José Rafael Revenga", "Francisco Linares Alcántara", "Ocumare de la Costa de Oro"],
        "Carabobo": ["Valencia", "Puerto Cabello", "Juan José Mora", "Guacara", "San Diego", "Naguanagua", "Carlos Arvelo", "San Joaquín", "Libertador", "Diego Ibarra", "Montalbán", "Miranda", "Bejuma", "Los Guayos"],
        "Distrito Capital": ["Libertador"],
        "Miranda": ["Acevedo", "Andrés Bello", "Baruta", "Brión", "Buroz", "Carrizal", "Chacao", "Cristóbal Rojas", "El Hatillo", "Guaicaipuro", "Independencia", "Lander", "Los Salias", "Páez", "Paz Castillo", "Pedro Gual", "Plaza", "Simón Bolívar", "Sucre", "Urdaneta", "Zamora"],
        "Guárico": ["Juan Germán Roscio", "Francisco de Miranda", "Camaguán", "Chaguaramas", "El Socorro", "José Félix Ribas", "José Tadeo Monagas", "Juan José Rondón", "Julián Mellado", "Leonardo Infante", "Ortiz", "Pedro Zaraza", "San Gerónimo de Guayabal", "San José de Guaribe", "Santa María de Ipire"]
    };

    let isProcessing = false;
    let pendingIA = <?php echo $pendientes_de_ia; ?>;

    document.addEventListener('DOMContentLoaded', () => {
        loadReviewQueue();
    });

    function logToConsole(message, type = '') {
        const consoleEl = document.getElementById('console');
        const line = document.createElement('div');
        line.className = 'console-line ' + type;
        line.textContent = `[${new Date().toLocaleTimeString()}] ${message}`;
        consoleEl.appendChild(line);
        consoleEl.scrollTop = consoleEl.scrollHeight;
    }

    function startProcessing() {
        const apiKey = document.getElementById('gemini-api-key').value.trim();
        if (!apiKey) {
            alert('Por favor introduce tu API Key.');
            return;
        }
        isProcessing = true;
        document.getElementById('start-btn').disabled = true;
        logToConsole('Extrayendo direcciones con Gemini...', 'success');
        processBatch(apiKey);
    }

    function processBatch(apiKey) {
        if (!isProcessing) return;
        const formData = new FormData();
        formData.append('api_key', apiKey);
        
        fetch('normalizar_direcciones.php?ajax=process', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'error') {
                logToConsole('ERROR: ' + data.message, 'error');
                stopProcessing();
                return;
            }
            if (data.done) {
                logToConsole('FINALIZADO: ' + data.message, 'success');
                stopProcessing();
                loadReviewQueue();
                return;
            }
            if (data.log) {
                data.log.forEach(msg => logToConsole(msg, msg.includes('Error') ? 'error' : ''));
            }
            
            pendingIA -= data.processed;
            if (pendingIA < 0) pendingIA = 0;
            document.getElementById('stat-ia-pendientes').textContent = pendingIA;
            
            loadReviewQueue();
            
            if (pendingIA === 0) {
                logToConsole('Listo. No quedan más direcciones pendientes de IA.', 'success');
                stopProcessing();
            } else {
                setTimeout(() => processBatch(apiKey), 1000);
            }
        })
        .catch(e => {
            logToConsole('ERROR DE CONEXIÓN: ' + e, 'error');
            stopProcessing();
        });
    }

    function stopProcessing() {
        isProcessing = false;
        document.getElementById('start-btn').disabled = pendingIA === 0;
    }

    function loadReviewQueue() {
        fetch('normalizar_direcciones.php?ajax=get_pending')
        .then(r => r.json())
        .then(data => {
            const container = document.getElementById('review-queue-container');
            document.getElementById('stat-revision').textContent = data.data.length;
            
            if (data.data.length === 0) {
                container.innerHTML = '<p style="color: #94a3b8; font-style: italic;">No hay registros pendientes de revisión en este momento.</p>';
                return;
            }
            
            let html = '';
            data.data.forEach(item => {
                html += `
                <div class="review-card" id="card-${item.id}">
                    <div class="review-header">
                        <span>ID Alma: ${item.alma_id} — ${item.nombre} ${item.apellido}</span>
                    </div>
                    <div class="original-address">
                        <strong>Dirección Original:</strong> "${item.domicilio_original}"
                    </div>
                    <div class="edit-grid">
                        <div class="edit-group">
                            <label>Estado</label>
                            <select id="est-${item.id}" onchange="onEstadoChange(${item.id})">
                                <option value="">Estado...</option>
                                ${Object.keys(estadosVenezuela).map(est => `<option value="${est}" ${item.estado === est ? 'selected' : ''}>${est}</option>`).join('')}
                                <option value="Otro País" ${item.estado === 'Otro País' ? 'selected' : ''}>Otro País</option>
                            </select>
                        </div>
                        <div class="edit-group">
                            <label>Municipio</label>
                            <select id="mun-${item.id}">
                                <option value="">Municipio...</option>
                            </select>
                        </div>
                        <div class="edit-group">
                            <label>Sector</label>
                            <input type="text" id="sec-${item.id}" value="${item.sector || ''}">
                        </div>
                        <div class="edit-group">
                            <label>Barrio/Urb</label>
                            <input type="text" id="bar-${item.id}" value="${item.barrio_urb || ''}">
                        </div>
                        <div class="edit-group">
                            <label>Av/Calle</label>
                            <input type="text" id="avc-${item.id}" value="${item.av_calle || ''}">
                        </div>
                        <div class="edit-group">
                            <label>Casa/Apto</label>
                            <select id="viv-${item.id}">
                                <option value="">Seleccione...</option>
                                <option value="Casa" ${item.casa_apto === 'Casa' ? 'selected' : ''}>Casa</option>
                                <option value="Apto" ${item.casa_apto === 'Apto' ? 'selected' : ''}>Apto</option>
                            </select>
                        </div>
                        <div class="edit-group">
                            <label>Nro Casa/Apto</label>
                            <input type="text" id="nro-${item.id}" value="${item.nro_casa_apto || ''}">
                        </div>
                    </div>
                    <div class="actions-row">
                        <button class="btn-reject" onclick="rejectItem(${item.id})">Rechazar</button>
                        <button class="btn-approve" onclick="approveItem(${item.id})">Aprobar y Aplicar</button>
                    </div>
                </div>
                `;
            });
            container.innerHTML = html;
            
            // Cargar los municipios iniciales para cada tarjeta
            data.data.forEach(item => {
                onEstadoChange(item.id, item.municipio);
            });
        });
    }

    function onEstadoChange(id, selectedMuni = '') {
        const estVal = document.getElementById(`est-${id}`).value;
        const munSelect = document.getElementById(`mun-${id}`);
        munSelect.innerHTML = '<option value="">Municipio...</option>';
        
        let munis = [];
        if (estadosVenezuela[estVal]) {
            munis = estadosVenezuela[estVal];
        } else if (estVal === 'Otro País') {
            munis = ['Otro'];
        }
        
        munis.forEach(m => {
            const opt = document.createElement('option');
            opt.value = m;
            opt.textContent = m;
            if (m === selectedMuni) opt.selected = true;
            munSelect.appendChild(opt);
        });
    }

    function approveItem(id) {
        const card = document.getElementById(`card-${id}`);
        const formData = new FormData();
        formData.append('id', id);
        formData.append('estado', document.getElementById(`est-${id}`).value);
        formData.append('municipio', document.getElementById(`mun-${id}`).value);
        formData.append('sector', document.getElementById(`sec-${id}`).value);
        formData.append('barrio_urb', document.getElementById(`bar-${id}`).value);
        formData.append('av_calle', document.getElementById(`avc-${id}`).value);
        formData.append('casa_apto', document.getElementById(`viv-${id}`).value);
        formData.append('nro_casa_apto', document.getElementById(`nro-${id}`).value);
        
        fetch('normalizar_direcciones.php?ajax=approve', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                card.style.transition = 'all 0.5s';
                card.style.opacity = '0';
                card.style.transform = 'scale(0.9)';
                setTimeout(() => {
                    card.remove();
                    loadReviewQueue();
                }, 500);
            } else {
                alert('Error: ' + data.message);
            }
        });
    }

    function rejectItem(id) {
        const card = document.getElementById(`card-${id}`);
        const formData = new FormData();
        formData.append('id', id);
        
        fetch('normalizar_direcciones.php?ajax=reject', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                card.style.transition = 'all 0.5s';
                card.style.opacity = '0';
                card.style.transform = 'scale(0.9)';
                setTimeout(() => {
                    card.remove();
                    loadReviewQueue();
                }, 500);
            } else {
                alert('Error: ' + data.message);
            }
        });
    }
</script>
</body>
</html>
