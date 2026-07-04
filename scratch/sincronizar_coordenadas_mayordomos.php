<?php
// Script interactivo de Sincronización de Coordenadas para Mayordomos (Seguro y Controlado)
require_once __DIR__ . '/../includes/db_connection.php';

header('Content-Type: text/html; charset=utf-8');

$ejecutar = isset($_GET['ejecutar']) && $_GET['ejecutar'] == '1';
$mensaje = '';
$tipo_mensaje = ''; // success, error
$resultados = [];

// 1. Obtener los mayordomos que tienen coordenadas en V_ALMAS_CON_COORDENADAS pero faltan en LAMPARAS
$sql_check = "
    SELECT 
        u.id AS usuario_id,
        a.cedula AS mayordomo_cedula,
        a.nombre AS nombre,
        a.apellido AS apellido,
        CONCAT(a.nombre, ' ', a.apellido) AS mayordomo_nombre,
        a.telefono AS telefono,
        u.territorio_id AS usuario_territorio_id,
        coord.latitud AS latitud_origen,
        coord.longitud AS longitud_origen,
        l.id AS lampara_id,
        l.latitud AS latitud_destino,
        l.longitud AS longitud_destino
    FROM USUARIOS u
    JOIN ALMAS a ON u.cedula = a.cedula
    JOIN V_ALMAS_CON_COORDENADAS coord ON a.alma_id = coord.alma_id
    LEFT JOIN LAMPARAS l ON a.cedula = l.representante_cedula AND l.es_mayordomo = 1
    WHERE 
        (u.rol = 'Mayordomo' OR u.rol_secundario = 'Mayordomo' OR u.rol_terciario = 'Mayordomo')
        AND coord.latitud IS NOT NULL AND coord.latitud != '' AND coord.latitud != '0'
        AND coord.longitud IS NOT NULL AND coord.longitud != '' AND coord.longitud != '0'
        AND (
            l.id IS NULL 
            OR l.latitud IS NULL OR l.latitud = '' OR l.latitud = '0'
            OR l.longitud IS NULL OR l.longitud = '' OR l.longitud = '0'
        )
";

try {
    $res = $conn->query($sql_check);
    $mayordomos_pendientes = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $mayordomos_pendientes[] = $row;
        }
    }
} catch (Exception $e) {
    die("Error al consultar pendientes: " . $e->getMessage());
}

