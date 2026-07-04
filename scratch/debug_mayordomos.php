<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/../includes/db_connection.php';

$sql = "
                SELECT 
                    t.id_territorio,
                    t.territorio,
                    CONCAT(A.nombre, ' ', A.apellido) as mayordomo_nombre,
                    SUM(rojos) as rojos,
                    SUM(verdes) as verdes,
                    SUM(amarillos) as amarillos,
                    SUM(azules) as azules,
                    SUM(total) as total
                FROM (
                    -- ALCANCE
                    SELECT o.territorio_id,
                        SUM(CASE WHEN (ea.fecha_ultimo_estatus_alcance IS NULL OR ea.fecha_ultimo_estatus_alcance = '0000-00-00') 
                                 AND (ea.fecha_ultimo_contacto IS NULL OR ea.fecha_ultimo_contacto = '0000-00-00') THEN 1 
                                 WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ea.fecha_ultimo_estatus_alcance, '1970-01-01'), COALESCE(ea.fecha_ultimo_contacto, '1970-01-01'))) > 29 THEN 1 ELSE 0 END) as rojos,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ea.fecha_ultimo_estatus_alcance, '1970-01-01'), COALESCE(ea.fecha_ultimo_contacto, '1970-01-01'))) <= 15 
                                 AND (ea.fecha_ultimo_estatus_alcance != '0000-00-00' OR ea.fecha_ultimo_contacto != '0000-00-00') THEN 1 ELSE 0 END) as verdes,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ea.fecha_ultimo_estatus_alcance, '1970-01-01'), COALESCE(ea.fecha_ultimo_contacto, '1970-01-01'))) BETWEEN 16 AND 29 THEN 1 ELSE 0 END) as amarillos,
                        SUM(CASE WHEN s.estatus LIKE '%POR CONTACTAR%' THEN 1 ELSE 0 END) as azules,
                        COUNT(*) as total
                    FROM ETAPA_ALCANCE ea
                    JOIN OBREROS o ON ea.cedula_hacedor = o.cedula
                    LEFT JOIN ESTATUS_DE_ALCANCE s ON ea.estatus_alcance_id = s.id
                    WHERE o.activo = 1 AND (ea.estatus_alcance_id NOT IN (4, 5) OR ea.estatus_alcance_id IS NULL)
                    GROUP BY o.territorio_id

                    UNION ALL

                    -- ACOMPAÑAMIENTO
                    SELECT o.territorio_id,
                        SUM(CASE WHEN (eac.fecha_ultimo_estatus_acompanamiento IS NULL OR eac.fecha_ultimo_estatus_acompanamiento = '0000-00-00') 
                                 AND (eac.fecha_ultimo_contacto IS NULL OR eac.fecha_ultimo_contacto = '0000-00-00') THEN 1 
                                 WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(eac.fecha_ultimo_estatus_acompanamiento, '1970-01-01'), COALESCE(eac.fecha_ultimo_contacto, '1970-01-01'))) > 29 THEN 1 ELSE 0 END) as rojos,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(eac.fecha_ultimo_estatus_acompanamiento, '1970-01-01'), COALESCE(eac.fecha_ultimo_contacto, '1970-01-01'))) <= 15 
                                 AND (eac.fecha_ultimo_estatus_acompanamiento != '0000-00-00' OR eac.fecha_ultimo_contacto != '0000-00-00') THEN 1 ELSE 0 END) as verdes,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(eac.fecha_ultimo_estatus_acompanamiento, '1970-01-01'), COALESCE(eac.fecha_ultimo_contacto, '1970-01-01'))) BETWEEN 16 AND 29 THEN 1 ELSE 0 END) as amarillos,
                        0 as azules,
                        COUNT(*) as total
                    FROM ETAPA_ACOMPANAMIENTO eac
                    JOIN OBREROS o ON eac.cedula_acompanante = o.cedula
                    WHERE o.activo = 1 AND (eac.estatus_acompanamiento_id NOT IN (5, 6, 7) OR eac.estatus_acompanamiento_id IS NULL)
                    GROUP BY o.territorio_id

                    UNION ALL

                    -- FORMACIÓN
                    SELECT o.territorio_id,
                        SUM(CASE WHEN (ef.fecha_ultimo_estatus_formacion IS NULL OR ef.fecha_ultimo_estatus_formacion = '0000-00-00') 
                                 AND (ef.fecha_ultimo_contacto IS NULL OR ef.fecha_ultimo_contacto = '0000-00-00') THEN 1 
                                 WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ef.fecha_ultimo_estatus_formacion, '1970-01-01'), COALESCE(ef.fecha_ultimo_contacto, '1970-01-01'))) > 29 THEN 1 ELSE 0 END) as rojos,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ef.fecha_ultimo_estatus_formacion, '1970-01-01'), COALESCE(ef.fecha_ultimo_contacto, '1970-01-01'))) <= 15 
                                 AND (ef.fecha_ultimo_estatus_formacion != '0000-00-00' OR ef.fecha_ultimo_contacto != '0000-00-00') THEN 1 ELSE 0 END) as verdes,
                        SUM(CASE WHEN DATEDIFF(CURDATE(), GREATEST(COALESCE(ef.fecha_ultimo_estatus_formacion, '1970-01-01'), COALESCE(ef.fecha_ultimo_contacto, '1970-01-01'))) BETWEEN 16 AND 29 THEN 1 ELSE 0 END) as amarillos,
                        0 as azules,
                        COUNT(*) as total
                    FROM ETAPA_FORMACION ef
                    JOIN OBREROS o ON ef.cedula_mentor = o.cedula
                    WHERE o.activo = 1 AND (ef.estatus_formacion_id NOT IN (6, 7) OR ef.estatus_formacion_id IS NULL)
                    GROUP BY o.territorio_id
                ) AS combined
                JOIN TERRITORIOS t ON combined.territorio_id = t.id_territorio
                LEFT JOIN ALMAS A ON t.mayordomo_id = A.cedula
                GROUP BY combined.territorio_id, t.territorio, A.nombre, A.apellido
                HAVING rojos > verdes
            ";

$res = $conn->query($sql);
if (!$res) die("Error SQL: " . $conn->error);
echo "Filas encontradas: " . $res->num_rows . "\n";
while($row = $res->fetch_assoc()) {
    echo "Terr: " . $row['territorio'] . " | R: " . $row['rojos'] . " | V: " . $row['verdes'] . "\n";
}
