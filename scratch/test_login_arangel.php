<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/db_connection.php';

echo "<h2>Verificando Almas en Múltiples Etapas Simultáneas</h2>";

// Consultar almas de Reforma (rango 2, 3, 4) que están activas en más de una etapa
$sql = "
    SELECT a.alma_id, a.nombre, a.apellido,
           (SELECT COUNT(*) FROM ETAPA_ALCANCE ea WHERE ea.alma_id = a.alma_id AND ea.estatus_alcance_id NOT IN (4,5)) as in_alcance,
           (SELECT COUNT(*) FROM ETAPA_ACOMPANAMIENTO eac WHERE eac.alma_id = a.alma_id AND eac.estatus_acompanamiento_id NOT IN (5,6,7,8) AND eac.estatus_acompanamiento_id NOT IN (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro'))) as in_acomp,
           (SELECT COUNT(*) FROM ETAPA_FORMACION ef WHERE ef.alma_id = a.alma_id AND ef.estatus_formacion_id NOT IN (3,4,5,6,7,8) AND ef.estatus_formacion_id NOT IN (SELECT id FROM ESTATUS_DE_FORMACION WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro'))) as in_form
    FROM ALMAS a
    WHERE a.rango_edad_id IN (2, 3, 4)
    HAVING (in_alcance + in_acomp + in_form) > 1
";

$res = $conn->query($sql);
echo "<p>Almas duplicadas entre etapas: " . $res->num_rows . "</p>";

while ($row = $res->fetch_assoc()) {
    echo "<p><strong>" . $row['nombre'] . " " . $row['apellido'] . "</strong> (ID: " . $row['alma_id'] . ") está en:<br>";
    if ($row['in_alcance']) echo " - Alcance<br>";
    if ($row['in_acomp']) echo " - Acompañamiento<br>";
    if ($row['in_form']) echo " - Formación<br>";
    echo "</p>";
}

$conn->close();
