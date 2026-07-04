<?php
// Consulta de Auditoría de Coordenadas de Mayordomos (Seguro y de Solo Lectura)
require_once __DIR__ . '/../includes/db_connection.php';

// Detectar si se está ejecutando desde el navegador o la consola
$is_cli = (php_sapi_name() === 'cli');

if (!$is_cli) {
    header('Content-Type: text/html; charset=utf-8');
} else {
    header('Content-Type: text/plain; charset=utf-8');
}

// SQL Query: Buscar Mayordomos con coordenadas en la vista V_ALMAS_CON_COORDENADAS pero sin coordenadas en LAMPARAS (mapa)
$sql = "
    SELECT 
        u.id AS usuario_id,
        a.cedula AS mayordomo_cedula,
        CONCAT(a.nombre, ' ', a.apellido) AS mayordomo_nombre,
        u.rol AS rol_principal,
        coord.latitud AS latitud_en_formacion,
        coord.longitud AS longitud_en_formacion,
        l.id AS lampara_id,
        l.latitud AS latitud_en_mapa,
        l.longitud AS longitud_en_mapa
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
    $result = $conn->query($sql);
    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }
} catch (Exception $e) {
    die("Error al ejecutar la consulta: " . $e->getMessage());
}

if ($is_cli) {
    // Modo Consola
    echo "=========================================================\n";
    echo "AUDITORÍA: COORDINADAS DE MAYORDOMOS SIN DATOS PARA EL MAPA\n";
    echo "=========================================================\n\n";
    if (empty($rows)) {
        echo "¡Excelente! Todos los Mayordomos con coordenadas registradas en V_ALMAS_CON_COORDENADAS tienen sus datos correctamente en el mapa.\n";
    } else {
        echo "Se encontraron " . count($rows) . " Mayordomo(s) con coordenadas en V_ALMAS_CON_COORDENADAS pero faltantes en LAMPARAS:\n\n";
        foreach ($rows as $r) {
            echo "---------------------------------------------------------\n";
            echo "Nombre:   {$r['mayordomo_nombre']}\n";
            echo "Cédula:   {$r['mayordomo_cedula']}\n";
            echo "Rol:      {$r['rol_principal']}\n";
            echo "Coords Vista:   {$r['latitud_en_formacion']}, {$r['longitud_en_formacion']}\n";
            echo "Mapa Estado:    " . ($r['lampara_id'] ? "Registrado pero sin coordenadas" : "No registrado en Lámparas") . "\n";
        }
    }
    echo "\n=========================================================\n";
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Auditoría de Coordenadas de Mayordomos</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-color: #0f172a;
            --card-bg: #1e293b;
            --accent-color: #3b82f6;
            --text-color: #f8fafc;
            --text-muted: #94a3b8;
            --success-color: #10b981;
            --warning-color: #f59e0b;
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
            max-width: 900px;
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
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            text-align: left;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border-color);
        }
        th {
            color: var(--text-muted);
            font-weight: 600;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        td {
            font-size: 0.95rem;
        }
        tr:last-child td {
            border-bottom: none;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        .badge-warning {
            background-color: rgba(245, 158, 11, 0.1);
            color: var(--warning-color);
            border: 1px solid rgba(245, 158, 11, 0.2);
        }
        .badge-danger {
            background-color: rgba(239, 68, 68, 0.1);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.2);
        }
        .badge-success {
            background-color: rgba(16, 185, 129, 0.1);
            color: var(--success-color);
            border: 1px solid rgba(16, 185, 129, 0.2);
        }
        .empty-state {
            text-align: center;
            padding: 40px 0;
            color: var(--text-muted);
        }
        .coords {
            font-family: monospace;
            color: #60a5fa;
            background: rgba(96, 165, 250, 0.05);
            padding: 2px 6px;
            border-radius: 4px;
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1>Auditoría de Coordenadas de Mayordomos</h1>
            <p class="subtitle">Mayordomos con ubicación en V_ALMAS_CON_COORDENADAS pero sin datos activos en Lámparas (Mapa)</p>
        </header>

        <div class="card">
            <?php if (empty($rows)): ?>
                <div class="empty-state">
                    <svg width="48" height="48" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="margin: 0 auto 16px; color: var(--success-color);">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <p style="font-size: 1.1rem; font-weight: 500; color: var(--text-color); margin-bottom: 4px;">¡Excelente! Todo en orden</p>
                    <p>Todos los Mayordomos con coordenadas registradas en V_ALMAS_CON_COORDENADAS están correctamente configurados en el mapa.</p>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Cédula</th>
                            <th>Coordenadas (Vista)</th>
                            <th>Estado en Mapa</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td style="font-weight: 500;"><?php echo htmlspecialchars($row['mayordomo_nombre']); ?></td>
                                <td style="color: var(--text-muted);"><?php echo htmlspecialchars($row['mayordomo_cedula']); ?></td>
                                <td>
                                    <span class="coords"><?php echo htmlspecialchars($row['latitud_en_formacion'] . ', ' . $row['longitud_en_formacion']); ?></span>
                                </td>
                                <td>
                                    <?php if ($row['lampara_id']): ?>
                                        <span class="badge badge-warning">Registrado sin Coordenadas</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">Falta Registro en Lámparas</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
