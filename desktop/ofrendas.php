<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

// 1. Seguridad: Solo Pastor
if ($_SESSION['role'] !== 'Pastor' && $_SESSION['role'] !== 'Admin') {
    header("Location: dashboard.php");
    exit;
}

$page_title = 'Control de Ofrendas';
require_once '../includes/sidebar.php';

// 2. Lógica de Fechas (Semana Seleccionada)
$current_year_iso = date('o');
$current_week = date('W');
$current_year = date('Y');
$current_month = date('n');

$selected_val = isset($_GET['week']) ? $_GET['week'] : 'all';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

if ($selected_val === 'current-month') {
    $start_date = date('Y-m-01');
    $end_date = date('Y-m-t');
} elseif ($selected_val === 'current-year') {
    $start_date = date('Y-01-01');
    $end_date = date('Y-12-31');
} elseif ($selected_val === 'all') {
    $start_date = '1900-01-01';
    $end_date = '2100-12-31';
} else {
    // Validar y parsear semana
    if (!preg_match('/^\d{4}-W\d{2}$/', $selected_val)) {
        $selected_val = $current_year_iso . '-W' . $current_week;
    }
    list($year, $week) = explode('-W', $selected_val);

    $dto = new DateTime();
    $dto->setISODate((int) $year, (int) $week);
    $start_date = $dto->format('Y-m-d');
    $dto->modify('+6 days');
    $end_date = $dto->format('Y-m-d');
}

// Generar opciones para el select (últimas 52 semanas)
$week_options = [];
$meses = [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];
$week_options['all'] = "Todo el Historial";
$week_options['current-month'] = "Todo el Mes de " . $meses[$current_month];
$week_options['current-year'] = "Todo el Año " . $current_year;

$iter_date = new DateTime();
$iter_date->setISODate((int) $current_year_iso, (int) $current_week); // Iniciar en semana actual

for ($i = 0; $i < 52; $i++) {
    $w = $iter_date->format('W');
    $y = $iter_date->format('o');
    $val = $y . '-W' . $w;

    $sd = $iter_date->format('d/m');
    $ed_clone = clone $iter_date;
    $ed_clone->modify('+6 days');
    $ed = $ed_clone->format('d/m');

    $week_options[$val] = "Semana $w ($sd - $ed)";
    $iter_date->modify('-1 week');
}

// 3. Consultas SQL

// --- Inicializar totales en 0 para mostrar siempre los botones ---
$defined_methods = ['Pago Móvil', 'Transferencia', 'Zelle', 'Binance', 'PayPal'];
$totales = [];
foreach ($defined_methods as $m) {
    $is_usd = in_array($m, ['Zelle', 'Binance', 'PayPal']);
    $totales[$m] = [
        'total' => 0,
        'cantidad' => 0,
        'simbolo' => $is_usd ? '$' : 'Bs'
    ];
}

// A. Totales por Método de Pago (Semana Seleccionada)
$sql_status_cond = "";
if ($status_filter !== 'all') {
    $status_val = (int) $status_filter;
    $sql_status_cond = " AND O.pendiente = $status_val";
}

$sql_totales = "SELECT forma_de_pago, SUM(monto) as total, COUNT(*) as cantidad 
                FROM OFRENDAS 
                WHERE (COALESCE(NULLIF(fecha_de_la_transaccion, '0000-00-00'), marca_temporal) BETWEEN ? AND ?)
                AND pendiente = 1
                GROUP BY forma_de_pago";
$stmt_totales = $conn->prepare($sql_totales);
$stmt_totales->bind_param("ss", $start_date, $end_date);
$stmt_totales->execute();
$result_totales = $stmt_totales->get_result();

$gran_total_bs = 0;
$gran_total_usd = 0;

if ($result_totales) {
    while ($row = $result_totales->fetch_assoc()) {
        $metodo = $row['forma_de_pago'];
        $monto = (float) $row['total'];

        // Determinar moneda visualmente para el gran total
        $is_usd = in_array($metodo, ['Zelle', 'Binance', 'PayPal', 'Efectivo USD']);
        if ($is_usd)
            $gran_total_usd += $monto;
        else
            $gran_total_bs += $monto;

        // Si el método viene de la BD y no estaba en la lista inicial (ej: Efectivo), lo agregamos
        if (!isset($totales[$metodo])) {
            $simbolo = $is_usd ? '$' : 'Bs';
            $totales[$metodo] = ['total' => 0, 'cantidad' => 0, 'simbolo' => $simbolo];
        }

        $totales[$metodo]['total'] = $monto;
        $totales[$metodo]['cantidad'] = (int) $row['cantidad'];
    }
}

// B. Lista de Ofrendas de la Semana
$order_by = "O.marca_temporal DESC, O.id DESC";
if ($status_filter === 'all') {
    $order_by = "O.marca_temporal DESC, O.id DESC";
}

$sql_lista = "SELECT O.*, A.telefono 
              FROM OFRENDAS O
              LEFT JOIN ALMAS A ON REPLACE(REPLACE(O.cedula_de_identidad, '.', ''), ' ', '') = A.cedula
              WHERE (COALESCE(NULLIF(O.fecha_de_la_transaccion, '0000-00-00'), O.marca_temporal) BETWEEN ? AND ?)
              $sql_status_cond
              GROUP BY O.id
              ORDER BY $order_by";