// 2. Ejecutar la sincronización si el usuario lo solicita
if ($ejecutar && !empty($mayordomos_pendientes)) {
    $conn->begin_transaction();
    $errores = 0;
    $insertados = 0;
    $actualizados = 0;

    try {
        foreach ($mayordomos_pendientes as $m) {
            $cedula = $m['mayordomo_cedula'];
            $lat = $m['latitud_origen'];
            $lng = $m['longitud_origen'];
            $nombre_completo = $m['mayordomo_nombre'];
            $telefono = $m['telefono'];
            $apellido = !empty($m['apellido']) ? $m['apellido'] : 'Mayordomo';
            $territorio_id = !empty($m['usuario_territorio_id']) ? $m['usuario_territorio_id'] : 1;

            if ($m['lampara_id']) {
                // Ya existe el registro en LAMPARAS pero no tiene coordenadas -> UPDATE
                $sql_upd = "UPDATE LAMPARAS SET latitud = ?, longitud = ? WHERE id = ?";
                $stmt = $conn->prepare($sql_upd);
                $stmt->bind_param("ssi", $lat, $lng, $m['lampara_id']);
                if ($stmt->execute()) {
                    $actualizados++;
                    $resultados[] = "✅ Actualizado: $nombre_completo (Cédula: $cedula) con nuevas coordenadas.";
                } else {
                    $errores++;
                    $resultados[] = "❌ Error al actualizar $nombre_completo: " . $stmt->error;
                }
                $stmt->close();
            } else {
                // No existe en LAMPARAS -> INSERT
                $sql_ins = "INSERT INTO LAMPARAS (apellido_familia, representante_nombre, representante_cedula, representante_telefono, latitud, longitud, territorio_id, es_mayordomo) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, 1)";
                $stmt = $conn->prepare($sql_ins);
                $stmt->bind_param("ssssssi", $apellido, $nombre_completo, $cedula, $telefono, $lat, $lng, $territorio_id);
                if ($stmt->execute()) {
                    $insertados++;
                    $resultados[] = "✅ Registrado de cero: $nombre_completo (Cédula: $cedula) en la tabla del mapa.";
                } else {
                    $errores++;
                    $resultados[] = "❌ Error al registrar $nombre_completo: " . $stmt->error;
                }
                $stmt->close();
            }
        }

        if ($errores == 0) {
            $conn->commit();
            $mensaje = "¡Sincronización completada con éxito! Se registraron de cero $insertados Mayordomos y se actualizaron $actualizados.";
            $tipo_mensaje = "success";
            // Limpiar la lista de pendientes puesto que ya se procesaron
            $mayordomos_pendientes = [];
        } else {
            $conn->rollback();
            $mensaje = "Hubo errores durante el proceso. Transacción revertida para seguridad.";
            $tipo_mensaje = "error";
        }

    } catch (Exception $e) {
        $conn->rollback();
        $mensaje = "Excepción en el servidor: " . $e->getMessage();
        $tipo_mensaje = "error";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Sincronizar Ubicaciones de Mayordomos</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-color: #0f172a;
            --card-bg: #1e293b;
            --accent-color: #3b82f6;
            --accent-hover: #2563eb;
            --text-color: #f8fafc;
            --text-muted: #94a3b8;
            --success-color: #10b981;
            --error-color: #ef4444;
            --border-color: #334155;
        }
        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-color);
            color: var(--text-color);
            margin: 0;
            padding: 40px 20px;
            display: flex;
            justify-content: center;
        }
        .container {
            width: 100%;
            max-width: 800px;
        }
        header {
            margin-bottom: 30px;
            text-align: center;
        }
        h1 {
            font-size: 2rem;
            font-weight: 700;
            letter-spacing: -0.025em;
            margin-bottom: 10px;
            background: linear-gradient(135deg, #60a5fa, #3b82f6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        p.subtitle {
            color: var(--text-muted);
            font-size: 1rem;
        }
        .card {
            background-color: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        .alert {
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 500;
        }
        .alert-success {
            background-color: rgba(16, 185, 129, 0.1);
            color: var(--success-color);
            border: 1px solid rgba(16, 185, 129, 0.2);
        }
        .alert-error {
            background-color: rgba(239, 68, 68, 0.1);
            color: var(--error-color);
            border: 1px solid rgba(239, 68, 68, 0.2);
        }
        .btn {
            display: inline-block;
            background-color: var(--accent-color);
            color: white;
            font-weight: 600;
            padding: 12px 24px;
            border-radius: 8px;
            text-decoration: none;
            border: none;
            cursor: pointer;
            transition: background-color 0.2s;
            font-size: 1rem;
        }
        .btn:hover {
            background-color: var(--accent-hover);
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        th, td {
            text-align: left;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border-color);
        }
        th {
            color: var(--text-muted);
            font-size: 0.85rem;
            text-transform: uppercase;
        }
        .coords {
            font-family: monospace;
            color: #60a5fa;
        }
        .badge {
            padding: 4px 8px;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        .badge-new { background-color: rgba(16, 185, 129, 0.1); color: var(--success-color); }
        .badge-update { background-color: rgba(245, 158, 11, 0.1); color: #f59e0b; }
        .log-box {
            background: #090d16;
            border: 1px solid var(--border-color);
            padding: 15px;
            border-radius: 8px;
            font-family: monospace;
            max-height: 200px;
            overflow-y: auto;
            margin-top: 20px;
        }
        .log-entry {
            margin-bottom: 6px;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>Sincronizar Ubicaciones de Mayordomos</h1>
            <p class="subtitle">Registra o actualiza de forma automática las coordenadas de los Mayordomos en el Mapa</p>
        </header>

        <?php if (!empty($mensaje)): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?>">
                <?php echo htmlspecialchars($mensaje); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($resultados)): ?>
            <div class="card">
                <h3 style="margin-top: 0;">Registro de Operaciones:</h3>
                <div class="log-box">
                    <?php foreach ($resultados as $res): ?>
                        <div class="log-entry"><?php echo htmlspecialchars($res); ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <?php if (empty($mayordomos_pendientes)): ?>
                <div style="text-align: center; padding: 30px 0; color: var(--text-muted);">
                    <svg width="48" height="48" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="margin: 0 auto 16px; color: var(--success-color);">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <p style="font-size: 1.15rem; color: white; font-weight: 500; margin-bottom: 8px;">¡No hay pendientes de sincronización!</p>
                    <p>Todos los Mayordomos que poseen coordenadas en el sistema ya están perfectamente registrados en el mapa.</p>
                </div>
            <?php else: ?>
                <h2 style="margin-top: 0; font-size: 1.25rem;">Mayordomos por sincronizar (<?php echo count($mayordomos_pendientes); ?>):</h2>
                <p style="color: var(--text-muted); font-size: 0.95rem;">Los siguientes Mayordomos se insertarán de cero o se actualizarán en la tabla del mapa (`LAMPARAS`):</p>
                
                <table>
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Cédula</th>
                            <th>Coordenadas</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mayordomos_pendientes as $m): ?>
                            <tr>
                                <td style="font-weight: 500;"><?php echo htmlspecialchars($m['mayordomo_nombre']); ?></td>
                                <td><?php echo htmlspecialchars($m['mayordomo_cedula']); ?></td>
                                <td class="coords"><?php echo htmlspecialchars($m['latitud_origen'] . ', ' . $m['longitud_origen']); ?></td>
                                <td>
                                    <?php if ($m['lampara_id']): ?>
                                        <span class="badge badge-update">Actualizar coordenadas</span>
                                    <?php else: ?>
                                        <span class="badge badge-new">Insertar nuevo en mapa</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div style="margin-top: 25px; text-align: right;">
                    <a href="?ejecutar=1" class="btn">🚀 Sincronizar todos ahora mismo</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
