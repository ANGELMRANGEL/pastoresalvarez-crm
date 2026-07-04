<?php
// desktop/api/manage_whatsapp_hub.php
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db_connection.php';

header('Content-Type: application/json');

if (!in_array($_SESSION['role'], ['Admin', 'Pastor'])) {
    echo json_encode(['status' => 'error', 'message' => 'No autorizado']);
    exit;
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'get_data':
            // 1. Plantillas y Alertas
            // Asegurar que existe la plantilla sin_gps con el link correcto (Forzar actualización una vez)
            $conn->query("INSERT INTO WHATSAPP_TEMPLATES_CONFIG (slug, name, content) 
                          VALUES ('sin_gps', 'Aviso Sin GPS', 'Hola {nombre}, notamos que no tienes tus coordenadas registradas en Sion. Por favor ingresa aquí para completar tu perfil: www.plataformasion.org/discipulos.php')
                          ON DUPLICATE KEY UPDATE content = VALUES(content)");

            $templates = [];
            $res_t = $conn->query("SELECT slug, name, content, media_url FROM WHATSAPP_TEMPLATES_CONFIG");
            while($row = $res_t->fetch_assoc()) $templates[$row['slug']] = $row;

            $alerts = [];
            $res_a = $conn->query("SELECT id, name, is_active, execution_time, last_run, last_execution_status FROM AUTOMATIC_ALERTS_CONFIG WHERE channel = 'whatsapp'");
            while($row = $res_a->fetch_assoc()) $alerts[] = $row;

            // 2. Stats Críticas (Optimizado vía SQL)
            $stats = [];
            $sql = "
                SELECT 
                    t.id_territorio,
                    t.territorio,
                    CONCAT(A.nombre, ' ', A.apellido) as mayordomo_nombre,
                    SUM(rojos) as rojos,
                    SUM(verdes) as verdes,
                    SUM(amarillos) as amarillos,
                    SUM(azules) as azules,
                    SUM(total) as total
                FROM (
                    -- ALCANCE
                    SELECT o.territorio_id,
                        SUM(CASE WHEN (ea.fecha_ultimo_estatus_alcance IS NULL OR ea.fecha_ultimo_estatus_alcance = '0000-00-00') 
                                 AND (ea.fecha_ultimo_contacto IS NULL OR ea.fecha_ultimo_contacto = '0000-00-00') THEN 1 
                                 WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ea.fecha_ultimo_estatus_alcance, '1970-01-01'), COALESCE(ea.fecha_ultimo_contacto, '1970-01-01'))) > 29 THEN 1 ELSE 0 END) as rojos,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ea.fecha_ultimo_estatus_alcance, '1970-01-01'), COALESCE(ea.fecha_ultimo_contacto, '1970-01-01'))) <= 15 
                                 AND (ea.fecha_ultimo_estatus_alcance != '0000-00-00' OR ea.fecha_ultimo_contacto != '0000-00-00') THEN 1 ELSE 0 END) as verdes,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ea.fecha_ultimo_estatus_alcance, '1970-01-01'), COALESCE(ea.fecha_ultimo_contacto, '1970-01-01'))) BETWEEN 16 AND 29 THEN 1 ELSE 0 END) as amarillos,
                        SUM(CASE WHEN s.estatus LIKE '%POR CONTACTAR%' THEN 1 ELSE 0 END) as azules,
                        COUNT(*) as total
                    FROM ETAPA_ALCANCE ea
                    JOIN OBREROS o ON ea.cedula_hacedor = o.cedula
                    LEFT JOIN ESTATUS_DE_ALCANCE s ON ea.estatus_alcance_id = s.id
                    WHERE o.activo = 1 AND (ea.estatus_alcance_id NOT IN (4, 5) OR ea.estatus_alcance_id IS NULL)
                    GROUP BY o.territorio_id

                    UNION ALL

                    -- ACOMPAÑAMIENTO
                    SELECT o.territorio_id,
                        SUM(CASE WHEN (eac.fecha_ultimo_estatus_acompanamiento IS NULL OR eac.fecha_ultimo_estatus_acompanamiento = '0000-00-00') 
                                 AND (eac.fecha_ultimo_contacto IS NULL OR eac.fecha_ultimo_contacto = '0000-00-00') THEN 1 
                                 WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(eac.fecha_ultimo_estatus_acompanamiento, '1970-01-01'), COALESCE(eac.fecha_ultimo_contacto, '1970-01-01'))) > 29 THEN 1 ELSE 0 END) as rojos,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(eac.fecha_ultimo_estatus_acompanamiento, '1970-01-01'), COALESCE(eac.fecha_ultimo_contacto, '1970-01-01'))) <= 15 
                                 AND (eac.fecha_ultimo_estatus_acompanamiento != '0000-00-00' OR eac.fecha_ultimo_contacto != '0000-00-00') THEN 1 ELSE 0 END) as verdes,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(eac.fecha_ultimo_estatus_acompanamiento, '1970-01-01'), COALESCE(eac.fecha_ultimo_contacto, '1970-01-01'))) BETWEEN 16 AND 29 THEN 1 ELSE 0 END) as amarillos,
                        0 as azules,
                        COUNT(*) as total
                    FROM ETAPA_ACOMPANAMIENTO eac
                    JOIN OBREROS o ON eac.cedula_acompanante = o.cedula
                    WHERE o.activo = 1 AND (eac.estatus_acompanamiento_id NOT IN (5, 6, 7) OR eac.estatus_acompanamiento_id IS NULL)
                    GROUP BY o.territorio_id

                    UNION ALL

                    -- FORMACIÓN
                    SELECT o.territorio_id,
                        SUM(CASE WHEN (ef.fecha_ultimo_estatus_formacion IS NULL OR ef.fecha_ultimo_estatus_formacion = '0000-00-00') 
                                 AND (ef.fecha_ultimo_contacto IS NULL OR ef.fecha_ultimo_contacto = '0000-00-00') THEN 1 
                                 WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ef.fecha_ultimo_estatus_formacion, '1970-01-01'), COALESCE(ef.fecha_ultimo_contacto, '1970-01-01'))) > 29 THEN 1 ELSE 0 END) as rojos,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ef.fecha_ultimo_estatus_formacion, '1970-01-01'), COALESCE(ef.fecha_ultimo_contacto, '1970-01-01'))) <= 15 
                                 AND (ef.fecha_ultimo_estatus_formacion != '0000-00-00' OR ef.fecha_ultimo_contacto != '0000-00-00') THEN 1 ELSE 0 END) as verdes,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ef.fecha_ultimo_estatus_formacion, '1970-01-01'), COALESCE(ef.fecha_ultimo_contacto, '1970-01-01'))) BETWEEN 16 AND 29 THEN 1 ELSE 0 END) as amarillos,
                        0 as azules,
                        COUNT(*) as total
                    FROM ETAPA_FORMACION ef
                    JOIN OBREROS o ON ef.cedula_mentor = o.cedula
                    WHERE o.activo = 1 AND (ef.estatus_formacion_id NOT IN (6, 7) OR ef.estatus_formacion_id IS NULL)
                    GROUP BY o.territorio_id
                ) AS combined
                JOIN TERRITORIOS t ON combined.territorio_id = t.id_territorio
                LEFT JOIN ALMAS A ON t.mayordomo_id = A.cedula
                GROUP BY combined.territorio_id, t.territorio, A.nombre, A.apellido
                HAVING rojos > verdes
            ";

            $res = $conn->query($sql);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $stats[] = [
                        'territorio' => mb_strtoupper($row['territorio']),
                        'mayordomo' => mb_strtoupper($row['mayordomo_nombre'] ?? 'SIN MAYORDOMO'),
                        'rojos' => (int)$row['rojos'],
                        'verdes' => (int)$row['verdes'],
                        'amarillos' => (int)$row['amarillos'],
                        'azules' => (int)$row['azules'],
                        'total' => (int)$row['total']
                    ];
                }
            }
            echo json_encode(['status' => 'success', 'templates' => $templates, 'alerts' => $alerts, 'stats' => $stats]);
            break;

        case 'get_monitoring_data':
            // 1. Estados de la Cola
            $queue_stats = [];
            $res_q = $conn->query("SELECT status, COUNT(*) as total FROM WHATSAPP_QUEUE GROUP BY status");
            while($row = $res_q->fetch_assoc()) $queue_stats[$row['status']] = $row['total'];

            // 2. Últimos Logs de Notificaciones
            $logs = [];
            $res_l = $conn->query("SELECT l.*, a.nombre, a.apellido 
                                  FROM CORE_NOTIFICATION_LOGS l
                                  LEFT JOIN ALMAS a ON l.user_cedula = a.cedula
                                  ORDER BY l.execution_date DESC LIMIT 20");
            while($row = $res_l->fetch_assoc()) $logs[] = $row;

            echo json_encode(['status' => 'success', 'queue' => $queue_stats, 'logs' => $logs]);
            break;

        case 'run_standalone_cron':
            $script = $_GET['script'] ?? '';
            $valid_scripts = [
                'worker' => 'whatsapp/queue_worker.php',
                'critical' => 'whatsapp/cron_whatsapp_mayordomo_critical.php',
                'martes' => 'whatsapp/cron_whatsapp_martes_rotative.php',
                'dots' => '../../api/whatsapp/cron_whatsapp_dots.php'
            ];

            if (!isset($valid_scripts[$script])) throw new Exception("Script no válido");

            $path = __DIR__ . '/' . $valid_scripts[$script];
            if (!file_exists($path)) throw new Exception("Archivo no encontrado en $path");

            ob_start();
            try {
                include $path;
                $output = ob_get_clean();
                echo json_encode(['status' => 'success', 'message' => 'Ejecución manual exitosa', 'output' => substr(strip_tags($output), 0, 150)]);
            } catch (Throwable $e) {
                ob_end_clean();
                throw new Exception("Error en ejecución: " . $e->getMessage());
            }
            break;

        case 'run_manual_cron':
            // Ejecutar el dispatcher manualmente
            ob_start();
            try {
                include __DIR__ . '/../../app/api/cron/cron_automatic_alerts.php';
                $output = ob_get_clean();
                echo json_encode(['status' => 'success', 'message' => 'Ejecución manual completada', 'output' => substr(strip_tags($output), 0, 100)]);
            } catch (Exception $e) {
                ob_end_clean();
                throw new Exception("Error en ejecución manual: " . $e->getMessage());
            }
            break;

        case 'save_template':
            $data = json_decode(file_get_contents('php://input'), true);
            $slug = $data['slug'] ?? '';
            $content = $data['content'] ?? '';
            $media = $data['media_url'] ?? null;

            if (!$slug) throw new Exception("Slug faltante");

            $stmt = $conn->prepare("UPDATE WHATSAPP_TEMPLATES_CONFIG SET content = ?, media_url = ? WHERE slug = ?");
            $stmt->bind_param("sss", $content, $media, $slug);
            $stmt->execute();
            echo json_encode(['status' => 'success', 'message' => 'Plantilla guardada']);
            break;

        case 'get_queue_details':
            $status_filter = $_GET['status'] ?? 'pending';
            $list = [];
            
            $stmt = $conn->prepare("
                SELECT q.id, q.phone, q.body, q.created_at, q.attempts, q.error_message, q.status, a.nombre, a.apellido
                FROM WHATSAPP_QUEUE q
                LEFT JOIN ALMAS a ON 
                    LENGTH(REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', '')) >= 10
                    AND (
                        REPLACE(REPLACE(REPLACE(q.phone, '-', ''), ' ', ''), '+', '') = REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', '')
                        OR REPLACE(REPLACE(REPLACE(q.phone, '-', ''), ' ', ''), '+', '') = CONCAT('58', REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', ''))
                        OR (LEFT(REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', ''), 1) = '0' 
                            AND REPLACE(REPLACE(REPLACE(q.phone, '-', ''), ' ', ''), '+', '') = CONCAT('58', SUBSTRING(REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', ''), 2)))
                        OR (LEFT(REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', ''), 2) = '58' 
                            AND REPLACE(REPLACE(REPLACE(q.phone, '-', ''), ' ', ''), '+', '') = SUBSTRING(REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', ''), 1, 12))
                    )
                WHERE q.status = ? OR (? = 'pending' AND q.status = 'sending') OR (? = 'sent' AND q.status = 'confirmed')
                ORDER BY q.created_at DESC
                LIMIT 50
            ");
            $stmt->bind_param("sss", $status_filter, $status_filter, $status_filter);
            $stmt->execute();
            $res = $stmt->get_result();
            
            $processed_ids = [];
            while($row = $res->fetch_assoc()) {
                $id = $row['id'];
                if (isset($processed_ids[$id])) continue;
                $processed_ids[$id] = true;
                
                $list[] = [
                    'id' => $row['id'],
                    'phone' => $row['phone'],
                    'body' => $row['body'],
                    'created_at' => $row['created_at'],
                    'attempts' => $row['attempts'],
                    'error_message' => $row['error_message'],
                    'status' => $row['status'],
                    'nombre' => $row['nombre'] ? $row['nombre'] . ' ' . $row['apellido'] : 'Desconocido'
                ];
            }
            echo json_encode(['status' => 'success', 'list' => $list]);
            break;

        case 'retry_queue_item':
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) throw new Exception("ID inválido");
            
            $stmt = $conn->prepare("UPDATE WHATSAPP_QUEUE SET status = 'pending', attempts = 0, worker_id = NULL, error_message = NULL WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            
            echo json_encode(['status' => 'success', 'message' => 'Mensaje reencolado con éxito']);
            break;

        case 'run_logic_test':
            $slug = $_GET['slug'] ?? '';
            $mode = $_GET['mode'] ?? 'test'; // 'test' o 'manual'
            $test_phone = $_GET['test_phone'] ?? '';
            
            if (!$slug) throw new Exception("Slug de prueba faltante");
            
            if ($mode === 'test') {
                if (empty($test_phone)) {
                    throw new Exception("Número de teléfono de prueba requerido.");
                }
                $test_phone = preg_replace('/[^0-9]/', '', $test_phone);
            }

            $message = "";
            if ($slug === 'welcome_alma') {
                if ($mode === 'test') {
                    $res = $conn->query("SELECT nombre FROM ALMAS ORDER BY alma_id DESC LIMIT 1");
                    $row = $res->fetch_assoc();
                    $nombre = $row ? explode(' ', $row['nombre'])[0] : 'Invitado';
                    
                    $res_t = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = 'welcome_alma' LIMIT 1");
                    $temp = $res_t->fetch_assoc();
                    $body = str_replace('{nombre}', $nombre, $temp['content']);
                    
                    $stmt = $conn->prepare("INSERT INTO WHATSAPP_QUEUE (phone, body, priority, template_slug) VALUES (?, ?, 1, 'welcome_alma')");
                    $stmt->bind_param("ss", $test_phone, $body);
                    $stmt->execute();
                    $message = "Test de bienvenida encolado para " . $test_phone;
                } else {
                    $sql = "SELECT a.nombre, a.telefono 
                            FROM ALMAS a
                            JOIN ETAPA_ALCANCE ea ON a.alma_id = ea.alma_id
                            LEFT JOIN WHATSAPP_QUEUE q ON a.telefono = q.phone AND q.template_slug = 'welcome_alma'
                            WHERE ea.estatus_alcance_id = 0 AND q.id IS NULL AND a.telefono != ''";
                    $res_almas = $conn->query($sql);
                    $count = 0;
                    
                    $res_t = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = 'welcome_alma' LIMIT 1");
                    $temp = $res_t->fetch_assoc();
                    
                    $stmt = $conn->prepare("INSERT INTO WHATSAPP_QUEUE (phone, body, priority, template_slug) VALUES (?, ?, 1, 'welcome_alma')");
                    while ($row = $res_almas->fetch_assoc()) {
                        $body = str_replace('{nombre}', explode(' ', $row['nombre'])[0], $temp['content']);
                        $stmt->bind_param("ss", $row['telefono'], $body);
                        $stmt->execute();
                        $count++;
                    }
                    $message = "Bienvenida encolada manualmente para $count almas.";
                }
            } 
            elseif ($slug === 'notify_worker_blue') {
                if ($mode === 'test') {
                    $res = $conn->query("SELECT ea.nombre_hacedor, a.nombre as nombre_alma, a.apellido as apellido_alma
                                        FROM ETAPA_ALCANCE ea 
                                        JOIN ALMAS a ON ea.alma_id = a.alma_id
                                        ORDER BY ea.id DESC LIMIT 1");
                    if ($row = $res->fetch_assoc()) {
                        $res_t = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = 'notify_worker_blue' LIMIT 1");
                        $temp = $res_t->fetch_assoc();
                        $body = str_replace(['{obrero}', '{nombre}'], [$row['nombre_hacedor'], $row['nombre_alma'].' '.$row['apellido_alma']], $temp['content']);
                        
                        $stmt = $conn->prepare("INSERT INTO WHATSAPP_QUEUE (phone, body, priority, template_slug) VALUES (?, ?, 1, 'notify_worker_blue')");
                        $stmt->bind_param("ss", $test_phone, $body);
                        $stmt->execute();
                        $message = "Test de aviso obrero encolado para " . $test_phone;
                    } else {
                        throw new Exception("No hay registros recientes para simular la asignación.");
                    }
                } else {
                    $sql = "SELECT ea.nombre_hacedor, a.nombre as nombre_alma, a.apellido as apellido_alma, o_alma.telefono as tlf_obrero 
                            FROM ETAPA_ALCANCE ea 
                            JOIN ALMAS a ON ea.alma_id = a.alma_id
                            JOIN ALMAS o_alma ON ea.cedula_hacedor = o_alma.cedula
                            LEFT JOIN WHATSAPP_QUEUE q ON o_alma.telefono = q.phone AND q.template_slug = 'notify_worker_blue' AND q.body LIKE CONCAT('%', a.nombre, '%')
                            WHERE ea.estatus_alcance_id = 0 AND q.id IS NULL AND o_alma.telefono != ''";
                    $res_almas = $conn->query($sql);
                    
                    $res_t = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = 'notify_worker_blue' LIMIT 1");
                    $temp = $res_t->fetch_assoc();
                    
                    $obreros_data = [];
                    while ($row = $res_almas->fetch_assoc()) {
                        $tlf = $row['tlf_obrero'];
                        if (!isset($obreros_data[$tlf])) {
                            $obreros_data[$tlf] = [
                                'nombre_hacedor' => $row['nombre_hacedor'],
                                'almas' => []
                            ];
                        }
                        $obreros_data[$tlf]['almas'][] = $row['nombre_alma'] . ' ' . $row['apellido_alma'];
                    }
                    
                    $stmt = $conn->prepare("INSERT INTO WHATSAPP_QUEUE (phone, body, priority, template_slug) VALUES (?, ?, 1, 'notify_worker_blue')");
                    $count = 0;
                    foreach ($obreros_data as $tlf => $data) {
                        $hacedor = $data['nombre_hacedor'];
                        
                        if (count($data['almas']) > 1) {
                            $nombres_agrupados = "\n- " . implode("\n- ", $data['almas']);
                            
                            $body = str_replace(
                                ['tienes un alma nueva conectada: {nombre}', 'tienes un alma nueva asignada: {nombre}'], 
                                ["tienes las siguientes almas nuevas asignadas:$nombres_agrupados", "tienes las siguientes almas nuevas asignadas:$nombres_agrupados"], 
                                $temp['content']
                            );
                            
                            if (strpos($body, '{nombre}') !== false) {
                                $body = str_replace(['{obrero}', '{nombre}'], [$hacedor, $nombres_agrupados], $temp['content']);
                            } else {
                                $body = str_replace('{obrero}', $hacedor, $body);
                            }
                        } else {
                            $body = str_replace(['{obrero}', '{nombre}'], [$hacedor, $data['almas'][0]], $temp['content']);
                        }
                        
                        $stmt->bind_param("ss", $tlf, $body);
                        $stmt->execute();
                        $count++;
                    }
                    $message = "Notificación de asignación enviada de forma agrupada a $count obreros.";
                }
            }
            elseif (strpos($slug, 'martes_') === 0) {
                $week = str_replace('martes_', '', $slug);
                $res_t = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = '$slug' LIMIT 1");
                $temp = $res_t->fetch_assoc();
                if (!$temp) throw new Exception("Plantilla no encontrada");
                
                if ($mode === 'test') {
                    $body = str_replace('{nombre}', 'Hermano(a) Prueba', $temp['content']);
                    $stmt = $conn->prepare("INSERT INTO WHATSAPP_QUEUE (phone, body, priority, template_slug) VALUES (?, ?, 2, ?)");
                    $stmt->bind_param("sss", $test_phone, $body, $slug);
                    $stmt->execute();
                    $message = "Test Martes S$week encolado para " . $test_phone;
                } else {
                    $res_almas = $conn->query("SELECT alma_id, nombre, telefono, martes_week FROM ALMAS WHERE martes = 1 AND (martes_week = $week OR ($week = 1 AND martes_week IS NULL)) AND telefono != ''");
                    $count = 0;
                    
                    $today = date('Y-m-d');
                    while($row = $res_almas->fetch_assoc()) {
                        $body = str_replace('{nombre}', explode(' ', $row['nombre'])[0], $temp['content']);
                        
                        $fingerprint = hash('sha256', $row['telefono'] . $slug . $today);
                        $stmt = $conn->prepare("INSERT IGNORE INTO WHATSAPP_QUEUE (template_slug, phone, body, priority, fingerprint) VALUES (?, ?, ?, 2, ?)");
                        $stmt->bind_param("ssss", $slug, $row['telefono'], $body, $fingerprint);
                        $stmt->execute();
                        
                        if ($stmt->affected_rows > 0) {
                            $count++;
                            $nextWeek = ($week % 6) + 1;
                            $conn->query("UPDATE ALMAS SET martes_week = $nextWeek WHERE alma_id = {$row['alma_id']}");
                        }
                    }
                    $message = "Lógica Martes S$week ejecutada de forma manual para $count personas.";
                }
            }
            elseif ($slug === 'mayordomo_critical') {
                if ($mode === 'test') {
                    $res_temp = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = 'mayordomo_critical' LIMIT 1");
                    $template = $res_temp->fetch_assoc()['content'];
                    $body = str_replace(
                        ['{coordinador}', '{territorio}', '{rojos}', '{verdes}'],
                        ['Coordinador Prueba', 'Territorio Prueba', '10', '2'],
                        $template
                    );
                    $stmt = $conn->prepare("INSERT INTO WHATSAPP_QUEUE (phone, body, priority, template_slug) VALUES (?, ?, 1, 'mayordomo_critical')");
                    $stmt->bind_param("ss", $test_phone, $body);
                    $stmt->execute();
                    $message = "Test de alerta crítica encolado para " . $test_phone;
                } else {
                    include __DIR__ . '/whatsapp/cron_whatsapp_mayordomo_critical.php';
                    $message = "Script de Alertas Críticas ejecutado manualmente.";
                }
            }

            echo json_encode(['status' => 'success', 'message' => $message]);
            break;

        case 'toggle_alert':
            $data = json_decode(file_get_contents('php://input'), true);
            $id = $data['id'] ?? 0;
            $active = $data['active'] ?? 0;

            if (!$id) throw new Exception("ID faltante");

            $stmt = $conn->prepare("UPDATE AUTOMATIC_ALERTS_CONFIG SET is_active = ? WHERE id = ?");
            $stmt->bind_param("ii", $active, $id);
            $stmt->execute();
            echo json_encode(['status' => 'success', 'message' => 'Estado actualizado']);
            break;

        case 'clear_queue':
            $conn->query("TRUNCATE TABLE WHATSAPP_QUEUE");
            $conn->query("TRUNCATE TABLE CORE_NOTIFICATION_LOGS");
            echo json_encode(['status' => 'success', 'message' => 'Cola y logs reiniciados']);
            break;

        case 'get_sin_gps':
            $list = [];
            $sql = "
                SELECT a.nombre, a.apellido, a.telefono, a.cedula, a.alma_id
                FROM ALMAS a
                JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
                LEFT JOIN V_ALMAS_CON_COORDENADAS coord ON a.alma_id = coord.alma_id
                WHERE (coord.latitud IS NULL OR coord.latitud = '' OR coord.latitud = 0)
                  AND (coord.longitud IS NULL OR coord.longitud = '' OR coord.longitud = 0)
                  AND a.telefono != ''
                  AND (ef.estatus_formacion_id NOT IN (6, 7) OR ef.estatus_formacion_id IS NULL)
                ORDER BY a.nombre ASC
            ";
            $res = $conn->query($sql);
            while($row = $res->fetch_assoc()) {
                $list[] = [
                    'alma_id' => $row['alma_id'],
                    'nombre' => mb_strtoupper($row['nombre'] . ' ' . $row['apellido']),
                    'telefono' => $row['telefono'],
                    'cedula' => $row['cedula']
                ];
            }
            echo json_encode(['status' => 'success', 'list' => $list]);
            break;

        case 'send_sin_gps':
            $data = json_decode(file_get_contents('php://input'), true);
            $alma_id = $data['alma_id'] ?? null; // Si es null, enviamos a todos

            $res_t = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = 'sin_gps' LIMIT 1");
            $temp = $res_t->fetch_assoc();
            if (!$temp) throw new Exception("Plantilla 'sin_gps' no configurada");

            $where = $alma_id ? "WHERE a.alma_id = " . (int)$alma_id : "WHERE (coord.latitud IS NULL OR coord.latitud = '' OR coord.latitud = 0) AND (coord.longitud IS NULL OR coord.longitud = '' OR coord.longitud = 0) AND a.telefono != '' AND (ef.estatus_formacion_id NOT IN (6, 7) OR ef.estatus_formacion_id IS NULL)";
            
            $sql = "
                SELECT a.nombre, a.telefono 
                FROM ALMAS a 
                JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
                LEFT JOIN V_ALMAS_CON_COORDENADAS coord ON a.alma_id = coord.alma_id
                $where
            ";
            $res_almas = $conn->query($sql);
            $count = 0;
            while($row = $res_almas->fetch_assoc()) {
                $body = str_replace('{nombre}', explode(' ', $row['nombre'])[0], $temp['content']);
                $stmt = $conn->prepare("INSERT INTO WHATSAPP_QUEUE (phone, body, priority, template_slug) VALUES (?, ?, 2, 'sin_gps')");
                $stmt->bind_param("ss", $row['telefono'], $body);
                $stmt->execute();
                $count++;
            }
            echo json_encode(['status' => 'success', 'message' => "Se han encolado $count mensajes."]);
            break;

        default:
            throw new Exception("Acción no reconocida");
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