$stmt_lista = $conn->prepare($sql_lista);
$stmt_lista->bind_param("ss", $start_date, $end_date);
$stmt_lista->execute();
$result_lista = $stmt_lista->get_result();
?>

<style>
    /* Reutilizando variables y estilos base del dashboard */
    :root {
        --primary: #003764;
        --primary-light: #e6f0fa;
        --text-dark: #1f2937;
        --text-gray: #6b7280;
        --bg-page: #f8f9fa;
        --white: #ffffff;
        --radius: 16px;
        --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
    }

    /* body { background-color: var(--bg-page); font-family: 'Inter', sans-serif; color: var(--text-dark); } */

    .dashboard-header {
        background: linear-gradient(135deg, #0a2540 0%, #003764 100%);
        padding: 0.8rem 2rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-shadow: var(--shadow-sm);
        position: sticky;
        top: 0;
        z-index: 1000;
        border-radius: 15px;
        width: 100%;
        margin: 0 auto 1rem auto;
        color: white;
        box-sizing: border-box;
    }

    .header-title-container {
        position: absolute;
        left: 50%;
        transform: translateX(-50%);
        text-align: center;
        width: auto;
        white-space: nowrap;
    }

    .header-title-container h1 {
        font-size: 1.2rem;
        font-weight: 800;
        margin: 0;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .btn-back-header {
        color: white;
        text-decoration: none;
        font-size: 1.2rem;
        z-index: 10;
    }

    .header-user-info {
        font-size: 0.9rem;
        font-weight: 600;
        z-index: 10;
    }

    .dashboard-wrapper {
        width: 100%;
        margin: 0 auto;
        padding: 0;
    }

    /* --- Bento Grid para Totales --- */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }

    @media (min-width: 1280px) {
        .stats-grid {
            display: flex;
            flex-wrap: nowrap;
            gap: 12px;
        }

        .stat-card {
            flex: 1;
            min-width: 0;
            padding: 15px 10px;
        }

        .stat-value {
            font-size: 1.4rem !important;
        }

        .stat-label {
            font-size: 0.8rem !important;
        }

        .stat-img {
            height: 30px !important;
            margin-bottom: 5px !important;
        }
    }

    .stat-card {
        background: var(--white);
        border-radius: var(--radius);
        padding: 20px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        border: 1px solid rgba(0, 0, 0, 0.02);
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }

    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
    }

    .stat-label {
        font-size: 0.9rem;
        font-weight: 600;
        color: var(--text-gray);
        margin-bottom: 15px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .stat-value {
        font-size: 1.8rem;
        font-weight: 800;
        color: var(--primary);
        margin-bottom: 5px;
    }

    .stat-count {
        font-size: 0.85rem;
        color: #8898aa;
        font-weight: 500;
        background: #f6f9fc;
        padding: 4px 12px;
        border-radius: 20px;
    }

    .stat-icon {
        font-size: 1.2rem;
    }

    .stat-img {
        height: 45px;
        width: auto;
        object-fit: contain;
        margin-bottom: 10px;
        filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.1));
    }

    /* Tarjetas de Resumen Total */
    .summary-card {
        background: linear-gradient(145deg, #ffffff, #f0f4f8);
        border-left: 5px solid;
        align-items: center;
        text-align: center;
    }

    .summary-card .stat-value {
        font-size: 2.2rem;
    }

    /* --- Sección de Lista (Estilo Alcance) --- */
    .list-section {
        background: var(--white);
        border-radius: var(--radius);
        box-shadow: var(--shadow-sm);
        overflow: hidden;
        display: block;
        animation: slideDown 0.3s ease-out;
    }

    @keyframes slideDown {
        from {
            opacity: 0;
            transform: translateY(-10px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .list-header {
        padding: 15px 20px;
        border-bottom: 1px solid #eee;
        display: flex;
        justify-content: space-between;
        align-items: center;
        background-color: #f8f9fa;
    }

    .list-title {
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--primary);
        margin: 0;
    }

    .table-responsive {
        width: 100%;
        overflow-x: auto;
    }

    .custom-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.9rem;
    }

    .custom-table th {
        background-color: #f1f5f9;
        color: var(--text-gray);
        font-weight: 600;
        text-align: left;
        padding: 12px 15px;
        border-bottom: 2px solid #e5e7eb;
        white-space: nowrap;
    }

    .custom-table td {
        padding: 12px 15px;
        border-bottom: 1px solid #f3f4f6;
        color: var(--text-dark);
        vertical-align: middle;
    }

    .custom-table tr:hover {
        background-color: #f9fafb;
    }

    .peticion-cell {
        max-width: 300px;
        white-space: normal;
        word-wrap: break-word;
        font-size: 0.85rem;
        line-height: 1.4;
    }

    .monto-editable {
        cursor: pointer;
        padding: 4px 8px;
        border-radius: 4px;
        transition: background 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }

    .monto-editable:hover {
        background-color: var(--primary-light);
    }

    .monto-editable::after {
        content: '✏️';
        font-size: 0.7rem;
        opacity: 0.5;
    }

    .badge {
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 0.75rem;
        font-weight: 600;
    }

    .badge-bs {
        background-color: #e0f2fe;
        color: #0369a1;
    }

    .badge-usd {
        background-color: #dcfce7;
        color: #15803d;
    }

    /* Botón Toggle */
    .btn-toggle-list {
        background-color: var(--primary);
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 8px;
        font-weight: 600;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0 auto 30px auto;
        transition: background 0.2s;
    }

    .btn-toggle-list:hover {
        background-color: #002a4a;
    }

    .week-info {
        text-align: center;
        margin-bottom: 20px;
        color: var(--text-gray);
        font-size: 0.9rem;
        display: flex;
        justify-content: center;
        gap: 15px;
        flex-wrap: wrap;
    }

    /* --- Estilos del Modal --- */
    .modal-base {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        background: rgba(10, 37, 64, 0.8);
        backdrop-filter: blur(8px);
        display: none;
        justify-content: center;
        align-items: center;
        z-index: 999999;
        padding: 20px;
        box-sizing: border-box;
    }

    .modal-base.show {
        display: flex;
        animation: fadeIn 0.3s ease;
    }

    .modal-card {
        background: white;
        border-radius: var(--radius);
        width: 100%;
        max-width: 500px;
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
        overflow: hidden;
        transform: translateY(20px);
        transition: transform 0.3s ease;
    }

    .modal-base.show .modal-card {
        transform: translateY(0);
    }

    .modal-header {
        background: var(--primary);
        color: white;
        padding: 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .modal-body {
        padding: 25px;
        max-height: 70vh;
        overflow-y: auto;
    }

    .modal-footer {
        padding: 15px 25px;
        border-top: 1px solid #eee;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }

    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 15px;
        margin-bottom: 15px;
    }

    .form-group {
        margin-bottom: 15px;
        display: flex;
        flex-direction: column;
        gap: 5px;
    }

    .form-group label {
        font-size: 0.85rem;
        font-weight: 600;
        color: var(--text-gray);
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
        padding: 10px;
        border: 1px solid #ddd;
        border-radius: 8px;
        font-family: inherit;
        font-size: 0.95rem;
    }

    .btn-modal {
        padding: 10px 20px;
        border-radius: 8px;
        border: none;
        font-weight: 600;
        cursor: pointer;
        transition: 0.2s;
    }

    .btn-save {
        background: var(--primary);
        color: white;
    }

    .btn-cancel {
        background: #eee;
        color: var(--text-dark);
    }

    /* Estilos Captura Miniatura */
    .capture-thumbnail {
        width: 50px;
        height: 35px;
        object-fit: cover;
        border-radius: 6px;
        cursor: pointer;
        border: 1px solid #ddd;
        transition: transform 0.2s, box-shadow 0.2s;
    }

    .capture-thumbnail:hover {
        transform: scale(1.1);
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
    }

    .grayscale {
        filter: grayscale(100%);
        opacity: 0.6;
    }

    /* Visor de Imágenes overlay */
    #imageViewer {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        background: rgba(0, 0, 0, 0.85);
        backdrop-filter: blur(5px);
        display: none;
        justify-content: center;
        align-items: center;
        z-index: 1000000;
    }

    #imageViewer.show {
        display: flex;
        animation: fadeIn 0.3s ease;
    }

    #imageViewer img {
        max-width: 90%;
        max-height: 90%;
        border-radius: 8px;
        box-shadow: 0 0 30px rgba(0, 0, 0, 0.5);
    }

    .close-viewer {
        position: absolute;
        top: 20px;
        right: 30px;
        color: white;
        font-size: 40px;
        cursor: pointer;
    }

    @keyframes fadeIn {
        from {
            opacity: 0;
        }

        to {
            opacity: 1;
        }
    }
