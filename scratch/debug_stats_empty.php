<?php
require_once __DIR__ . '/../includes/db_connection.php';

echo "=== PRUEBA DE CONTEO SIN FILTRO ACTIVO ===\n";
$sql = "
    SELECT t.nombre as territorio,
           SUM(CASE WHEN ea.estatus_alcance_id IN (0,1,2,3) THEN 1 ELSE 0 END) as rojos,
           SUM(CASE WHEN ea.estatus_alcance_id = 4 THEN 1 ELSE 0 END) as verdes
    FROM ETAPA_ALCANCE ea
    JOIN OBREROS o ON ea.cedula_hacedor = o.cedula
    JOIN TERRITORIOS t ON o.territorio_id = t.id
    GROUP BY o.territorio_id
";

$res = $conn->query($sql);
if ($res->num_rows === 0) {
    echo "Sigue vacío incluso sin filtro 'activo'.\n";
    // Check if there are ANY records in ETAPA_ALCANCE joined with OBREROS
    $res2 = $conn->query("SELECT COUNT(*) as total FROM ETAPA_ALCANCE ea JOIN OBREROS o ON ea.cedula_hacedor = o.cedula");
    echo "Total de joins entre ETAPA_ALCANCE y OBREROS: " . $res2->fetch_assoc()['total'] . "\n";
} else {
    while($row = $res->fetch_assoc()) {
        echo " - {$row['territorio']} | R: {$row['rojos']} | V: {$row['verdes']}\n";
    }
}
?>
