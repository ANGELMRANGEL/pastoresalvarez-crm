<?php
// Dashboard de Auditoría y Salud de la Base de Datos (Seguro y de Solo Lectura)
require_once __DIR__ . '/../includes/db_connection.php';

// Definición de estatus activos por etapa
$active_statuses = [
    'alcance' => [0, 1, 2, 3], // Excluye 4 (Alcanzado) y 5 (No Alcanzado)
    'acompanamiento' => [1, 2, 3, 4], // Excluye 5, 6, 7, 8 (Inactivos)
    'formacion' => [1, 2] // Excluye 3, 4, 5 (Graduados/Inactivos)
];

// --- AUDITORÍA 1: Discrepancias de Territorio ---
$territory_mismatches = [];
$etapas_config = [
    'ETAPA_ALCANCE' => ['col_obrero' => 'cedula_hacedor', 'nombre' => 'Alcance'],
    'ETAPA_ACOMPANAMIENTO' => ['col_obrero' => 'cedula_acompanante', 'nombre' => 'Acompañamiento'],
    'ETAPA_FORMACION' => ['col_obrero' => 'cedula_mentor', 'nombre' => 'Formación']
];

foreach ($etapas_config as $table => $config) {
    try {
        $col_obrero = $config['col_obrero'];
        $sql = "
            SELECT 
                t.id, t.alma_id, a.nombre, a.apellido, 
                t.territorio_id AS terr_disc_id, t_disc.territorio AS terr_disc_nom,
                o.territorio_id AS terr_obr_id, t_obr.territorio AS terr_obr_nom,
                o.cedula AS cedula_obrero
            FROM `$table` t
            JOIN ALMAS a ON t.alma_id = a.alma_id
            JOIN OBREROS o ON t.`$col_obrero` = o.cedula
            LEFT JOIN TERRITORIOS t_disc ON t.territorio_id = t_disc.id_territorio
            LEFT JOIN TERRITORIOS t_obr ON o.territorio_id = t_obr.id_territorio
            WHERE t.territorio_id != o.territorio_id OR (t.territorio_id IS NULL AND o.territorio_id IS NOT NULL)
        ";
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row['etapa'] = $config['nombre'];
                $row['tabla'] = $table;
                $territory_mismatches[] = $row;
            }
        }
    } catch (Exception $e) {
        echo "Error en Auditoría 1 ($table): " . $e->getMessage() . "\n";
    }
}

// --- AUDITORÍA 2: Almas en Múltiples Etapas Activas ---
$multiple_active_stages = [];
try {
    $sql_dup = "
        SELECT 
            a.alma_id, a.nombre, a.apellido, a.cedula,
            (SELECT estatus FROM ESTATUS_DE_ALCANCE s JOIN ETAPA_ALCANCE e ON e.estatus_alcance_id = s.id WHERE e.alma_id = a.alma_id LIMIT 1) as estatus_alcance,
            (SELECT estatus FROM ESTATUS_DE_ACOMPANAMIENTO s JOIN ETAPA_ACOMPANAMIENTO e ON e.estatus_acompanamiento_id = s.id WHERE e.alma_id = a.alma_id LIMIT 1) as estatus_acomp,
            (SELECT estatus FROM ESTATUS_DE_FORMACION s JOIN ETAPA_FORMACION e ON e.estatus_formacion_id = s.id WHERE e.alma_id = a.alma_id LIMIT 1) as estatus_form,
            
            (SELECT COUNT(*) FROM ETAPA_ALCANCE ea WHERE ea.alma_id = a.alma_id AND ea.estatus_alcance_id IN (0,1,2,3)) as act_alcance,
            (SELECT COUNT(*) FROM ETAPA_ACOMPANAMIENTO eac WHERE eac.alma_id = a.alma_id AND eac.estatus_acompanamiento_id IN (1,2,3,4)) as act_acomp,
            (SELECT COUNT(*) FROM ETAPA_FORMACION ef WHERE ef.alma_id = a.alma_id AND ef.estatus_formacion_id IN (1,2)) as act_form
        FROM ALMAS a
        HAVING (act_alcance + act_acomp + act_form) > 1
    ";
    $res = $conn->query($sql_dup);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $multiple_active_stages[] = $row;
        }
    }
} catch (Exception $e) {
    echo "Error en Auditoría 2: " . $e->getMessage() . "\n";
}