</style>

<div class="dashboard-header">
    <a href="dashboard.php" class="btn-back-header">⬅</a>
    <div class="header-title-container">
        <h1><?php echo mb_strtoupper($page_title); ?></h1>
    </div>
    <div class="header-user-info">Hola, <?php echo htmlspecialchars($_SESSION['username'] ?? 'Usuario'); ?></div>
</div>

<div class="dashboard-wrapper">

    <div class="week-info">
        <form action="" method="GET" id="filterForm" style="display: flex; gap: 10px;">
            <select name="status" id="statusSelector" onchange="document.getElementById('filterForm').submit()"
                style="padding: 8px; border-radius: 8px; border: 1px solid #ccc; font-family: inherit; font-size: 0.95rem; color: var(--primary); background-color: white; cursor: pointer; font-weight: bold;">
                <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>📋 Todas las Transferencias
                </option>
                <option value="1" <?php echo $status_filter === '1' ? 'selected' : ''; ?>>📍 Solo Pendientes</option>
                <option value="0" <?php echo $status_filter === '0' ? 'selected' : ''; ?>>✅ Solo Consolidados</option>
            </select>

            <select name="week" id="weekSelector" onchange="document.getElementById('filterForm').submit()"
                style="padding: 8px; border-radius: 8px; border: 1px solid #ccc; font-family: inherit; font-size: 0.95rem; color: var(--text-dark); background-color: white; cursor: pointer;">
                <?php foreach ($week_options as $val => $label): ?>
                    <option value="<?php echo $val; ?>" <?php echo $val === $selected_val ? 'selected' : ''; ?>>
                        <?php echo $label; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>

        <button class="btn-submit" style="padding: 8px 20px; font-size: 0.9rem; margin: 0; background: #28a745;"
            onclick="openRegistrationModal()">➕ Registrar Ofrenda</button>
    </div>

    <!-- DASHBOARD: Tarjetas de Totales -->
    <div class="stats-grid">
        <!-- Tarjeta Total Bs -->
        <div class="stat-card summary-card" style="border-left-color: #007bff;">
            <div class="stat-label"><span class="stat-icon">🇻🇪</span> Total Bolívares</div>
            <div class="stat-value"><?php echo number_format($gran_total_bs, 2, ',', '.'); ?> <small
                    style="font-size: 0.5em;">Bs</small></div>
            <div class="stat-count">Total Periodo</div>
        </div>

        <!-- Tarjeta Total USD -->
        <div class="stat-card summary-card" style="border-left-color: #28a745;">
            <div class="stat-label"><span class="stat-icon">🇺🇸</span> Total Divisas</div>
            <div class="stat-value"><?php echo number_format($gran_total_usd, 2, '.', ','); ?> <small
                    style="font-size: 0.5em;">$</small></div>
            <div class="stat-count">Total Periodo</div>
        </div>

        <!-- Tarjetas Individuales por Método -->
        <?php foreach ($totales as $metodo => $data): ?>
            <div class="stat-card">
                <?php
                $img_src = '';
                if ($metodo == 'Pago Móvil')
                    $img_src = '../app/ofrendas/assets/pmovil.png';
                elseif ($metodo == 'Transferencia')
                    $img_src = '../app/ofrendas/assets/transferencia.png';
                elseif ($metodo == 'Zelle')
                    $img_src = '../app/ofrendas/assets/zelle.png';
                elseif ($metodo == 'Binance')
                    $img_src = '../app/ofrendas/assets/binance.png';
                elseif ($metodo == 'PayPal')
                    $img_src = '../app/ofrendas/assets/paypal.png';

                // Determinar formato según moneda
                $decimal_sep = $data['simbolo'] === '$' ? '.' : ',';
                $thousand_sep = $data['simbolo'] === '$' ? ',' : '.';
                ?>
                <?php if ($img_src): ?><img src="<?php echo $img_src; ?>" alt="<?php echo $metodo; ?>"
                        class="stat-img"><?php endif; ?>

                <div class="stat-value" style="font-size: 1.6rem;">
                    <?php echo number_format($data['total'], 2, $decimal_sep, $thousand_sep); ?>
                    <small style="font-size: 0.6em;"><?php echo $data['simbolo']; ?></small>
                </div>
                <div class="stat-count"><?php echo $data['cantidad']; ?> transacciones</div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- LISTA: Tabla de Datos -->
    <div id="ofrendas-list" class="list-section">
        <div class="list-header">
            <h3 class="list-title">
                <?php
                if ($status_filter === 'all')
                    echo '📋 Todas las Transferencias';
                elseif ($status_filter === '1')
                    echo '📍 Pagos por Revisar';
                else
                    echo '✅ Historial Consolidado';
                ?>
            </h3>
            <!-- Aquí podrías agregar botones de exportar o filtros si lo deseas -->
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <?php if ($status_filter !== '0'): ?>
                    <button id="btnToggleAll" class="btn-submit"
                        style="padding: 8px 15px; font-size: 0.8rem; background-color: #007bff;"
                        onclick="toggleAllRows()">Marcar todos</button>
                    <button class="btn-submit" style="padding: 8px 15px; font-size: 0.8rem; background-color: #007bff;"
                        onclick="consolidarRevisados()">Consolidar</button>
                <?php endif; ?>
                <?php if ($status_filter === '0'): ?>
                    <button class="btn-submit" style="padding: 8px 15px; font-size: 0.8rem; background-color: #e67e22;"
                        onclick="revertBulkToPending()">↩️ Volver Pendientes</button>
                <?php endif; ?>
                <a href="generar_ofrendas_excel.php?start=<?php echo $start_date; ?>&end=<?php echo $end_date; ?>&status=<?php echo $status_filter; ?>" 
                   class="btn-submit" 
                   style="padding: 8px 15px; font-size: 0.8rem; background-color: #28a745; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; color: white; border-radius: 8px; font-weight: 600; border: none; cursor: pointer;">
                   📊 Exportar Tabla
                </a>


            </div>
        </div>
        <div class="table-responsive">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th style="text-align: center;">Pendiente</th>
                        <th>Registro Sist.</th>
                        <th>Cédula</th>
                        <th>Nombre</th>
                        <th>Vía de Pago</th>
                        <th>Referencia</th>
                        <th>Fecha</th>
                        <th style="text-align: right;">Monto Bs</th>
                        <th style="text-align: right;">Monto $</th>
                        <th style="text-align: center;">Capture</th>
                        <th style="text-align: center;">Petición</th>
                        <th style="text-align: center;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if ($result_lista->num_rows > 0) {
                        while ($row = $result_lista->fetch_assoc()) {
                            $is_usd = in_array($row['forma_de_pago'], ['Zelle', 'Binance', 'PayPal', 'Efectivo USD']);
                            $badge_class = $is_usd ? 'badge-usd' : 'badge-bs';

                            // Formatear fecha
                            $fecha = new DateTime($row['fecha_de_la_transaccion']);
                            $fecha_fmt = $fecha->format('d/m/Y');


                            $monto = (float) ($row['monto'] ?? 0);
                            $monto_bs = number_format($monto, 2, ',', '.');
                            $monto_usd = number_format($monto, 2, '.', ',');
                            ?>
                            <tr data-id="<?php echo $row['id']; ?>">
                                <td style="text-align: center; vertical-align: middle;">
                                    <?php if ($row['pendiente'] == 1): ?>
                                        <div class="toggle-pendiente" data-id="<?php echo $row['id']; ?>" data-marked="false"
                                            style="cursor: pointer; width: 18px; height: 18px; border-radius: 50%; border: 2px solid #007bff; background-color: transparent; margin: 0 auto; transition: background-color 0.2s;"
                                            title="Marcar para consolidar"></div>
                                    <?php else: ?>
                                        <div style="width: 18px; height: 18px; border-radius: 50%; background-color: #28a745; margin: 0 auto;"
                                            title="Consolidado"></div>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size: 0.75rem; color: #666; white-space: nowrap;">
                                    <?php
                                    $reg_date = new DateTime($row['marca_temporal']);
                                    echo $reg_date->format('d/m H:ia');
                                    ?>
                                </td>
                                <td><?php echo htmlspecialchars($row['cedula_de_identidad']); ?></td>
                                <td><strong><?php echo htmlspecialchars($row['nombre_y_apellido']); ?></strong></td>
                                <td><span
                                        class="badge <?php echo $badge_class; ?>"><?php echo htmlspecialchars($row['forma_de_pago']); ?></span>
                                </td>
                                <td style="font-family: monospace;">
                                    <?php echo htmlspecialchars($row['comprobante_ultimos_6_digitos']); ?>
                                </td>
                                <td><?php echo $fecha_fmt; ?></td>
                                <td style="font-weight: bold; text-align: right;">
                                    <span class="monto-editable"
                                        onclick="editMonto(<?php echo (int) $row['id']; ?>, '<?php echo number_format($monto, 2, '.', ''); ?>', 'Bs')"><?php echo !$is_usd ? $monto_bs : ''; ?></span>
                                </td>
                                <td style="font-weight: bold; text-align: right; color: #15803d;">
                                    <span class="monto-editable"
                                        onclick="editMonto(<?php echo (int) $row['id']; ?>, '<?php echo number_format($monto, 2, '.', ''); ?>', '$')"><?php echo $is_usd ? $monto_usd : ''; ?></span>
                                </td>
                                <td style="text-align: center;">
                                    <?php
                                    $has_capture = !empty($row['comprobante_imagen']);
                                    $img_path = $has_capture ? '../uploads/comprobantes/' . $row['comprobante_imagen'] : '../assets/images/default.png';
                                    $is_pdf = $has_capture && strtolower(pathinfo($row['comprobante_imagen'], PATHINFO_EXTENSION)) === 'pdf';

                                    if ($is_pdf): ?>
                                        <a href="<?php echo $img_path; ?>" target="_blank"
                                            style="text-decoration:none; font-size:1.5rem;" title="Ver PDF">📄</a>
                                    <?php else: ?>
                                        <img src="<?php echo $img_path; ?>"
                                            class="capture-thumbnail <?php echo !$has_capture ? 'grayscale' : ''; ?>"
                                            onclick="<?php echo $has_capture ? "openImageViewer('$img_path')" : ""; ?>"
                                            title="<?php echo $has_capture ? "Ver comprobante" : "Sin comprobante"; ?>">
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <?php if (!empty($row['peticion_de_oracion'])): ?>
                                        <button class="btn-submit btn-view-petition"
                                            style="padding: 4px 10px; font-size: 0.75rem; background-color: #007bff;"
                                            data-petition="<?php echo htmlspecialchars(preg_replace("/\r|\n/", " ", (string) ($row['peticion_de_oracion'] ?? '')), ENT_QUOTES); ?>"
                                            data-phone="<?php echo htmlspecialchars((string) ($row['telefono'] ?? ''), ENT_QUOTES); ?>"
                                            data-name="<?php echo htmlspecialchars((string) ($row['nombre_y_apellido'] ?? ''), ENT_QUOTES); ?>">
                                            Ver Petición
                                        </button>
                                    <?php else: ?>
                                        <span style="color: #ccc; font-size: 0.75rem;">Sin petición</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center; white-space: nowrap;">
                                    <?php if ($row['pendiente'] == 0): ?>
                                        <button onclick="revertToPending(<?php echo $row['id']; ?>)" title="Volver a Pendientes"
                                            style="background: none; border: none; cursor: pointer; font-size: 1.1rem; padding: 2px 5px;">↩️</button>
                                    <?php endif; ?>
                                    <button onclick="deleteOffering(<?php echo $row['id']; ?>, this)" title="Eliminar ofrenda"
                                        style="background: none; border: none; cursor: pointer; font-size: 1.1rem; padding: 2px 5px;">🗑️</button>
                                </td>
                            </tr>
                                <?php
                        }
                    } else {
                        echo '<tr><td colspan="10" style="text-align:center; padding: 20px;">No hay ofrendas registradas.</td></tr>';
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- Modal de Registro Manual -->


<!-- Modal de Petición y WhatsApp -->


<script>
    document.addEventListener('DOMContentLoaded', function () {
        const toggles = document.querySelectorAll('.toggle-pendiente');

        toggles.forEach(toggle => {
            toggle.addEventListener('click', function () {
                const isMarked = this.getAttribute('data-marked') === 'true';

                if (isMarked) {
                    this.setAttribute('data-marked', 'false');
                    this.style.backgroundColor = 'transparent';
                } else {
                    this.setAttribute('data-marked', 'true');
                    this.style.backgroundColor = '#007bff';
                }
                updateToggleAllButtonText();
            });
        });
        updateToggleAllButtonText();
    });

    function updateToggleAllButtonText() {
        const btn = document.getElementById('btnToggleAll');
        if (!btn) return;

        const toggles = document.querySelectorAll('.toggle-pendiente');
        let anyMarked = false;
        toggles.forEach(t => {
            if (t.getAttribute('data-marked') === 'true') {
                anyMarked = true;
            }
        });

        if (anyMarked) {
            btn.textContent = 'Desmarcar todos';
            btn.style.backgroundColor = '#6c757d';
        } else {
            btn.textContent = 'Marcar todos';
            btn.style.backgroundColor = '#007bff';
        }
    }

    function toggleAllRows() {
        const btn = document.getElementById('btnToggleAll');
        const toggles = document.querySelectorAll('.toggle-pendiente');
        const isMarkAction = btn.textContent === 'Marcar todos';
        const newColor = isMarkAction ? '#007bff' : 'transparent';
        const newStatus = isMarkAction ? 1 : 0;

        toggles.forEach(t => {
            t.setAttribute('data-marked', isMarkAction ? 'true' : 'false');
            t.style.backgroundColor = newColor;
        });
        updateToggleAllButtonText();

        // Opcional: Podrías querer guardar este estado en la BD inmediatamente, 
        // pero como tenemos un botón "Consolidar", tal vez solo baste con la UI.
        // Sin embargo, el toggle individual sí guarda en BD.
        // Para ser consistentes con el flujo del pastor, haremos que el toggle individual 
        // sea el que guarda, y "Consolidar" sea el que procese los desmarcadores.
        // Pero si el pastor quiere que "Marcar/Desmarcar todos" también sea persistente, 
        // deberíamos llamar a una API bulk. 
        // Vamos a dejarlo como ayuda visual para luego darle a "Consolidar".
    }

    // --- Detectar cambio de método para mostrar badge de obligatorio ---
    function onMetodoChange(selectEl) {
        const usdMethods = ['Zelle', 'Binance', 'PayPal', 'Efectivo USD'];
        const badge = document.getElementById('captureRequiredBadge');
        if (badge) {
            badge.style.display = usdMethods.includes(selectEl.value) ? 'inline' : 'none';
        }
    }

    function openRegistrationModal() {
        document.getElementById('registrationModal').classList.add('show');
    }

    function closeRegistrationModal() {
        document.getElementById('registrationModal').classList.remove('show');
        document.getElementById('manualRegistrationForm').reset();
        const badge = document.getElementById('captureRequiredBadge');
        if (badge) badge.style.display = 'none';
    }

    function submitManualRegistration() {
        const form = document.getElementById('manualRegistrationForm');
        const metodo = form.metodo.value;
        const usdMethods = ['Zelle', 'Binance', 'PayPal', 'Efectivo USD'];
        const fileInput = document.getElementById('comprobante_imagen');

        // Validación de campos obligatorios básicos
        const required = ['cedula', 'nombre', 'metodo', 'monto', 'fecha'];
        for (let field of required) {
            if (!form[field] || !form[field].value.trim()) {
                alert('Por favor complete todos los campos obligatorios.');
                return;
            }
        }

        // Validación: capture obligatorio para divisas
        if (usdMethods.includes(metodo) && (!fileInput || !fileInput.files || fileInput.files.length === 0)) {
            alert('El capture del comprobante es obligatorio para pagos en divisas (Zelle, Binance, PayPal, Efectivo USD).');
            fileInput && fileInput.focus();
            return;
        }

        const formData = new FormData();
        formData.append('action', 'registrar_manual');
        formData.append('cedula', form.cedula.value.trim());
        formData.append('nombre', form.nombre.value.trim());
        formData.append('metodo', metodo);
        formData.append('referencia', form.referencia.value.trim());
        formData.append('monto', form.monto.value);
        formData.append('fecha', form.fecha.value);
        formData.append('peticion', form.peticion.value.trim());

        if (fileInput && fileInput.files && fileInput.files.length > 0) {
            formData.append('comprobante_imagen', fileInput.files[0]);
        }

        const saveBtn = document.querySelector('.btn-modal.btn-save');
        saveBtn.disabled = true;
        saveBtn.textContent = 'Guardando...';

        fetch('api/api_update_ofrenda.php', {
            method: 'POST',
            body: formData   // Sin Content-Type header — el navegador lo pone automáticamente
        })
            .then(res => {
                // Leer texto crudo primero para poder mostrar errores PHP si los hay
                return res.text().then(text => {
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        // El servidor respondió con algo que no es JSON (error PHP, redirect, etc.)
                        console.error('Respuesta no-JSON del servidor:', text);
                        throw new Error('El servidor respondió con un formato inesperado: ' + text.substring(0, 300));
                    }
                });
            })
            .then(resData => {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Guardar Registro';
                if (resData.success) {
                    location.reload();
                } else {
                    alert('Error: ' + resData.message);
                }
            })
            .catch(err => {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Guardar Registro';
                alert('Error al guardar:\n' + err.message);
            });
    }

    function deleteOffering(id, btnEl) {
        if (!confirm('¿Eliminar esta ofrenda? Esta acción no se puede deshacer.')) return;
        const row = btnEl.closest('tr');
        fetch('api/api_update_ofrenda.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete', id: id })
        })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    row.style.transition = 'opacity 0.3s';
                    row.style.opacity = '0';
                    setTimeout(() => row.remove(), 300);
                } else {
                    alert('Error al eliminar: ' + (data.message || 'Desconocido'));
                }
            })
            .catch(() => alert('Error de conexión.'));
    }

    function revertToPending(id) {
        if (!confirm('¿Deseas devolver esta ofrenda a Pendientes?')) return;
        fetch('api/api_update_ofrenda.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'revert_to_pending', id: id })
        })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Error: ' + (data.message || 'Desconocido'));
                }
            })
            .catch(() => alert('Error de conexión.'));
    }

    function revertBulkToPending() {
        // Recoger todos los IDs visibles en la vista consolidada
        const rows = document.querySelectorAll('tr[data-id]');
        const ids = Array.from(rows).map(r => r.getAttribute('data-id')).filter(Boolean);
        if (ids.length === 0) {
            alert('No hay registros consolidados para revertir.');
            return;
        }
        if (!confirm(`¿Deseas devolver a Pendientes los ${ids.length} registros mostrados actualmente?`)) return;
        fetch('api/api_update_ofrenda.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'revert_bulk_to_pending', ids: ids })
        })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Error: ' + (data.message || 'Desconocido'));
                }
            })
            .catch(() => alert('Error de conexión.'));
    }

    function consolidarRevisados() {
        const toConsolidate = [];
        const toggles = document.querySelectorAll('.toggle-pendiente');

        toggles.forEach(t => {
            if (t.getAttribute('data-marked') === 'true') {
                toConsolidate.push(t.getAttribute('data-id'));
            }
        });

        if (toConsolidate.length === 0) {
            alert('No has marcado ningún registro para consolidar. Haz clic en los círculos de la columna "Pendiente".');
            return;
        }

        if (confirm(`¿Deseas consolidar ${toConsolidate.length} registros revisados? Serán archivados y saldrán de esta lista.`)) {
            fetch('api/api_update_ofrenda.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'consolidate_revisited', ids: toConsolidate })
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('Error al consolidar.');
                    }
                })
                .catch(() => alert('Error de conexión.'));
        }
    }

    function editMonto(id, currentMonto, moneda) {
        const nuevoMonto = prompt(`Corregir monto (${moneda}):`, currentMonto);
        if (nuevoMonto !== null && nuevoMonto !== "" && !isNaN(nuevoMonto)) {
            fetch('api/api_update_ofrenda.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'update_monto', id: id, monto: parseFloat(nuevoMonto) })
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('Error al actualizar: ' + data.message);
                    }
                })
                .catch(() => alert('Error de conexión.'));
        }
    }

    // --- Visor de Imágenes ---
    function openImageViewer(src) {
        const viewer = document.getElementById('imageViewer');
        const viewerImg = document.getElementById('viewerImg');
        viewerImg.src = src;
        viewer.classList.add('show');
    }

    function closeImageViewer() {
        document.getElementById('imageViewer').classList.remove('show');
    }

    // --- Lógica del Dashboard y Modal de Peticiones ---
    document.addEventListener('click', function (e) {
        if (e.target && e.target.classList.contains('btn-view-petition')) {
            const petition = e.target.getAttribute('data-petition');
            const phone = e.target.getAttribute('data-phone');
            const name = e.target.getAttribute('data-name');
            openPetitionModal(petition, phone, name);
        }
    });

    let currentPhone = '';

    function openPetitionModal(text, phone, name) {
        document.getElementById('petitionDisplay').textContent = text;
        document.getElementById('petitionName').textContent = name;
        document.getElementById('whatsappMessage').value = `Hola ${name}, bendiciones. `;

        currentPhone = phone.replace(/\D/g, ''); // Limpiar caracteres no numéricos
        const btn = document.getElementById('btnSendWhatsapp');
        const notice = document.getElementById('noPhoneNotice');

        if (currentPhone) {
            // Asegurar prefijo 58 si es necesario
            if (currentPhone.length === 10) currentPhone = '58' + currentPhone;
            else if (currentPhone.length === 11 && currentPhone.startsWith('0')) currentPhone = '58' + currentPhone.substring(1);

            btn.disabled = false;
            btn.style.opacity = '1';
            notice.style.display = 'none';
        } else {
            btn.disabled = true;
            btn.style.opacity = '0.5';
            notice.style.display = 'block';
        }

        document.getElementById('petitionModal').classList.add('show');
    }

    function closePetitionModal() {
        document.getElementById('petitionModal').classList.remove('show');
    }

    async function sendWhatsappResponse() {
        const btn = document.getElementById('btnSendWhatsapp');
        const message = document.getElementById('whatsappMessage').value;

        if (!currentPhone) {
            alert('No hay un número de teléfono válido.');
            return;
        }

        if (!message.trim()) {
            alert('Por favor redacta un mensaje.');
            return;
        }

        // Estado de carga
        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Enviando...';

        try {
            const response = await fetch('../api/whatsapp/send_single_whatsapp.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    phone: currentPhone,
                    message: message
                })
            });

            const result = await response.json();

            if (result.success) {
                alert('✅ Mensaje enviado con éxito.');
                closePetitionModal();
            } else {
                alert('❌ Error al enviar: ' + (result.message || 'Error desconocido'));
                // Si falla, permitimos abrir wa.me como respaldo
                if (confirm('¿Deseas intentar abrir WhatsApp directamente?')) {
                    window.open(`https://wa.me/${currentPhone}?text=${encodeURIComponent(message)}`, '_blank');
                }
            }
        } catch (error) {
            console.error('Error:', error);
            alert('❌ Error de conexión al servidor.');
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    }

    // Cerrar al hacer clic fuera de la imagen
    document.getElementById('imageViewer')?.addEventListener('click', function (e) {
        if (e.target === this) closeImageViewer();
    });
    // Cerrar al hacer clic fuera del modal de petición
    document.getElementById('petitionModal')?.addEventListener('click', function (e) {
        if (e.target === this) closePetitionModal();
    });
