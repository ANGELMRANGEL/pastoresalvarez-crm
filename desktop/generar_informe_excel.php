<?php
require_once '../../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['Admin', 'Pastor', 'Coordinador de Auditoría', 'Coordinador de Alcance', 'Coordinador Acompañamiento'])) {
    header("location: ../dashboard.php");
    exit;
}

require_once '../../includes/db_connection.php';

// Determinar la etapa solicitada
$etapa = $_GET['etapa'] ?? '';

$sql = '';
$filename = 'reporte_invalido.xls';
$title = 'Reporte Inválido';
$hidden_columns = [];

switch ($etapa) {
    case 'alcance':
        $filename = "informe_alcance_" . date('Y-m-d') . ".xls";
        $title = 'DATOS DE ALCANCE';
        $hidden_columns = [];
        $sql = "
            SELECT
                ea.fecha_ingreso_alcance AS 'ID: Marca temporal',
                a.cedula AS 'Cedula',
                a.nombre AS 'Nombre',
                a.apellido AS 'Apellido',
                a.telefono AS 'Teléfono',
                CASE WHEN a.sexo = 'Masculino' OR a.sexo = 'M' THEN 'M' WHEN a.sexo = 'Femenino' OR a.sexo = 'F' THEN 'F' ELSE '' END AS 'Sexo',
                re.rango AS 'Edad referencial',
                a.red_pastoral AS 'Red Pastoral',
                CONCAT_WS(', ', 
                    NULLIF(TRIM(a.municipio), ''), 
                    NULLIF(TRIM(a.sector), ''), 
                    NULLIF(TRIM(a.barrio_urb), ''), 
                    NULLIF(TRIM(a.av_calle), ''), 
                    NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(a.casa_apto), ''), NULLIF(TRIM(a.nro_casa_apto), ''))), '')
                ) AS 'Domicilio',
                a.municipio AS 'Municipio',
                a.sector AS 'Sector',
                a.barrio_urb AS 'Barrio/Urb',
                ea.necesidad_inmediata AS 'Necesidad Inmediata',
                ea.cedula_hacedor AS 'Cedula del Hacedor',
                CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) AS 'Nombre y Apellido del Hacedor',
                ao.telefono AS 'Teléfono del Hacedor',
                vla.nombre AS 'Via de llegada',
                esa.estatus AS 'Estatus',
                ea.fecha_ultimo_estatus_alcance AS 'Fecha del ultimo estatus',
                ea.estrategia_alcance AS 'Estrategia',
                ea.observaciones_alcance AS 'Observaciones'
            FROM ETAPA_ALCANCE ea
            JOIN ALMAS a ON ea.alma_id = a.alma_id
            LEFT JOIN OBREROS o ON ea.cedula_hacedor = o.cedula
            LEFT JOIN ALMAS ao ON o.cedula = ao.cedula
            LEFT JOIN ESTATUS_DE_ALCANCE esa ON ea.estatus_alcance_id = esa.id
            LEFT JOIN RANGO_EDAD re ON a.rango_edad_id = re.id
            LEFT JOIN VIA_LLEGADA_ALCANCE vla ON ea.via_llegada_alcance_id = vla.id
            ORDER BY ea.fecha_ingreso_alcance DESC;
        ";
        break;

    case 'acompanamiento':
        $filename = "informe_acompanamiento_" . date('Y-m-d') . ".xls";
        $title = 'DATOS DE ACOMPAÑAMIENTO';
        $hidden_columns = [];
        $sql = "
            SELECT
                ea.fecha_ingreso_acompanamiento AS 'ID: Marca Temporal',
                a.cedula AS 'ID: Cedula',
                a.nombre AS 'Nombre',
                a.apellido AS 'Apellido',
                a.telefono AS 'Teléfono',
                CASE WHEN a.sexo = 'Masculino' OR a.sexo = 'M' THEN 'M' WHEN a.sexo = 'Femenino' OR a.sexo = 'F' THEN 'F' ELSE '' END AS 'Sexo',
                re.rango AS 'Edad referencial',
                a.red_pastoral AS 'Red Pastoral',
                CONCAT_WS(', ', 
                    NULLIF(TRIM(a.municipio), ''), 
                    NULLIF(TRIM(a.sector), ''), 
                    NULLIF(TRIM(a.barrio_urb), ''), 
                    NULLIF(TRIM(a.av_calle), ''), 
                    NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(a.casa_apto), ''), NULLIF(TRIM(a.nro_casa_apto), ''))), '')
                ) AS 'Domicilio',
                a.estado AS 'Estado',
                a.municipio AS 'Municipio',
                a.sector AS 'Sector',
                a.barrio_urb AS 'Barrio/Urb',
                a.av_calle AS 'Av/Calle',
                a.casa_apto AS 'Casa/Apto',
                a.nro_casa_apto AS 'Nro Casa/Apto',
                ea.cedula_acompanante AS 'Cedula del Mentor',
                CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) AS 'Nombre y Apellido del Mentor',
                ao.telefono AS 'Telefono del Mentor',
                ea.fecha_de_encuentro AS 'Fecha de encuentro',
                ea.fecha_de_bautizo AS 'Fecha de Bautizo',
                ea.realiza_o_asiste_tabernaculo AS 'Realiza o Asiste a tabernaculo',
                ea.fecha_ingreso_acompanamiento AS 'Fecha de Inicio Acomp.',
                vla.nombre AS 'Via de llegada',
                esa.estatus AS 'Estatus',
                ea.fecha_ultimo_estatus_acompanamiento AS 'Fecha de Ultimo estatus',
                ea.observaciones_acompanamiento AS 'Observaciones'
            FROM ETAPA_ACOMPANAMIENTO ea
            JOIN ALMAS a ON ea.alma_id = a.alma_id
            LEFT JOIN OBREROS o ON ea.cedula_acompanante = o.cedula
            LEFT JOIN ALMAS ao ON o.cedula = ao.cedula
            LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
            LEFT JOIN RANGO_EDAD re ON a.rango_edad_id = re.id
            LEFT JOIN VIA_LLEGADA_ACOMPANAMIENTO vla ON ea.via_llegada_acompanamiento_id = vla.id
            ORDER BY ea.fecha_ingreso_acompanamiento DESC;
        ";
        break;

    case 'formacion':
        $filename = "informe_formacion_" . date('Y-m-d') . ".xls";
        $title = 'DATOS DE FORMACIÓN';
        $hidden_columns = [];
        $sql = "
            SELECT
                a.cedula AS 'ID: Cedula',
                a.nombre AS 'Nombre',
                a.apellido AS 'Apellido',
                a.telefono AS 'Teléfono',
                CASE WHEN a.sexo = 'Masculino' OR a.sexo = 'M' THEN 'M' WHEN a.sexo = 'Femenino' OR a.sexo = 'F' THEN 'F' ELSE '' END AS 'Sexo',
                re.rango AS 'Edad',
                a.red_pastoral AS 'Red Pastoral',
                CONCAT_WS(', ', 
                    NULLIF(TRIM(a.municipio), ''), 
                    NULLIF(TRIM(a.sector), ''), 
                    NULLIF(TRIM(a.barrio_urb), ''), 
                    NULLIF(TRIM(a.av_calle), ''), 
                    NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(a.casa_apto), ''), NULLIF(TRIM(a.nro_casa_apto), ''))), '')
                ) AS 'Domicilio',
                a.estado AS 'Estado',
                a.municipio AS 'Municipio',
                a.sector AS 'Sector',
                a.barrio_urb AS 'Barrio/Urb',
                a.av_calle AS 'Av/Calle',
                a.casa_apto AS 'Casa/Apto',
                a.nro_casa_apto AS 'Nro Casa/Apto',
                ef.cedula_mentor AS 'Cedula del Mentor',
                CONCAT(SUBSTRING_INDEX(ao.nombre, ' ', 1), IF(LOCATE(' ', ao.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ao.nombre, LOCATE(' ', ao.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ao.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ao.apellido, ' ', 2), SUBSTRING_INDEX(ao.apellido, ' ', 1))) AS 'Nombre y Apellido del Mentor',
                ao.telefono AS 'Telefono del Mentor',
                ef.fecha_ingreso_formacion AS 'Fecha de ingreso F.A',
                a.fecha_nacimiento AS 'Fecha de Nacimiento',
                a.correo AS 'Correo',
                a.nivel_de_estudio AS 'Nivel de estudio',
                a.profesion AS 'Profesión',
                a.oficio_emprendimiento AS 'Oficio / Emprendimiento',
                a.congregacion AS 'Donde se congrega',
                ef.mentorea AS 'Mentorea',
                ef.presta_servicio AS 'Presta Servicio',
                ef.area_de_servicio AS 'Area de servicio',
                ef.tipo_servicio AS 'Tipo de servicio',
                ef.tabernaculo_que_realiza AS 'Tabernaculo que realiza',
                ef.nivel_de_efm AS 'Nivel de EFM',
                ef.operacion_ministerial AS 'Operación Ministerial',
                esf.estatus AS 'Valoración Apostolica',
                ef.fecha_ultimo_estatus_formacion AS 'Fecha de la última valoración',
                ef.observaciones_formacion AS 'Observaciones'
            FROM ETAPA_FORMACION ef
            JOIN ALMAS a ON ef.alma_id = a.alma_id
            LEFT JOIN OBREROS o ON ef.cedula_mentor = o.cedula
            LEFT JOIN ALMAS ao ON o.cedula = ao.cedula
            LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
            LEFT JOIN RANGO_EDAD re ON a.rango_edad_id = re.id
            LEFT JOIN VIA_LLEGADA_FORMACION vlf ON ef.via_llegada_formacion_id = vlf.id
            ORDER BY ef.fecha_ingreso_formacion DESC;
        ";
        break;

    default:
        die("Etapa no válida especificada.");
}
error_log("Generated SQL for Excel report: " . $sql);

