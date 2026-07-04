<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

// Seguridad
if ($_SESSION['role'] !== 'Pastor' && $_SESSION['role'] !== 'Admin') {
    exit("No autorizado");
}

function cleanFloat($val) {
    if (is_numeric($val)) return (float)$val;
    $val = trim($val);
    if (empty($val)) return 0.0;
    $val = preg_replace('/[^0-9.,-]/', '', $val);
    if (strpos($val, ',') !== false && strpos($val, '.') !== false) {
        if (strrpos($val, ',') > strrpos($val, '.')) {
            $val = str_replace('.', '', $val);
            $val = str_replace(',', '.', $val);
        } else {
            $val = str_replace(',', '', $val);
        }
    } elseif (strpos($val, ',') !== false) {
        if (substr_count($val, ',') == 1) {
            $val = str_replace(',', '.', $val);
        } else {
            $val = str_replace(',', '', $val);
        }
    }
    return (float)$val;
}

$start = $_GET['start'] ?? date('Y-01-01');
$end = $_GET['end'] ?? date('Y-12-31');
$status = $_GET['status'] ?? 'all';

// Calcular período y semana para la cabecera
try {
    $dt_start = new DateTime($start);
} catch (Exception $e) {
    $dt_start = new DateTime();
}
try {
    $dt_end = new DateTime($end);
} catch (Exception $e) {
    $dt_end = new DateTime();
}

$periodo = $dt_start->format('d/m') . ' AL ' . $dt_end->format('d/m');
$semana_hdr = $dt_start->format('W - Y');

// Nombre del archivo
$filename = "Reporte_Ofrendas_Pendientes_" . date('Y-m-d_H-i') . ".xls";

// Enviar las cabeceras definitivas antes de cualquier salida
header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Transfer-Encoding: binary");
header("Expires: 0");
header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
header("Pragma: public");

$status_filter = $_GET['status'] ?? 'all';
$sql_status_cond = "";
if ($status_filter === '1') {
    $sql_status_cond = " AND pendiente = 1";
} elseif ($status_filter === '0') {
    $sql_status_cond = " AND pendiente = 0";
}

// Forzamos a que solo devuelva las ofrendas que están pendientes (pendiente = 1)
$sql = "SELECT marca_temporal, cedula_de_identidad, nombre_y_apellido, forma_de_pago, 
               comprobante_ultimos_6_digitos, fecha_de_la_transaccion, monto, pendiente, comprobante_imagen 
        FROM OFRENDAS 
        WHERE (COALESCE(NULLIF(fecha_de_la_transaccion, '0000-00-00'), marca_temporal) BETWEEN ? AND ?) 
          AND pendiente = 1
        ORDER BY marca_temporal DESC, id DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $start, $end);
$stmt->execute();
$result = $stmt->get_result();

$scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$script_dir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/');
$cap_base = $scheme . '://' . $host . $script_dir . '/uploads/comprobantes/';