</script>

<script>
    // Asegurar que las modales estén fuera de cualquier contenedor con transform
    document.addEventListener('DOMContentLoaded', () => {
        const modals = ['petitionModal', 'registrationModal', 'imageViewer'];
        modals.forEach(id => {
            const el = document.getElementById(id);
            if (el) document.body.appendChild(el);
        });
    });
</script>

<!-- Modal Registrar Ofrenda Manualmente -->
<div id="registrationModal" class="modal-base">
    <div class="modal-card" style="max-width: 600px;">
        <div class="modal-header">
            <h3 style="margin:0;">Registrar Ofrenda Manualmente</h3>
            <span style="cursor:pointer; font-size:1.5rem;" onclick="closeRegistrationModal()">&times;</span>
        </div>
        <div class="modal-body">
            <form id="manualRegistrationForm">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                    <div class="form-group">
                        <label>Cédula *</label>
                        <input type="text" name="cedula" required placeholder="V-12345678">
                    </div>
                    <div class="form-group">
                        <label>Nombre y Apellido *</label>
                        <input type="text" name="nombre" required>
                    </div>
                    <div class="form-group">
                        <label>Vía de Pago *</label>
                        <select name="metodo" required onchange="onMetodoChange(this)">
                            <option value="">Seleccione...</option>
                            <option value="Pago Móvil">Pago Móvil</option>
                            <option value="Transferencia">Transferencia</option>
                            <option value="Zelle">Zelle</option>
                            <option value="Binance">Binance</option>
                            <option value="PayPal">PayPal</option>
                            <option value="Efectivo USD">Efectivo USD</option>
                            <option value="Efectivo Bs">Efectivo Bs</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Monto *</label>
                        <input type="number" step="0.01" name="monto" required>
                    </div>
                    <div class="form-group">
                        <label>Referencia (últimos 6)</label>
                        <input type="text" name="referencia" maxlength="6">
                    </div>
                    <div class="form-group">
                        <label>Fecha de Transacción *</label>
                        <input type="date" name="fecha" required value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>

                <div class="form-group" style="margin-top: 15px;">
                    <label>Petición de Oración</label>
                    <textarea name="peticion" rows="3"></textarea>
                </div>

                <div class="form-group" style="margin-top: 15px;">
                    <label>Comprobante (Imagen/PDF) <span id="captureRequiredBadge"
                            style="color: red; display: none;">*</span></label>
                    <input type="file" id="comprobante_imagen" accept="image/*,application/pdf"
                        style="font-size: 0.8rem;">
                </div>
            </form>
        </div>
        <div class="modal-footer">
            <button class="btn-modal btn-cancel" onclick="closeRegistrationModal()">Cancelar</button>
            <button class="btn-modal btn-save" onclick="submitManualRegistration()">Registrar Ahora</button>
        </div>
    </div>
