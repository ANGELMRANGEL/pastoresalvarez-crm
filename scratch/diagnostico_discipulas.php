<?php
require_once __DIR__ . '/../includes/db_connection.php';

echo "=== DIAGNOSTICO DE VALERIA DERISAN ===\n";
$stmt1 = $conn->prepare("
    SELECT a.alma_id, a.nombre, a.apellido, a.rango_edad_id, 
           ea.estatus_acompanamiento_id, esa.estatus AS estatus_acomp,
           ef.estatus_formacion_id, esf.estatus AS estatus_form
    FROM ALMAS a
    LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
    LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
    LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
    LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
    WHERE a.nombre LIKE '%Valeria%' AND a.apellido LIKE '%Derisan%'
");
$stmt1->execute();
$valeria = $stmt1->get_result()->fetch_all(MYSQLI_ASSOC);
print_r($valeria);

echo "\n=== DIAGNOSTICO DE WILLIMAR CASTILLO ===\n";
$stmt2 = $conn->prepare("
    SELECT a.alma_id, a.nombre, a.apellido, a.rango_edad_id, 
           ea.estatus_acompanamiento_id, esa.estatus AS estatus_acomp,
           ef.estatus_formacion_id, esf.estatus AS estatus_form
    FROM ALMAS a
    LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
    LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
    LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
    LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
    WHERE a.nombre LIKE '%Willimar%' AND a.apellido LIKE '%Castillo%'
");
$stmt2->execute();
$willimar = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);
print_r($willimar);