// --- AUDITORÍA 3: Obreros Duplicados (Misma Cédula) ---
$duplicate_obreros = [];
try {
    $sql_obr_dup = "
        SELECT o.cedula, COUNT(*) as total_registros, a.nombre, a.apellido
        FROM OBREROS o
        LEFT JOIN ALMAS a ON o.cedula = a.cedula
        WHERE o.cedula IS NOT NULL AND o.cedula != '0' AND o.cedula != ''
        GROUP BY o.cedula, a.nombre, a.apellido
        HAVING total_registros > 1
    ";
    $res = $conn->query($sql_obr_dup);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $duplicate_obreros[] = $row;
        }
    }
} catch (Exception $e) {
    echo "Error en Auditoría 3: " . $e->getMessage() . "\n";
}

// --- AUDITORÍA 4: Registros Huérfanos en Etapas (Sin Alma asociada) ---
$orphaned_stages = [];
foreach ($etapas_config as $table => $config) {
    try {
        $sql_orphan = "
            SELECT t.id, t.alma_id, '{$config['nombre']}' as etapa_nombre
            FROM `$table` t
            LEFT JOIN ALMAS a ON t.alma_id = a.alma_id
            WHERE a.alma_id IS NULL
        ";
        $res = $conn->query($sql_orphan);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row['tabla'] = $table;
                $orphaned_stages[] = $row;
            }
        }
    } catch (Exception $e) {
        echo "Error en Auditoría 4 ($table): " . $e->getMessage() . "\n";
    }
}

// --- AUDITORÍA 5: Etapas Activas sin Obrero o sin Territorio ---
$missing_fields = [];
foreach ($etapas_config as $table => $config) {
    try {
        $col_obrero = $config['col_obrero'];
        $active_ids = implode(',', $active_statuses[strtolower($config['nombre'] === 'Acompañamiento' ? 'acompanamiento' : ($config['nombre'] === 'Formación' ? 'formacion' : 'alcance'))]);
        $estatus_col = $table === 'ETAPA_ALCANCE' ? 'estatus_alcance_id' : ($table === 'ETAPA_ACOMPANAMIENTO' ? 'estatus_acompanamiento_id' : 'estatus_formacion_id');
        
        $sql_missing = "
            SELECT t.id, t.alma_id, a.nombre, a.apellido, '{$config['nombre']}' as etapa_nombre,
                   t.territorio_id, t.`$col_obrero` as obrero
            FROM `$table` t
            JOIN ALMAS a ON t.alma_id = a.alma_id
            WHERE t.$estatus_col IN ($active_ids) 
              AND (t.territorio_id IS NULL OR t.territorio_id = 0 OR t.`$col_obrero` IS NULL OR t.`$col_obrero` = '' OR t.`$col_obrero` = '0')
        ";
        $res = $conn->query($sql_missing);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $missing_fields[] = $row;
            }
        }
    } catch (Exception $e) {
        echo "Error en Auditoría 5 ($table): " . $e->getMessage() . "\n";
    }
}

