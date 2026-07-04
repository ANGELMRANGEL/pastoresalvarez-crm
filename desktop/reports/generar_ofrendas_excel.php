<?php
// 1. Iniciar el búfer para evitar errores de headers y atrapar todo el contenido HTML
ob_start();

require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

// Seguridad
if ($_SESSION['role'] !== 'Pastor' && $_SESSION['role'] !== 'Admin') {
    ob_end_clean();
    exit("No autorizado");
}

$start  = $_GET['start'] ?? date('Y-01-01');
$end    = $_GET['end'] ?? date('Y-12-31');
$status = $_GET['status'] ?? 'all';

// Calcular período y semana para la cabecera
$dt_start   = new DateTime($start);
$dt_end     = new DateTime($end);
$periodo    = $dt_start->format('d/m') . ' AL ' . $dt_end->format('d/m');
$semana_hdr = $dt_start->format('W - Y');

$filename = "Reporte_Ofrendas_" . date('Y-m-d_H-i') . ".xls";

// BOM UTF-8 para que Excel lea las tildes correctamente
echo "\xEF\xBB\xBF";

// 4. Preparar la consulta considerando el filtro de "Estado"
$status_cond = "";
if ($status !== 'all') {
    $status_val = (int)$status;
    $status_cond = " AND pendiente = $status_val";
}

$sql = "SELECT cedula_de_identidad, nombre_y_apellido, forma_de_pago, 
               comprobante_ultimos_6_digitos, fecha_de_la_transaccion, monto, pendiente, comprobante_imagen 
        FROM OFRENDAS 
        WHERE (DATE(marca_temporal) BETWEEN ? AND ?) 
        $status_cond
        ORDER BY marca_temporal DESC, id DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $start, $end);
$stmt->execute();
$result = $stmt->get_result();

$scheme     = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
$host       = $_SERVER['HTTP_HOST'];
$script_dir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/');
$cap_base   = $scheme . '://' . $host . $script_dir . '/uploads/comprobantes/';

$usd_methods = ['Zelle', 'Binance', 'PayPal', 'Efectivo USD'];
?>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
<table border="1" cellspacing="0" cellpadding="4" style="font-family:Arial,sans-serif;font-size:12px;border-collapse:collapse;">
<thead>
  <tr>
    <td colspan="10" style="border:none;font-weight:bold;font-size:13px;">RED:&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;PASTORES ALVAREZ</td>
  </tr>
  <tr>
    <td colspan="4" style="border:none;font-weight:bold;font-size:13px;">PERIODO:&nbsp;&nbsp;<?php echo $periodo; ?></td>
    <td colspan="6" style="border:none;font-weight:bold;font-size:13px;">SEMANA:&nbsp;&nbsp;&nbsp;&nbsp;<?php echo $semana_hdr; ?></td>
  </tr>
  <tr><td colspan="10" style="border:none;height:10px;"></td></tr>

  <tr style="background-color:#A6A6A6;color:black;font-weight:bold;text-align:center;">
    <th style="border:1px solid #000;padding:5px;">CI</th>
    <th style="border:1px solid #000;padding:5px;">NOMBRE Y APELLIDO</th>
    <th style="border:1px solid #000;padding:5px;">VIA DE PAGO</th>
    <th style="border:1px solid #000;padding:5px;">REF</th>
    <th style="border:1px solid #000;padding:5px;">FECHA DE LA<br>TRANSF.</th>
    <th style="border:1px solid #000;padding:5px;">MONTO EN Bs.</th>
    <th style="border:1px solid #000;padding:5px;">MONTO EN $</th>
    <th style="border:1px solid #000;padding:5px;">PENDIENTE</th>
    <th style="border:1px solid #000;padding:5px;">CAPTURE</th>
    <th style="border:1px solid #000;padding:5px;">SEMANA</th>
  </tr>
</thead>
<tbody>
<?php
if ($result && $result->num_rows > 0):
    while ($row = $result->fetch_assoc()):
        $es_usd = in_array($row['forma_de_pago'], $usd_methods);
        $monto  = (float)($row['monto'] ?? 0);

        if ($es_usd) {
            $col_bs  = '';
            $col_usd = number_format($monto, 2, ',', '.');
        } else {
            $col_bs  = number_format($monto, 2, ',', '.');
            $col_usd = '';
        }

        $pendiente  = ($row['pendiente'] == 1) ? 'Si' : 'No';
        $fecha_obj  = new DateTime($row['fecha_de_la_transaccion']);
        $fecha_fmt  = $fecha_obj->format('j/n/Y');
        $semana_row = $fecha_obj->format('W - Y');

        $capture = '';
        if (!empty($row['comprobante_imagen'])) {
            $url     = $cap_base . rawurlencode($row['comprobante_imagen']);
            $capture = '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" style="color:#1155CC;text-decoration:underline;">Ver Capture</a>';
        }
?>
  <tr>
    <td style="mso-number-format:'\@';border:1px solid #ccc;padding:3px 5px;"><?php echo htmlspecialchars((string)($row['cedula_de_identidad'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
    <td style="border:1px solid #ccc;padding:3px 5px;"><?php echo htmlspecialchars((string)($row['nombre_y_apellido'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
    <td style="border:1px solid #ccc;padding:3px 5px;"><?php echo htmlspecialchars((string)($row['forma_de_pago'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
    <td style="mso-number-format:'\@';border:1px solid #ccc;padding:3px 5px;text-align:right;"><?php echo htmlspecialchars((string)($row['comprobante_ultimos_6_digitos'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
    <td style="border:1px solid #ccc;padding:3px 5px;text-align:center;"><?php echo $fecha_fmt; ?></td>
    <td style="border:1px solid #ccc;padding:3px 5px;text-align:right;"><?php echo $col_bs; ?></td>
    <td style="border:1px solid #ccc;padding:3px 5px;text-align:right;"><?php echo $col_usd; ?></td>
    <td style="border:1px solid #ccc;padding:3px 5px;text-align:center;"><?php echo $pendiente; ?></td>
    <td style="border:1px solid #ccc;padding:3px 5px;text-align:center;"><?php echo $capture; ?></td>
    <td style="mso-number-format:'\@';border:1px solid #ccc;padding:3px 5px;text-align:center;color:#009900;font-weight:bold;"><?php echo $semana_row; ?></td>
  </tr>
<?php
    endwhile;
else:
?>
  <tr><td colspan="10" style="text-align:center;padding:10px;border:1px solid #ccc;">No hay datos para las fechas seleccionadas.</td></tr>
<?php endif; ?>
</tbody>
</table>
<?php
// 2. Atrapar todo el contenido generado y guardarlo en una variable
$excel_content = ob_get_clean();

// 3. Limpiar cualquier cabecera que PHP haya intentado enviar antes
header_remove();

// 4. Enviar las cabeceras definitivas SIN Content-Length para evitar conflictos con GZIP/Brotli
header("Content-Description: File Transfer");
header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Transfer-Encoding: binary");
header("Expires: 0");
header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
header("Pragma: public");

// 5. Imprimir el archivo
echo $excel_content;
exit;
?>