<?php
require __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/db_connection.php';

if (!isset($conn)) { if (isset($mysqli)) $conn = $mysqli; }
$conn->set_charset("utf8");

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

$ant_inicio = $_GET['ant_inicio'] ?? date('Y-01-01');
$ant_fin    = $_GET['ant_fin']    ?? date('Y-04-30');
$act_inicio = $_GET['act_inicio'] ?? date('Y-05-01');
$act_fin    = $_GET['act_fin']    ?? date('Y-08-31');
$filtro_edad = $_GET['filtro_edad'] ?? 'red';

$sql_edad = "";
if ($filtro_edad == 'reforma') { $sql_edad = " AND a.rango_edad_id IN (2, 3, 4) "; }
elseif ($filtro_edad == 'kids') { $sql_edad = " AND a.rango_edad_id = 1 "; }

// IDs Ajustados para Acompañamiento
$mapa_vias = [ 1 => "ALCANCE", 2 => "OTRAS REDES", 3 => "OTRAS CONGREGACIONES", 4 => "RESCATE" ];

function obtenerDatos($conn, $f_ini, $f_fin, $sql_edad) {
    // Estatus 5 = GANADO (Éxito)
    $sql = "SELECT ea.via_llegada_acompanamiento_id as via_id, COUNT(*) as total,
            SUM(CASE WHEN ea.estatus_acompanamiento_id = 5 THEN 1 ELSE 0 END) as exito
            FROM ETAPA_ACOMPANAMIENTO ea
            JOIN ALMAS a ON ea.alma_id = a.alma_id
            WHERE ea.fecha_ingreso_acompanamiento BETWEEN '$f_ini' AND '$f_fin'
            $sql_edad GROUP BY ea.via_llegada_acompanamiento_id";
    $res = $conn->query($sql);
    $datos = [];
    if($res) { while($r = $res->fetch_assoc()) { $datos[$r['via_id']] = $r; } }
    return $datos;
}
$datos_ant = obtenerDatos($conn, $ant_inicio, $ant_fin, $sql_edad);
$datos_act = obtenerDatos($conn, $act_inicio, $act_fin, $sql_edad);

// EXCEL
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle("Acompañamiento");

$azulOscuro = '1F4E78'; $azulClaro1 = '8EA9DB'; $azulClaro2 = '2F75B5';
$fondo1 = 'D9E1F2'; $fondo2 = 'BDD7EE';

$sheet->mergeCells('A1:A2'); $sheet->setCellValue('A1', 'ACOMPAÑAMIENTO');
$sheet->getStyle('A1')->applyFromArray(['font'=>['bold'=>true,'color'=>['argb'=>'FFFFFFFF'],'size'=>14],'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azulOscuro]],'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER,'vertical'=>Alignment::VERTICAL_CENTER]]);

$sheet->mergeCells('B1:D1'); $sheet->setCellValue('B1', "PERIODO ANTERIOR");
$sheet->getStyle('B1')->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azulClaro1]],'font'=>['color'=>['argb'=>'FFFFFFFF'],'bold'=>true],'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER]]);

$sheet->mergeCells('E1:G1'); $sheet->setCellValue('E1', "PERIODO ACTUAL");
$sheet->getStyle('E1')->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azulClaro2]],'font'=>['color'=>['argb'=>'FFFFFFFF'],'bold'=>true],'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER]]);

$subs = ['DISCÍPULOS', 'GANADOS', '%', 'DISCÍPULOS', 'GANADOS', '%'];
$c='B';
foreach($subs as $i=>$s){
    $color=($i<3)?$azulClaro1:$azulClaro2;
    $sheet->setCellValue($c.'2',$s);
    $sheet->getStyle($c.'2')->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$color]],'font'=>['color'=>['argb'=>'FFFFFFFF'],'bold'=>true],'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER]]);
    $c++;
}

$row=3; $ta_d=0; $ta_e=0; $tb_d=0; $tb_e=0;
foreach($mapa_vias as $id=>$nom){
    $da=$datos_ant[$id]['total']??0; $ea=$datos_ant[$id]['exito']??0; $pa=($da>0)?$ea/$da:0;
    $db=$datos_act[$id]['total']??0; $eb=$datos_act[$id]['exito']??0; $pb=($db>0)?$eb/$db:0;
    
    $ta_d+=$da; $ta_e+=$ea; $tb_d+=$db; $tb_e+=$eb;

    $sheet->setCellValue('A'.$row, $nom);
    $sheet->setCellValue('B'.$row, $da); $sheet->setCellValue('C'.$row, $ea); $sheet->setCellValue('D'.$row, $pa);
    $sheet->setCellValue('E'.$row, $db); $sheet->setCellValue('F'.$row, $eb); $sheet->setCellValue('G'.$row, $pb);

    $sheet->getStyle("A$row:D$row")->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$fondo1]],'font'=>['bold'=>true]]);
    $sheet->getStyle("E$row:G$row")->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$fondo2]],'font'=>['bold'=>true]]);
    $sheet->getStyle("D$row")->getNumberFormat()->setFormatCode('0%');
    $sheet->getStyle("G$row")->getNumberFormat()->setFormatCode('0%');
    $row++;
}

$sheet->setCellValue('A'.$row, 'TOTALES');
$sheet->setCellValue('B'.$row, $ta_d); $sheet->setCellValue('C'.$row, $ta_e); $sheet->setCellValue('D'.$row, ($ta_d>0)?$ta_e/$ta_d:0);
$sheet->setCellValue('E'.$row, $tb_d); $sheet->setCellValue('F'.$row, $tb_e); $sheet->setCellValue('G'.$row, ($tb_d>0)?$tb_e/$tb_d:0);

$sheet->getStyle("A$row:D$row")->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azulOscuro]],'font'=>['color'=>['argb'=>'FFFFFFFF'],'bold'=>true]]);
$sheet->getStyle("E$row:G$row")->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azulClaro2]],'font'=>['color'=>['argb'=>'FFFFFFFF'],'bold'=>true]]);
$sheet->getStyle("D$row")->getNumberFormat()->setFormatCode('0%');
$sheet->getStyle("G$row")->getNumberFormat()->setFormatCode('0%');

$sheet->getStyle("A1:G$row")->applyFromArray(['borders'=>['allBorders'=>['borderStyle'=>Border::BORDER_THIN,'color'=>['argb'=>'FFFFFFFF']]]]);
foreach(range('A','G') as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="Reporte_Acompanamiento.xlsx"');
header('Cache-Control: max-age=0');
$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;