// Resumen de Salud de la BD
$total_issues = count($territory_mismatches) + count($multiple_active_stages) + count($duplicate_obreros) + count($orphaned_stages) + count($missing_fields);
$health_score = max(0, 100 - ($total_issues * 2));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Auditoría de Salud de Base de Datos</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-dark: #0f172a;
            --card-bg: #1e293b;
            --accent-blue: #3b82f6;
            --accent-green: #10b981;
            --accent-yellow: #f59e0b;
            --accent-red: #ef4444;
            --text-light: #f8fafc;
            --text-gray: #94a3b8;
            --border-color: #334155;
            --radius: 16px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background-color: var(--bg-dark);
            color: var(--text-light);
            font-family: 'Inter', sans-serif;
            padding: 2rem;
            line-height: 1.5;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        header {
            margin-bottom: 2.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 1.5rem;
        }

        h1 {
            font-size: 1.8rem;
            font-weight: 700;
            background: linear-gradient(135deg, #60a5fa, #3b82f6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .health-badge {
            background: linear-gradient(135deg, var(--card-bg), #0f172a);
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            padding: 1rem 1.5rem;
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .score-circle {
            width: 64px;
            height: 64px;
            border-radius: 50%;
            background: conic-gradient(
                <?php echo $health_score > 80 ? 'var(--accent-green)' : ($health_score > 50 ? 'var(--accent-yellow)' : 'var(--accent-red)'); ?> 
                <?php echo $health_score; ?>%, 
                #334155 0
            );
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.2rem;
            color: var(--text-light);
            position: relative;
        }

        .score-circle::before {
            content: '';
            position: absolute;
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background-color: var(--card-bg);
        }

        .score-text {
            position: relative;
            z-index: 2;
        }

        .health-info h3 {
            font-size: 1rem;
            color: var(--text-gray);
            font-weight: 500;
        }

        .health-info p {
            font-size: 1.3rem;
            font-weight: 700;
            color: <?php echo $health_score > 80 ? 'var(--accent-green)' : ($health_score > 50 ? 'var(--accent-yellow)' : 'var(--accent-red)'); ?>;
        }

        /* Grid de Resumen */
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2.5rem;
        }

        .summary-card {
            background-color: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.2s, border-color 0.2s;
        }

        .summary-card:hover {
            transform: translateY(-2px);
            border-color: var(--accent-blue);
        }

        .summary-card h4 {
            color: var(--text-gray);
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 0.5rem;
        }

        .summary-card .number {
            font-size: 2.2rem;
            font-weight: 700;
            color: var(--text-light);
        }

        .summary-card.danger .number { color: var(--accent-red); }
        .summary-card.warning .number { color: var(--accent-yellow); }
        .summary-card.success .number { color: var(--accent-green); }

        /* Secciones de Detalles */
        .audit-section {
            background-color: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            margin-bottom: 2rem;
            overflow: hidden;
        }

        .section-header {
            padding: 1.2rem 1.5rem;
            background-color: rgba(255, 255, 255, 0.02);
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .section-header h2 {
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .section-header .badge {
            background-color: var(--border-color);
            color: var(--text-gray);
            padding: 0.25rem 0.75rem;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .section-header.alert-danger .badge { background-color: rgba(239, 68, 68, 0.2); color: var(--accent-red); }
        .section-header.alert-warning .badge { background-color: rgba(245, 158, 11, 0.2); color: var(--accent-yellow); }
        .section-header.alert-success .badge { background-color: rgba(16, 185, 129, 0.2); color: var(--accent-green); }

        /* Tablas */
        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 0.9rem;
        }

        th {
            background-color: rgba(255, 255, 255, 0.01);
            color: var(--text-gray);
            font-weight: 600;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border-color);
        }

        td {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border-color);
            color: #e2e8f0;
        }

        tr:last-child td {
            border-bottom: none;
        }

        tr:hover td {
            background-color: rgba(255, 255, 255, 0.01);
        }

        .empty-state {
            padding: 2.5rem;
            text-align: center;
            color: var(--text-gray);
        }

        .empty-icon {
            font-size: 2.5rem;
            color: var(--accent-green);
            margin-bottom: 0.5rem;
        }

        .btn-action {
            background-color: var(--accent-blue);
            color: white;
            border: none;
            border-radius: 8px;
            padding: 0.5rem 1rem;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            transition: background-color 0.2s;
        }

        .btn-action:hover {
            background-color: #2563eb;
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <div>
                <h1>Auditoría y Salud de Base de Datos</h1>
                <p style="color: var(--text-gray); font-size: 0.9rem; margin-top: 0.25rem;">Panel inteligente de diagnóstico y coherencia de datos</p>
            </div>
            
            <div class="health-badge">
                <div class="score-circle">
                    <div class="score-text"><?php echo $health_score; ?>%</div>
                </div>
                <div class="health-info">
                    <h3>Índice de Salud</h3>
                    <p><?php echo $health_score > 90 ? 'Excelente' : ($health_score > 75 ? 'Bueno' : ($health_score > 50 ? 'Advertencia' : 'Crítico')); ?></p>
                </div>
            </div>
        </header>

        <!-- Resumen de Discrepancias -->
        <div class="summary-grid">
            <div class="summary-card <?php echo count($territory_mismatches) > 0 ? 'warning' : 'success'; ?>">
                <h4>Diferencias de Territorio</h4>
                <div class="number"><?php echo count($territory_mismatches); ?></div>
            </div>
            <div class="summary-card <?php echo count($multiple_active_stages) > 0 ? 'danger' : 'success'; ?>">
                <h4>Almas Activas Duplicadas</h4>
                <div class="number"><?php echo count($multiple_active_stages); ?></div>
            </div>
            <div class="summary-card <?php echo count($duplicate_obreros) > 0 ? 'danger' : 'success'; ?>">
                <h4>Obreros Duplicados</h4>
                <div class="number"><?php echo count($duplicate_obreros); ?></div>
            </div>
            <div class="summary-card <?php echo count($orphaned_stages) > 0 ? 'danger' : 'success'; ?>">
                <h4>Registros Huérfanos</h4>
                <div class="number"><?php echo count($orphaned_stages); ?></div>
            </div>
            <div class="summary-card <?php echo count($missing_fields) > 0 ? 'warning' : 'success'; ?>">
                <h4>Datos Incompletos</h4>
                <div class="number"><?php echo count($missing_fields); ?></div>
            </div>
        </div>

        <!-- SECCIÓN 1: Diferencias de Territorio -->
        <div class="audit-section">
            <div class="section-header <?php echo count($territory_mismatches) > 0 ? 'alert-warning' : 'alert-success'; ?>">
                <h2>Diferencias de Territorio (Discípulo vs Obrero)</h2>
                <div>
                    <span class="badge"><?php echo count($territory_mismatches); ?> inconsistencias</span>
                    <?php if (count($territory_mismatches) > 0): ?>
                        <a href="inspect_2125.php" class="btn-action" style="margin-left: 1rem;">Sincronizar Todo</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <?php if (empty($territory_mismatches)): ?>
                    <div class="empty-state">
                        <div class="empty-icon">✓</div>
                        <p>¡Excelente! Todos los discípulos están perfectamente alineados al territorio de sus obreros.</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID Alma</th>
                                <th>Discípulo</th>
                                <th>Etapa</th>
                                <th>Territorio Discípulo</th>
                                <th>Territorio Obrero</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($territory_mismatches as $row): ?>
                                <tr>
                                    <td><strong><?php echo $row['alma_id']; ?></strong></td>
                                    <td><?php echo $row['nombre'] . ' ' . $row['apellido']; ?></td>
                                    <td><span style="color: var(--accent-blue); font-weight: 500;"><?php echo $row['etapa']; ?></span></td>
                                    <td><span style="color: var(--accent-red);"><?php echo $row['terr_disc_nom'] ?: 'Sin Territorio'; ?></span></td>
                                    <td><span style="color: var(--accent-green); font-weight: 600;"><?php echo $row['terr_obr_nom'] ?: 'Sin Territorio'; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- SECCIÓN 2: Almas Activas en Múltiples Etapas -->
        <div class="audit-section">
            <div class="section-header <?php echo count($multiple_active_stages) > 0 ? 'alert-danger' : 'alert-success'; ?>">
                <h2>Almas con Estatus Activos en Múltiples Etapas Simultáneas</h2>
                <span class="badge"><?php echo count($multiple_active_stages); ?> almas</span>
            </div>
            <div class="table-responsive">
                <?php if (empty($multiple_active_stages)): ?>
                    <div class="empty-state">
                        <div class="empty-icon">✓</div>
                        <p>No hay almas con estatus activos en más de una etapa al mismo tiempo.</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID Alma</th>
                                <th>Nombre</th>
                                <th>Cédula</th>
                                <th>Estatus Alcance</th>
                                <th>Estatus Acompañamiento</th>
                                <th>Estatus Formación</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($multiple_active_stages as $row): ?>
                                <tr>
                                    <td><strong><?php echo $row['alma_id']; ?></strong></td>
                                    <td><?php echo $row['nombre'] . ' ' . $row['apellido']; ?></td>
                                    <td><?php echo $row['cedula'] ?: 'N/A'; ?></td>
                                    <td><span style="color: <?php echo $row['act_alcance'] > 0 ? 'var(--accent-yellow)' : 'var(--text-gray)'; ?>"><?php echo $row['estatus_alcance'] ?: 'Inactivo'; ?></span></td>
                                    <td><span style="color: <?php echo $row['act_acomp'] > 0 ? 'var(--accent-yellow)' : 'var(--text-gray)'; ?>"><?php echo $row['estatus_acomp'] ?: 'Inactivo'; ?></span></td>
                                    <td><span style="color: <?php echo $row['act_form'] > 0 ? 'var(--accent-yellow)' : 'var(--text-gray)'; ?>"><?php echo $row['estatus_form'] ?: 'Inactivo'; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- SECCIÓN 3: Obreros Duplicados -->
        <div class="audit-section">
            <div class="section-header <?php echo count($duplicate_obreros) > 0 ? 'alert-danger' : 'alert-success'; ?>">
                <h2>Obreros Duplicados (Misma Cédula)</h2>
                <span class="badge"><?php echo count($duplicate_obreros); ?> duplicados</span>
            </div>
            <div class="table-responsive">
                <?php if (empty($duplicate_obreros)): ?>
                    <div class="empty-state">
                        <div class="empty-icon">✓</div>
                        <p>No hay obreros duplicados con la misma cédula en el sistema.</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Cédula</th>
                                <th>Nombre Completo</th>
                                <th>Registros Duplicados</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($duplicate_obreros as $row): ?>
                                <tr>
                                    <td><strong><?php echo $row['cedula']; ?></strong></td>
                                    <td><?php echo ($row['nombre'] || $row['apellido']) ? ($row['nombre'] . ' ' . $row['apellido']) : 'Sin Nombre'; ?></td>
                                    <td><span style="color: var(--accent-red); font-weight: 600;"><?php echo $row['total_registros']; ?> registros</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- SECCIÓN 4: Registros Huérfanos -->
        <div class="audit-section">
            <div class="section-header <?php echo count($orphaned_stages) > 0 ? 'alert-danger' : 'alert-success'; ?>">
                <h2>Registros Huérfanos en Tablas de Etapas</h2>
                <span class="badge"><?php echo count($orphaned_stages); ?> huérfanos</span>
            </div>
            <div class="table-responsive">
                <?php if (empty($orphaned_stages)): ?>
                    <div class="empty-state">
                        <div class="empty-icon">✓</div>
                        <p>No hay registros huérfanos. Todas las etapas corresponden a almas válidas.</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Fila ID</th>
                                <th>Etapa</th>
                                <th>ID Alma Mapeado (Inexistente)</th>
                                <th>Tabla Afectada</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orphaned_stages as $row): ?>
                                <tr>
                                    <td><strong><?php echo $row['id']; ?></strong></td>
                                    <td><span style="color: var(--accent-red);"><?php echo $row['etapa_nombre']; ?></span></td>
                                    <td><?php echo $row['alma_id']; ?></td>
                                    <td><code><?php echo $row['tabla']; ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- SECCIÓN 5: Datos Incompletos en Etapas Activas -->
        <div class="audit-section">
            <div class="section-header <?php echo count($missing_fields) > 0 ? 'alert-warning' : 'alert-success'; ?>">
                <h2>Etapas Activas sin Obrero o sin Territorio</h2>
                <span class="badge"><?php echo count($missing_fields); ?> casos</span>
            </div>
            <div class="table-responsive">
                <?php if (empty($missing_fields)): ?>
                    <div class="empty-state">
                        <div class="empty-icon">✓</div>
                        <p>Todas las etapas activas tienen su Obrero y Territorio correctamente asignados.</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID Alma</th>
                                <th>Discípulo</th>
                                <th>Etapa</th>
                                <th>Territorio ID</th>
                                <th>Obrero (Cédula)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($missing_fields as $row): ?>
                                <tr>
                                    <td><strong><?php echo $row['alma_id']; ?></strong></td>
                                    <td><?php echo $row['nombre'] . ' ' . $row['apellido']; ?></td>
                                    <td><span style="color: var(--accent-blue);"><?php echo $row['etapa_nombre']; ?></span></td>
                                    <td>
                                        <span style="color: <?php echo !$row['territorio_id'] ? 'var(--accent-red)' : 'inherit'; ?>">
                                            <?php echo $row['territorio_id'] ?: 'FALTA TERRITORIO'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span style="color: <?php echo !$row['obrero'] ? 'var(--accent-red)' : 'inherit'; ?>">
                                            <?php echo $row['obrero'] ?: 'FALTA OBRERO'; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
<?php
$conn->close();
?>
