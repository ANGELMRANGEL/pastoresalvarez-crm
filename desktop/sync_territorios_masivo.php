<?php
/**
 * scratch/sync_territorios_masivo.php
 * 
 * Actualiza masivamente el campo territorio_id en las tablas ETAPA_ALCANCE,
 * ETAPA_ACOMPANAMIENTO y ETAPA_FORMACION para que refleje el territorio del
 * obrero asignado (hacedor / acompañante / mentor).
 *
 * Si el alma es ella misma un obrero, se prioriza su propio territorio.
 * 
 * ADVERTENCIA: Ejecutar solo cuando sea necesario. Solo lectura segura.
 * Para ejecutar las actualizaciones, añade ?ejecutar=1 a la URL.
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/db_connection.php';

$execute = isset($_GET['ejecutar']) && $_GET['ejecutar'] == '1';

$tables = [
    'ETAPA_ALCANCE'        => ['obrero_col' => 'cedula_hacedor',     'label' => 'Alcance'],
    'ETAPA_ACOMPANAMIENTO' => ['obrero_col' => 'cedula_acompanante', 'label' => 'Acompañamiento'],
    'ETAPA_FORMACION'      => ['obrero_col' => 'cedula_mentor',      'label' => 'Formación'],
];

$results = [];

foreach ($tables as $table => $cfg) {
    $obrero_col = $cfg['obrero_col'];
    $label = $cfg['label'];

    // 1. Cuántos registros tienen territorio incorrecto o NULL
    $sql_check = "
        SELECT COUNT(*) as total
        FROM `$table` t
        JOIN ALMAS a ON t.alma_id = a.alma_id
        LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
        LEFT JOIN OBREROS assigned_o ON t.`$obrero_col` = assigned_o.cedula
        WHERE t.territorio_id IS DISTINCT FROM COALESCE(assigned_o.territorio_id, self_o.territorio_id)
           OR (t.territorio_id IS NULL AND COALESCE(assigned_o.territorio_id, self_o.territorio_id) IS NOT NULL)
    ";

    // Simplificado para MySQL (IS DISTINCT FROM no es soportado):
    $sql_check = "
        SELECT COUNT(*) as total
        FROM `$table` t
        JOIN ALMAS a ON t.alma_id = a.alma_id
        LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
        LEFT JOIN OBREROS assigned_o ON t.`$obrero_col` = assigned_o.cedula
        WHERE (t.territorio_id != COALESCE(assigned_o.territorio_id, self_o.territorio_id))
           OR (t.territorio_id IS NULL AND COALESCE(assigned_o.territorio_id, self_o.territorio_id) IS NOT NULL)
    ";

    $total_to_fix = 0;
    $affected = 0;

    try {
        $res = $conn->query($sql_check);
        if ($row = $res->fetch_assoc()) {
            $total_to_fix = (int)$row['total'];
        }
    } catch (Exception $e) {
        $results[$label] = ['error' => $e->getMessage()];
        continue;
    }

    if ($execute) {
        // 2. Actualizar: territorio_id = territorio del obrero asignado (o del alma si es obrero)
        $sql_update = "
            UPDATE `$table` t
            JOIN ALMAS a ON t.alma_id = a.alma_id
            LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
            LEFT JOIN OBREROS assigned_o ON t.`$obrero_col` = assigned_o.cedula
            SET t.territorio_id = COALESCE(assigned_o.territorio_id, self_o.territorio_id)
            WHERE COALESCE(assigned_o.territorio_id, self_o.territorio_id) IS NOT NULL
        ";

        try {
            $conn->query($sql_update);
            $affected = $conn->affected_rows;
        } catch (Exception $e) {
            $results[$label] = ['error' => $e->getMessage(), 'to_fix' => $total_to_fix];
            continue;
        }
    }

    $results[$label] = [
        'to_fix'   => $total_to_fix,
        'affected' => $affected,
        'error'    => null,
    ];
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Sincronizar Territorios</title>
    <style>
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; margin: 0; padding: 2rem; }
        h1 { color: #003764; border-bottom: 3px solid #003764; padding-bottom: 0.5rem; }
        .card {
            background: white; border-radius: 12px; padding: 1.5rem; margin-bottom: 1.5rem;
            box-shadow: 0 4px 6px rgba(0,0,0,0.07); border: 1px solid #e2e8f0;
        }
        .card h2 { margin: 0 0 1rem 0; font-size: 1.2rem; }
        .stats { display: flex; gap: 1.5rem; flex-wrap: wrap; margin: 1rem 0; }
        .stat { text-align: center; padding: 1rem 1.5rem; border-radius: 10px; min-width: 130px; }
        .stat.orange { background: #fff3e0; border: 1px solid #ffcc80; }
        .stat.green  { background: #e8f5e9; border: 1px solid #a5d6a7; }
        .stat.red    { background: #ffebee; border: 1px solid #ef9a9a; }
        .stat .num   { font-size: 2.5rem; font-weight: 800; margin-bottom: 4px; }
        .stat .lbl   { font-size: 0.8rem; font-weight: 600; color: #555; text-transform: uppercase; }
        .stat.orange .num { color: #ef6c00; }
        .stat.green  .num { color: #2e7d32; }
        .stat.red    .num { color: #c62828; }
        .btn {
            display: inline-block; padding: 12px 30px; border-radius: 8px;
            font-weight: 700; font-size: 0.95rem; cursor: pointer; text-decoration: none;
            text-transform: uppercase; letter-spacing: 0.5px; transition: all 0.2s;
        }
        .btn-primary { background: #003764; color: white; }
        .btn-primary:hover { background: #00509e; }
        .btn-danger  { background: #c62828; color: white; }
        .btn-danger:hover  { background: #e53935; }
        .warning { background: #fff3e0; border: 1px solid #ffcc80; border-radius: 8px; padding: 1rem; margin-bottom: 1.5rem; color: #e65100; font-weight: 600; }
        .error-box { background: #ffebee; border-radius: 8px; padding: 1rem; color: #c62828; font-weight: 600; font-size: 0.9rem; }
        .executed-banner { background: #e8f5e9; border: 1px solid #a5d6a7; border-radius: 8px; padding: 1rem; margin-bottom: 1rem; color: #2e7d32; font-weight: 700; }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th { background: #f8fafc; text-align: left; padding: 10px 14px; border-bottom: 2px solid #e2e8f0; font-weight: 700; color: #555; text-transform: uppercase; font-size: 0.8rem; }
        td { padding: 12px 14px; border-bottom: 1px solid #e2e8f0; font-weight: 500; }
        tr:hover td { background: #f8fafc; }
    </style>
</head>
<body>

<h1>🔄 Sincronización Masiva de Territorios</h1>
<p style="color:#555;">Actualiza el campo <code>territorio_id</code> en las tablas de etapa, asignándolo según el territorio del obrero (hacedor / acompañante / mentor) asociado a cada alma.</p>

<?php if ($execute): ?>
    <div class="executed-banner">✅ Sincronización EJECUTADA. Los territorios han sido actualizados.</div>
<?php else: ?>
    <div class="warning">
        ⚠️ Modo Vista Previa. Los datos <strong>NO</strong> han sido modificados.<br>
        Para ejecutar la actualización real, haz clic en el botón de abajo.
    </div>
<?php endif; ?>

<div class="card">
    <h2>Resumen por Etapa</h2>
    <table>
        <thead>
            <tr>
                <th>Etapa</th>
                <th>Registros con Territorio Incorrecto</th>
                <?php if ($execute): ?><th>Registros Actualizados</th><?php endif; ?>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($results as $label => $r): ?>
            <tr>
                <td><strong><?php echo $label; ?></strong></td>
                <td>
                    <?php if ($r['error']): ?>
                        <span style="color: #c62828;">Error al contar</span>
                    <?php else: ?>
                        <strong><?php echo $r['to_fix']; ?></strong> registros
                    <?php endif; ?>
                </td>
                <?php if ($execute): ?>
                <td>
                    <?php if ($r['error']): ?>
                        <span style="color: #c62828;">–</span>
                    <?php else: ?>
                        <strong style="color: #2e7d32;"><?php echo $r['affected']; ?></strong> filas modificadas
                    <?php endif; ?>
                </td>
                <?php endif; ?>
                <td>
                    <?php if ($r['error']): ?>
                        <div class="error-box">Error: <?php echo htmlspecialchars($r['error']); ?></div>
                    <?php elseif (!$execute): ?>
                        <span style="color:#ef6c00;">⏳ Pendiente de ejecución</span>
                    <?php else: ?>
                        <span style="color:#2e7d32;">✅ Actualizado</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div style="display: flex; gap: 1rem; margin-top: 1rem;">
    <?php if (!$execute): ?>
        <a href="?ejecutar=1" class="btn btn-danger" onclick="return confirm('¿Confirmas la actualización masiva de territorios en las 3 tablas de etapa?')">
            ⚡ Ejecutar Actualización Masiva
        </a>
    <?php else: ?>
        <a href="?" class="btn btn-primary">🔁 Volver a Vista Previa</a>
    <?php endif; ?>
    <a href="dashboard.php" class="btn btn-primary">← Volver al Dashboard</a>
</div>

</body>
</html>