// Cabeceras para la descarga del archivo
header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
header("Pragma: no-cache");
header("Expires: 0");

// Inicio del documento HTML
echo "<html xmlns:o='urn:schemas-microsoft-com:office:office' xmlns:x='urn:schemas-microsoft-com:office:excel' xmlns='http://www.w3.org/TR/REC-html40'>";
echo "<head><meta http-equiv='Content-type' content='text/html;charset=utf-8' /><style>
    body { font-family: Arial, sans-serif; }
    h2 { font-size: 16px; font-weight: bold; }
    table { border-collapse: collapse; width: 100%; font-size: 12px; }
    th, td { border: 1px solid #cccccc; padding: 8px; text-align: left; }
    thead th { background-color: #f2f2f2; font-weight: bold; }
    tbody tr:nth-child(even) { background-color: #f9f9f9; }
</style></head><body>";

echo "<h2>".htmlspecialchars($title)."</h2>";
$result = $conn->query($sql);

if (!$result) {
    error_log("SQL Error in Excel report: " . $conn->error);
}

if ($result && $result->num_rows > 0) {
    error_log("Excel report query returned " . $result->num_rows . " rows.");
    echo "<table border='1'>";
    
    $first_row = $result->fetch_assoc();
    $headers = array_keys($first_row);
    $display_headers = array_diff($headers, $hidden_columns);

    echo "<thead><tr><th>Nro.</th>";
    foreach ($display_headers as $header) {
        echo "<th>".htmlspecialchars($header)."</th>";
    }
    echo "</tr></thead>";
    
    echo "<tbody>";
    $counter = 1;
    $result->data_seek(0);
    while ($row = $result->fetch_assoc()) {
        echo "<tr><td>". $counter++ ."</td>";
        foreach ($display_headers as $header) {
            $cell = $row[$header];
            echo "<td>".htmlspecialchars($cell)."</td>";
        }
        echo "</tr>";
    }
    echo "</tbody>";
    echo "</table>";
} else {
    echo "<p>No se encontraron datos para esta sección.</p>
";
}

// Fin del documento HTML
echo "</body></html>";

$conn->close();
exit;
?>