</div>

<!-- Modal de Petición y WhatsApp -->
<div id="petitionModal" class="modal-base">
    <div class="modal-card" style="max-width: 800px;">
        <div class="modal-header" style="background: #007bff;">
            <h3 style="margin:0;">Petición de Oración y Respuesta</h3>
            <span style="cursor:pointer; font-size:1.5rem;" onclick="closePetitionModal()">&times;</span>
        </div>
        <div class="modal-body">
            <p style="margin-top: 0; font-size: 0.9rem; color: #666;">Intercediendo por: <strong
                    id="petitionName"></strong></p>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                <!-- Lado Izquierdo: Lectura -->
                <div>
                    <label
                        style="font-size: 0.8rem; font-weight: bold; color: #007bff; display: block; margin-bottom: 5px;">Petición
                        del Ofrendante:</label>
                    <div id="petitionDisplay"
                        style="padding: 15px; background: #f0f4f8; border-radius: 8px; font-style: italic; font-size: 0.95rem; border: 1px solid #d1d9e6; min-height: 120px; color: #334e68;">
                    </div>
                </div>
                <!-- Lado Derecho: Respuesta -->
                <div>
                    <label
                        style="font-size: 0.8rem; font-weight: bold; color: #25d366; display: block; margin-bottom: 5px;">Redactar
                        Mensaje WhatsApp:</label>
                    <textarea id="whatsappMessage" rows="6"
                        style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; font-family: inherit; font-size: 0.9rem;"
                        placeholder="Escribe un mensaje de bendición..."></textarea>
                    <p id="noPhoneNotice" style="display: none; color: #dc3545; font-size: 0.8rem; margin-top: 5px;">⚠️
                        Esta persona no tiene un teléfono registrado en Almas.</p>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn-modal btn-cancel" onclick="closePetitionModal()">Cerrar</button>
            <button id="btnSendWhatsapp" class="btn-modal btn-save" style="background: #25d366;"
                onclick="sendWhatsappResponse()">
                <i class="fab fa-whatsapp"></i> Enviar Mensaje
            </button>
        </div>
    </div>
</div>

<!-- Modal Visor de Imagen Full -->
<div id="imageViewer">
    <span class="close-viewer" onclick="closeImageViewer()">&times;</span>
    <img id="viewerImg" src="" alt="Comprobante Full">
</div>

<?php require_once '../includes/footer.php'; ?>