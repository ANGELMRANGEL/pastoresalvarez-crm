<?php
require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../auth_check.php';
require_once __DIR__ . '/../includes/db_connection.php';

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

$niveles = [ 1=>"ROSTRO DE OVEJA", 2=>"ROSTRO DE BUEY", 3=>"ROSTRO DE ÁGUILA", 5=>"ROSTRO DE LEÓN", 4=>"OVEJAS EN RESCATE" ];

function contar($conn, $f_ini, $f_fin, $estatus, $sql_edad) {
    $sql = "SELECT COUNT(*) as total FROM ETAPA_FORMACION ef
            JOIN ALMAS a ON ef.alma_id = a.alma_id
            WHERE ef.estatus_formacion_id = $estatus 
            AND ef.fecha_ingreso_formacion BETWEEN '$f_ini' AND '$f_fin' $sql_edad";
    $res = $conn->query($sql);
    return $res->fetch_assoc()['total'] ?? 0;
}

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle("Formacion");

$azulHeader = '0044CC'; $azul1 = '8EA9DB'; $azul2 = '2F75B5';
$fondo = 'D9E1F2'; $fondoAct = 'BDD7EE';

$sheet->mergeCells('A1:A2'); $sheet->setCellValue('A1', 'VALORACIÓN APOSTÓLICA');
$sheet->getStyle('A1')->applyFromArray(['font'=>['bold'=>true,'color'=>['argb'=>'FFFFFFFF'],'size'=>14],'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azulHeader]],'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER,'vertical'=>Alignment::VERTICAL_CENTER]]);

$sheet->mergeCells('B1:C1'); $sheet->setCellValue('B1', "PERIODO ANTERIOR");
$sheet->getStyle('B1')->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azul1]],'font'=>['color'=>['argb'=>'FFFFFFFF'],'bold'=>true],'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER]]);

$sheet->mergeCells('D1:E1'); $sheet->setCellValue('D1', "PERIODO ACTUAL");
$sheet->getStyle('D1')->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azul2]],'font'=>['color'=>['argb'=>'FFFFFFFF'],'bold'=>true],'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER]]);

$sheet->setCellValue('B2', 'DISCÍPULOS'); $sheet->setCellValue('C2', '%');
$sheet->setCellValue('D2', 'DISCÍPULOS'); $sheet->setCellValue('E2', '%');
$sheet->getStyle('B2:C2')->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azul1]],'font'=>['color'=>['argb'=>'FFFFFFFF'],'bold'=>true]]);
$sheet->getStyle('D2:E2')->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azul2]],'font'=>['color'=>['argb'=>'FFFFFFFF'],'bold'=>true]]);

$row = 3; $tot_ant = 0; $tot_act = 0; $filas_datos = [];

foreach($niveles as $id=>$nom) {
    $a = contar($conn, $ant_inicio, $ant_fin, $id, $sql_edad);
    $b = contar($conn, $act_inicio, $act_fin, $id, $sql_edad);
    $filas_datos[$nom] = [$a, $b];
    $tot_ant += $a; $tot_act += $b;
}

foreach($filas_datos as $nom => $vals) {
    list($a, $b) = $vals;
    $pa = ($tot_ant>0)?$a/$tot_ant:0;
    $pb = ($tot_act>0)?$b/$tot_act:0;

    $sheet->setCellValue('A'.$row, $nom);
    $sheet->setCellValue('B'.$row, $a); $sheet->setCellValue('C'.$row, $pa);
    $sheet->setCellValue('D'.$row, $b); $sheet->setCellValue('E'.$row, $pb);

    $sheet->getStyle("A$row:C$row")->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$fondo]]]);
    $sheet->getStyle("D$row:E$row")->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$fondoAct]]]);
    $sheet->getStyle("C$row")->getNumberFormat()->setFormatCode('0%');
    $sheet->getStyle("E$row")->getNumberFormat()->setFormatCode('0%');
    $row++;
}

$sheet->setCellValue('A'.$row, 'ACTIVOS EN LA RED');
$sheet->setCellValue('B'.$row, $tot_ant); $sheet->setCellValue('C'.$row, 1);
$sheet->setCellValue('D'.$row, $tot_act); $sheet->setCellValue('E'.$row, 1);

$sheet->getStyle("A$row:C$row")->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azul1]],'font'=>['color'=>['argb'=>'FFFFFFFF'],'bold'=>true]]);
$sheet->getStyle("D$row:E$row")->applyFromArray(['fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['argb'=>$azul2]],'font'=>['color'=>['argb'=>'FFFFFFFF'],'bold'=>true]]);
$sheet->getStyle("C$row")->getNumberFormat()->setFormatCode('0%');
$sheet->getStyle("E$row")->getNumberFormat()->setFormatCode('0%');

$sheet->getStyle("A1:E$row")->applyFromArray(['borders'=>['allBorders'=>['borderStyle'=>Border::BORDER_THIN,'color'=>['argb'=>'FFFFFFFF']]]]);
foreach(range('A','E') as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="Reporte_Formacion.xlsx"');
header('Cache-Control: max-age=0');
$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;