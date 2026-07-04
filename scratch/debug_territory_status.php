<?php
require_once __DIR__ . '/../includes/db_connection.php';

echo "=== ESTADO DE TERRITORIOS ===\n";
$sql_stats = "
    SELECT o.territorio_id, t.nombre as territorio_nombre,
           SUM(CASE WHEN ea.estatus_alcance_id IN (0,1,2,3) THEN 1 ELSE 0 END) as rojos,
           SUM(CASE WHEN ea.estatus_alcance_id = 4 THEN 1 ELSE 0 END) as verdes
    FROM ETAPA_ALCANCE ea
    JOIN OBREROS o ON ea.cedula_hacedor = o.cedula
    JOIN TERRITORIOS t ON o.territorio_id = t.id
    WHERE o.activo = 1
    GROUP BY o.territorio_id
";

$res = $conn->query($sql_stats);
while($row = $res->fetch_assoc()) {
    $status = ($row['rojos'] > $row['verdes']) ? "CRÍTICO" : "ESTABLE";
    echo " - {$row['territorio_nombre']} (ID: {$row['territorio_id']}) | Rojos: {$row['rojos']} | Verdes: {$row['verdes']} | ESTADO: $status\n";
}
?>