$usd_methods = ['Zelle', 'Binance', 'PayPal', 'Efectivo USD'];
?>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<table border="1" cellspacing="0" cellpadding="4"
    style="font-family:Arial,sans-serif;font-size:12px;border-collapse:collapse;">
    <thead>
        <tr>
            <td colspan="9" style="border:none;font-weight:bold;font-size:13px;">
                RED:&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;PASTORES ALVAREZ</td>
        </tr>
        <tr>
            <td colspan="3" style="border:none;font-weight:bold;font-size:13px;">
                PERIODO:&nbsp;&nbsp;<?php echo htmlspecialchars($periodo); ?></td>
            <td colspan="6" style="border:none;font-weight:bold;font-size:13px;">
                SEMANA:&nbsp;&nbsp;&nbsp;&nbsp;<?php echo htmlspecialchars($semana_hdr); ?></td>
        </tr>
        <tr>
            <td colspan="9" style="border:none;height:10px;"></td>
        </tr>

        <tr style="background-color:#A6A6A6;color:black;font-weight:bold;text-align:center;">
            <th style="border:1px solid #000;padding:5px;">FECHA TRANSF</th>
            <th style="border:1px solid #000;padding:5px;">REF</th>
            <th style="border:1px solid #000;padding:5px;">MONTO EN Bs.</th>
            <th style="border:1px solid #000;padding:5px;">MONTO EN $</th>
            <th style="border:1px solid #000;padding:5px;">CI</th>
            <th style="border:1px solid #000;padding:5px;">NOMBRE Y APELLIDO</th>
            <th style="border:1px solid #000;padding:5px;">VIA DE PAGO</th>
            <th style="border:1px solid #000;padding:5px;">CAPTURE</th>
            <th style="border:1px solid #000;padding:5px;">SEMANA</th>
        </tr>
    </thead>
    <tbody>
        <?php
        $total_bs = 0.0;
        $total_usd = 0.0;

        if ($result && $result->num_rows > 0):
            while ($row = $result->fetch_assoc()):
                $es_usd = in_array($row['forma_de_pago'], $usd_methods);
                $monto = cleanFloat($row['monto'] ?? 0);

                if ($es_usd) {
                    $total_usd += $monto;
                    $col_bs = '';
                    $col_usd = number_format($monto, 2, ',', '.');
                } else {
                    $total_bs += $monto;
                    $col_bs = number_format($monto, 2, ',', '.');
                    $col_usd = '';
                }

                $fecha_raw = $row['fecha_de_la_transaccion'];
                if (empty($fecha_raw) || $fecha_raw === '0000-00-00') {
                    $fecha_raw = $row['marca_temporal'];
                }
                try {
                    $fecha_obj = new DateTime($fecha_raw);
                    $fecha_fmt = $fecha_obj->format('j/n/Y');
                    $semana_row = $fecha_obj->format('W - Y');
                } catch (Exception $e) {
                    $fecha_fmt = htmlspecialchars($fecha_raw);
                    $semana_row = '';
                }

                $capture = '';
                if (!empty($row['comprobante_imagen'])) {
                    $url = $cap_base . rawurlencode($row['comprobante_imagen']);
                    $capture = '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" style="color:#1155CC;text-decoration:underline;">Ver Capture</a>';
                }
                ?>
                <tr>
                    <td style="border:1px solid #ccc;padding:3px 5px;text-align:center;">
                        <?php echo htmlspecialchars($fecha_fmt); ?></td>
                    <td style="mso-number-format:'\@';border:1px solid #ccc;padding:3px 5px;text-align:right;">
                        <?php echo htmlspecialchars((string) ($row['comprobante_ultimos_6_digitos'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                    </td>
                    <td style="border:1px solid #ccc;padding:3px 5px;text-align:right;"><?php echo $col_bs; ?></td>
                    <td style="border:1px solid #ccc;padding:3px 5px;text-align:right;"><?php echo $col_usd; ?></td>
                    <td style="mso-number-format:'\@';border:1px solid #ccc;padding:3px 5px;">
                        <?php echo htmlspecialchars((string) ($row['cedula_de_identidad'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td style="border:1px solid #ccc;padding:3px 5px;">
                        <?php echo htmlspecialchars((string) ($row['nombre_y_apellido'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td style="border:1px solid #ccc;padding:3px 5px;">
                        <?php echo htmlspecialchars((string) ($row['forma_de_pago'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td style="border:1px solid #ccc;padding:3px 5px;text-align:center;"><?php echo $capture; ?></td>
                    <td
                        style="mso-number-format:'\@';border:1px solid #ccc;padding:3px 5px;text-align:center;color:#0000FF;font-weight:bold;">
                        <?php echo htmlspecialchars($semana_row); ?></td>
                </tr>
                <?php
            endwhile;
            ?>
            <tr style="font-weight:bold;background-color:#EAEAEA;">
                <td style="border:1px solid #ccc;padding:5px;text-align:right;" colspan="2">TOTAL:</td>
                <td style="border:1px solid #ccc;padding:5px;text-align:right;">
                    <?php echo number_format($total_bs, 2, ',', '.'); ?></td>
                <td style="border:1px solid #ccc;padding:5px;text-align:right;">
                    <?php echo number_format($total_usd, 2, ',', '.'); ?></td>
                <td style="border:1px solid #ccc;padding:5px;" colspan="5"></td>
            </tr>
            <?php
        else:
            ?>
            <tr>
                <td colspan="9" style="text-align:center;padding:10px;border:1px solid #ccc;">No hay datos para las fechas
                    seleccionadas.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
<?php
exit;
?>