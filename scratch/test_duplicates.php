<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once '../includes/db_connection.php';

$res_active = $conn->query("SELECT id, es_reforma FROM ENCUENTROS WHERE culminado = 0 LIMIT 1");
if (!$res_active || $res_active->num_rows == 0) {
    die("No active encuentro\n");
}
$meta = $res_active->fetch_assoc();
$evento_id = $meta['id'];
$es_reforma = $meta['es_reforma'];

$reforma_filter = "";
if ($es_reforma == 1) {
    $reforma_filter = " AND a.rango_edad_id IN (2, 3, 4)";
} else {
    $reforma_filter = " AND a.rango_edad_id NOT IN (1, 2, 3, 4)";
}

// Query del Excel
$sql = "
    SELECT a.alma_id, a.nombre, a.apellido,
           ea.id, ef.id AS formacion_id, enc.id AS encuentro_reg_id
    FROM ALMAS a
    LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
    LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
    LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_acomp ON ea.cedula_acompanante = o_acomp.cedula
    LEFT JOIN TERRITORIOS t_acomp ON COALESCE(o_acomp.territorio_id, ea.territorio_id) = t_acomp.id_territorio
    LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
    LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
    LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_form ON ef.cedula_mentor = o_form.cedula
    LEFT JOIN TERRITORIOS t_form ON COALESCE(o_form.territorio_id, ef.territorio_id) = t_form.id_territorio
    LEFT JOIN ENCUENTRISTAS enc ON a.alma_id = enc.alma_id AND enc.encuentro_id = ?
    WHERE enc.id IS NOT NULL OR ( (esa.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro') OR esf.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro')) $reforma_filter )
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $evento_id);
$stmt->execute();
$res = $stmt->get_result();
$rows = [];
while ($row = $res->fetch_assoc()) {
    $rows[] = $row;
}

echo "Total rows in raw Excel query: " . count($rows) . "\n";

$counts = [];
foreach ($rows as $row) {
    $aid = $row['alma_id'];
    $counts[$aid][] = $row;
}

foreach ($counts as $aid => $occurrences) {
    if (count($occurrences) > 1) {
        echo "Alma ID $aid (" . $occurrences[0]['nombre'] . " " . $occurrences[0]['apellido'] . ") appears " . count($occurrences) . " times:\n";
        foreach ($occurrences as $i => $occ) {
            echo "  #$i: ea_id=" . ($occ['id'] ?? 'NULL') . ", ef_id=" . ($occ['formacion_id'] ?? 'NULL') . ", enc_id=" . ($occ['encuentro_reg_id'] ?? 'NULL') . "\n";
        }
    }
}

$conn->close();
?>
