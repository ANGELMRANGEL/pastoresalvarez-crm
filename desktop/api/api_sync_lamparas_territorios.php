<?php
header('Content-Type: application/json');
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

try {
    // Sincronización con Filtro de Obrero Propio:
    // 1. Buscamos si la persona es OBRERO (Prioridad máxima)
    // 2. Si no, buscamos su territorio por jerarquía (Mentor > Acompañante > Hacedor)
    
    $sql = "UPDATE LAMPARAS L
            INNER JOIN ALMAS A ON L.representante_cedula = A.cedula
            INNER JOIN (
                SELECT 
                    AL.alma_id,
                    COALESCE(
                        SELF.territorio_id, 
                        O_MENTOR.territorio_id, 
                        O_ACOMP.territorio_id, 
                        O_HACED.territorio_id
                    ) as territorio_id
                FROM ALMAS AL
                -- ¿Es la persona misma un obrero?
                LEFT JOIN OBREROS SELF ON AL.cedula = SELF.cedula
                -- ¿Quiénes son sus supervisores?
                LEFT JOIN ETAPA_FORMACION EF ON AL.alma_id = EF.alma_id
                LEFT JOIN ETAPA_ACOMPANAMIENTO EA ON AL.alma_id = EA.alma_id
                LEFT JOIN ETAPA_ALCANCE ELC ON AL.alma_id = ELC.alma_id
                -- Buscamos los territorios de esos supervisores
                LEFT JOIN OBREROS O_MENTOR ON EF.cedula_mentor = O_MENTOR.cedula
                LEFT JOIN OBREROS O_ACOMP ON EA.cedula_acompanante = O_ACOMP.cedula
                LEFT JOIN OBREROS O_HACED ON ELC.cedula_hacedor = O_HACED.cedula
                GROUP BY AL.alma_id
            ) AS T ON A.alma_id = T.alma_id
            -- Unimos con USUARIOS para encontrar la cédula del Mayordomo
            LEFT JOIN (
                SELECT territorio_id, MIN(cedula) as cedula_may
                FROM USUARIOS 
                WHERE (rol = 'Mayordomo' OR rol_secundario = 'Mayordomo' OR rol_terciario = 'Mayordomo')
                GROUP BY territorio_id
            ) U ON T.territorio_id = U.territorio_id
            SET L.territorio_id = T.territorio_id,
                L.cedula_mayordomo = U.cedula_may
            WHERE T.territorio_id IS NOT NULL";

    if ($conn->query($sql)) {
        $affected = $conn->affected_rows;
        echo json_encode([
            'success' => true, 
            'message' => "Sincronización con filtro de auto-obrero completada. $affected registros actualizados."
        ]);
    } else {
        throw new Exception($conn->error);
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>
