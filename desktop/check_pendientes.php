<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

// Solo administradores o pastores
if (!in_array($_SESSION['role'] ?? '', ['Admin', 'Pastor', 'Pastora'])) {
    http_response_code(403);
    echo "Acceso denegado.";
    exit;
}

// 1. Contar total de almas
$total_res = $conn->query("SELECT COUNT(*) as total FROM ALMAS");
$total_almas = $total_res ? $total_res->fetch_assoc()['total'] : 0;

// 2. Contar pendientes de normalizar
$query = "SELECT alma_id, nombre, apellido, estado, municipio, domicilio, sector 
          FROM ALMAS 
          WHERE (
              (domicilio IS NOT NULL AND TRIM(domicilio) != '') 
              OR (sector IS NOT NULL AND TRIM(sector) != '')
          )
          AND (estado IS NULL OR TRIM(estado) = '' OR municipio IS NULL OR TRIM(municipio) = '')";

$result = $conn->query($query);
$pendientes = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
$total_pendientes = count($pendientes);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Diagnóstico de Direcciones Pendientes</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #0f172a;
            color: #f1f5f9;
            padding: 40px;
            display: flex;
            justify-content: center;
        }
        .container {
            width: 100%;
            max-width: 900px;
            background: rgba(30, 41, 59, 0.7);
            border-radius: 12px;
            padding: 30px;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }
        h2 { color: #38bdf8; margin-top: 0; }
        .summary {
            display: flex;
            gap: 20px;
            margin-bottom: 30px;
        }
        .card {
            flex: 1;
            background: rgba(15, 23, 42, 0.6);
            padding: 15px;
            border-radius: 8px;
            text-align: center;
            border: 1px solid rgba(255, 255, 255, 0.02);
        }
        .card span {
            display: block;
            font-size: 28px;
            font-weight: 600;
            color: #38bdf8;
            margin-top: 5px;
        }
        .card.alert span {
            color: #f87171;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            text-align: left;
            padding: 12px;
            border-bottom: 1px solid #1e293b;
        }
        th {
            background-color: #0f172a;
            color: #94a3b8;
        }
        tr:hover {
            background-color: rgba(255, 255, 255, 0.02);
        }
        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: #94a3b8;
            text-decoration: none;
        }
        .back-link:hover { color: #38bdf8; }
    </style>
</head>
<body>
<div class="container">
    <h2>Diagnóstico de Direcciones</h2>
    <p>Este reporte muestra el estado de las direcciones estructuradas en la base de datos en tiempo real.</p>
    
    <div class="summary">
        <div class="card">
            Total Almas en BD
            <span><?php echo number_format($total_almas); ?></span>
        </div>
        <div class="card <?php echo $total_pendientes > 0 ? 'alert' : ''; ?>">
            Pendientes de Normalizar
            <span><?php echo number_format($total_pendientes); ?></span>
        </div>
    </div>

    <h3>Lista de Pendientes (Primeros 100)</h3>
    <?php if ($total_pendientes === 0): ?>
        <p style="color: #34d399; font-weight: 600;">✓ ¡Felicidades! No quedan direcciones pendientes de normalizar en la base de datos.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre y Apellido</th>
                    <th>Domicilio Original</th>
                    <th>Sector Original</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $count = 0;
                foreach ($pendientes as $p): 
                    if ($count >= 100) break;
                ?>
                    <tr>
                        <td><?php echo $p['alma_id']; ?></td>
                        <td><?php echo htmlspecialchars($p['nombre'] . ' ' . $p['apellido']); ?></td>
                        <td><?php echo htmlspecialchars($p['domicilio']); ?></td>
                        <td><?php echo htmlspecialchars($p['sector']); ?></td>
                    </tr>
                <?php 
                    $count++;
                endforeach; 
                ?>
            </tbody>
        </table>
    <?php endif; ?>

    <a href="dashboard.php" class="back-link">← Volver al Dashboard</a>
</div>
</body>
</html>
