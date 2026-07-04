<?php
require_once '../includes/auth_check.php';

// --- Lógica de Permisos ---
$allowed_roles = ['Coordinador de Encuentro', 'Admin', 'Pastor'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: ../error/403.php");
    exit;
}

// Incluir el archivo de conexión a la base de datos
require_once '../includes/db_connection.php';

// Cargar la biblioteca PhpSpreadsheet
require '../vendor/autoload.php';

// Usar las clases necesarias de la biblioteca
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

// --- LÓGICA DE EXPORTACIÓN A EXCEL (SE EJECUTA ANTES DE CUALQUIER HTML) ---
if (isset($_GET['action']) && $_GET['action'] === 'export' && !empty($_GET['encuentro_id'])) {
    $encuentro_id = (int)$_GET['encuentro_id'];

    // Obtener detalles del encuentro
    $stmt_encuentro = $conn->prepare("SELECT nombre_evento, fecha FROM ENCUENTROS WHERE id = ?");
    $stmt_encuentro->bind_param("i", $encuentro_id);
    $stmt_encuentro->execute();
    $encuentro_details = $stmt_encuentro->get_result()->fetch_assoc();
    $stmt_encuentro->close();

    if (!$encuentro_details) {
        die("Encuentro no encontrado.");
    }

    $sql_export = "SELECT
                a.nombre, a.apellido, a.cedula, a.telefono,
                CONCAT_WS(', ', 
                    NULLIF(TRIM(a.municipio), ''), 
                    NULLIF(TRIM(a.sector), ''), 
                    NULLIF(TRIM(a.barrio_urb), ''), 
                    NULLIF(TRIM(a.av_calle), ''), 
                    NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(a.casa_apto), ''), NULLIF(TRIM(a.nro_casa_apto), ''))), '')
                ) AS domicilio
            FROM ENCUENTRISTAS AS e
            JOIN ALMAS a ON e.alma_id = a.alma_id
            WHERE e.encuentro_id = ? AND e.confirma = 1
            ORDER BY a.nombre, a.apellido";

    $stmt_export = $conn->prepare($sql_export);
    $stmt_export->bind_param("i", $encuentro_id);
    $stmt_export->execute();
    $resultado_export = $stmt_export->get_result();
    $datos_reporte_export = $resultado_export->fetch_all(MYSQLI_ASSOC);

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Reporte Encuentro');

    // Encabezados estáticos
    $sheet->setCellValue('A1', 'Reporte de Encuentro:');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
    $sheet->setCellValue('A2', htmlspecialchars($encuentro_details['nombre_evento']));

    // Encabezados de la tabla
    $encabezados_tabla = [
        'A4' => 'Nombre y Apellido',
        'B4' => 'Cédula',
        'C4' => 'Teléfono',
        'D4' => 'Domicilio',
        'E4' => 'Fecha del Evento'
    ];
    foreach ($encabezados_tabla as $col => $titulo) {
        $sheet->setCellValue($col, $titulo);
        $sheet->getStyle($col)->getFont()->setBold(true);
        $sheet->getStyle($col)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }
    
    // Escribir datos
    $fila_excel = 5;
    $fecha_evento_formateada = (new DateTime($encuentro_details['fecha']))->format('d/m/Y');

    foreach ($datos_reporte_export as $datos) {
        $sheet->setCellValue('A' . $fila_excel, trim($datos['nombre'] . ' ' . $datos['apellido']));
        $sheet->setCellValue('B' . $fila_excel, $datos['cedula']);
        $sheet->setCellValue('C' . $fila_excel, $datos['telefono']);
        $sheet->setCellValue('D' . $fila_excel, $datos['domicilio']);
        $sheet->setCellValue('E' . $fila_excel, $fecha_evento_formateada);
        $fila_excel++;
    }

    // Autoajustar columnas
    foreach (range('A', 'E') as $col) { 
        $sheet->getColumnDimension($col)->setAutoSize(true); 
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="Reporte_Encuentro_' . date('Y-m-d') . '.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    
    $stmt_export->close();
    $conn->close();
    exit;
}

// --- SI NO SE ESTÁ EXPORTANDO, SE CARGA LA PÁGINA NORMALMENTE ---
require_once '../includes/sidebar.php';

// Obtener lista de encuentros para el dropdown
$encuentros_list = [];
$result_encuentros = $conn->query("SELECT id, nombre_evento, fecha FROM ENCUENTROS ORDER BY fecha DESC");
if ($result_encuentros) {
    $encuentros_list = $result_encuentros->fetch_all(MYSQLI_ASSOC);
}
$conn->close();
?>
<link rel="stylesheet" href="../assets/css/tablas.css">

<div class="container container--compact">
    <div class="page-header">
        <h1>REPORTE DE ENCUENTRO</h1>
    </div>

    <div class="filter-container" style="background-color: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 20px;">
        <form action="reporte_encuentro.php" method="get" class="search-form" style="display: flex; gap: 15px; align-items: center;">
            <input type="hidden" name="action" value="export">
            <div style="flex-grow: 1;">
                <label for="encuentro_id" style="display: block; margin-bottom: 5px; font-weight: bold;">Selecciona el Encuentro:</label>
                <select id="encuentro_id" name="encuentro_id" required style="width: 100%; padding: 10px; border-radius: 4px; border: 1px solid #ccc;">
                    <option value="">-- Seleccionar un encuentro --</option>
                    <?php foreach ($encuentros_list as $encuentro): ?>
                        <?php $fecha_formateada = (new DateTime($encuentro['fecha']))->format('d/m/Y'); ?>
                        <option value="<?php echo $encuentro['id']; ?>">
                            <?php echo htmlspecialchars($encuentro['nombre_evento'] . ' (' . $fecha_formateada . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-success" style="align-self: flex-end;font-size: 14px; color: white; border-radius: 7px; padding: 10px 20px; background-color: #1a935a; text-decoration: none;">📝 Exportar a Excel</button>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>