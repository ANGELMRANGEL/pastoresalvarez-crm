<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db_connection.php';

header('Content-Type: text/plain; charset=utf-8');

$evento_id = 2; // O el ID del encuentro activo actual, pero usemos uno genérico o busquemos el activo
$res_active = $conn->query("SELECT id FROM ENCUENTROS WHERE culminado = 0 LIMIT 1");
if ($res_active && $row_act = $res_active->fetch_assoc()) {
    $evento_id = $row_act['id'];
}

echo "Evento Activo ID: $evento_id\n\n";

$sql = "
    SELECT
        a.alma_id,
        a.cedula AS `Cedula`,
        a.nombre AS `Nombre`,
        a.apellido AS `Apellido`,
        COALESCE(t_form.territorio, t_acomp.territorio) AS `Territorio`,
        ea.territorio_id AS `ea_terr`,
        o_acomp.territorio_id AS `o_acomp_terr`,
        t_acomp.territorio AS `t_acomp_name`
    FROM ALMAS a
    LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
    LEFT JOIN OBREROS o_acomp ON ea.cedula_acompanante = o_acomp.cedula
    LEFT JOIN TERRITORIOS t_acomp ON COALESCE(ea.territorio_id, o_acomp.territorio_id) = t_acomp.id_territorio
    LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
    LEFT JOIN OBREROS o_form ON ef.cedula_mentor = o_form.cedula
    LEFT JOIN TERRITORIOS t_form ON COALESCE(ef.territorio_id, o_form.territorio_id) = t_form.id_territorio
    LEFT JOIN ENCUENTRISTAS enc ON a.alma_id = enc.alma_id AND enc.encuentro_id = ?
    WHERE a.alma_id IN (2270, 1921, 2240)
";

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $evento_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        print_r($row);
    }
    $stmt->close();
} else {
    echo "Error: " . $conn->error;
}

$conn->close();
?>
