<?php
if (!function_exists('transition_alcance_to_acompanamiento')) {
    /**
     * Automatiza la transición de un alma desde Alcance a Acompañamiento.
     * Replicando la lógica de api_pasar_acompanamiento.php
     * 
     * @param mysqli $conn Conexión a la base de datos
     * @param int $alma_id ID de la alma a transicionar
     * @return array Resultado de la operación (status => success|error, message => string)
     */
    function transition_alcance_to_acompanamiento($conn, $alma_id) {
        error_log("INFO: Iniciando transición automática a Acompañamiento para alma_id: $alma_id");
        
        try {
            // 1. Verificar si ya existe en ETAPA_ACOMPANAMIENTO para evitar duplicados
            $stmt_check = $conn->prepare("SELECT alma_id FROM ETAPA_ACOMPANAMIENTO WHERE alma_id = ?");
            if (!$stmt_check) {
                throw new Exception("Error al preparar check en acompañamiento: " . $conn->error);
            }
            $stmt_check->bind_param("i", $alma_id);
            $stmt_check->execute();
            $stmt_check->store_result();
            if ($stmt_check->num_rows > 0) {
                $stmt_check->close();
                
                // Si ya existe, nos aseguramos de que el flag en ETAPA_ALCANCE esté en 1
                $stmt_upd_flag = $conn->prepare("UPDATE ETAPA_ALCANCE SET pasa_acompanamiento = 1 WHERE alma_id = ?");
                if ($stmt_upd_flag) {
                    $stmt_upd_flag->bind_param("i", $alma_id);
                    $stmt_upd_flag->execute();
                    $stmt_upd_flag->close();
                }
                error_log("INFO: El alma_id $alma_id ya estaba en Acompañamiento. Se actualizó pasa_acompanamiento.");
                return ['status' => 'success', 'message' => 'Esta persona ya había sido transferida. Se actualizó el estado.'];
            }
            $stmt_check->close();

            // 2. Obtener datos de la etapa Alcance
            $stmt_alcance = $conn->prepare("SELECT id, cedula_hacedor FROM ETAPA_ALCANCE WHERE alma_id = ? LIMIT 1");
            if (!$stmt_alcance) {
                throw new Exception("Error al preparar consulta de Alcance: " . $conn->error);
            }
            $stmt_alcance->bind_param("i", $alma_id);
            $stmt_alcance->execute();
            $result_alcance = $stmt_alcance->get_result();
            if ($result_alcance->num_rows === 0) {
                $stmt_alcance->close();
                throw new Exception("No se encontró el registro en ETAPA_ALCANCE para el alma_id: $alma_id");
            }
            $alcance_row = $result_alcance->fetch_assoc();
            $alcance_id = (int)$alcance_row['id'];
            $cedula_hacedor = $alcance_row['cedula_hacedor'];
            $stmt_alcance->close();

            // 3. Determinar el acompañante por defecto
            $cedula_acompanante = null;

            // Regla A: ¿El hacedor actual es un acompañante activo?
            if (!empty($cedula_hacedor)) {
                $stmt_hacedor_ac = $conn->prepare("SELECT cedula FROM OBREROS WHERE cedula = ? AND acompanante = 1 AND activo = 1 LIMIT 1");
                if ($stmt_hacedor_ac) {
                    $stmt_hacedor_ac->bind_param("s", $cedula_hacedor);
                    $stmt_hacedor_ac->execute();
                    $res_hacedor_ac = $stmt_hacedor_ac->get_result();
                    if ($res_hacedor_ac->num_rows > 0) {
                        $cedula_acompanante = $cedula_hacedor;
                        error_log("INFO: Hacedor ($cedula_hacedor) asignado como acompañante.");
                    }
                    $stmt_hacedor_ac->close();
                }
            }

            // Regla B: Si el hacedor no es acompañante, buscar un acompañante activo en el mismo territorio del hacedor
            if (!$cedula_acompanante && !empty($cedula_hacedor)) {
                $stmt_terr_ac = $conn->prepare("
                    SELECT O.cedula FROM OBREROS O 
                    WHERE O.territorio_id = (SELECT territorio_id FROM OBREROS WHERE cedula = ? LIMIT 1) 
                    AND O.acompanante = 1 AND O.activo = 1 
                    LIMIT 1
                ");
                if ($stmt_terr_ac) {
                    $stmt_terr_ac->bind_param("s", $cedula_hacedor);
                    $stmt_terr_ac->execute();
                    $res_terr_ac = $stmt_terr_ac->get_result();
                    if ($row_terr_ac = $res_terr_ac->fetch_assoc()) {
                        $cedula_acompanante = $row_terr_ac['cedula'];
                        error_log("INFO: Acompañante de territorio ($cedula_acompanante) asignado.");
                    }
                    $stmt_terr_ac->close();
                }
            }

            // Regla C: Si aún no hay acompañante, obtener el primer acompañante activo del sistema
            if (!$cedula_acompanante) {
                $stmt_sys_ac = $conn->prepare("SELECT cedula FROM OBREROS WHERE acompanante = 1 AND activo = 1 LIMIT 1");
                if ($stmt_sys_ac) {
                    $stmt_sys_ac->execute();
                    $res_sys_ac = $stmt_sys_ac->get_result();
                    if ($row_sys_ac = $res_sys_ac->fetch_assoc()) {
                        $cedula_acompanante = $row_sys_ac['cedula'];
                        error_log("INFO: Primer acompañante activo del sistema ($cedula_acompanante) asignado.");
                    }
                    $stmt_sys_ac->close();
                }
            }

            // Validar que encontramos a un acompañante
            if (!$cedula_acompanante) {
                throw new Exception("No se encontró ningún Acompañante activo en el sistema para realizar la transición.");
            }

            // 4. Obtener nombre del acompañante
            $nombre_acompanante = "Acompañante Asignado";
            $stmt_nombre = $conn->prepare("
                SELECT CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo 
                FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula 
                WHERE O.cedula = ? LIMIT 1
            ");
            if ($stmt_nombre) {
                $stmt_nombre->bind_param("s", $cedula_acompanante);
                $stmt_nombre->execute();
                $res_nombre = $stmt_nombre->get_result();
                if ($row_nombre = $res_nombre->fetch_assoc()) {
                    $nombre_acompanante = $row_nombre['nombre_completo'];
                }
                $stmt_nombre->close();
            }

            // 5. Insertar en ETAPA_ACOMPANAMIENTO
            $via_llegada_acompanamiento_id = 1;
            $estatus_acompanamiento_id = 1; // Default status: "En acompañamiento"
            
            $stmt_insert = $conn->prepare("
                INSERT INTO ETAPA_ACOMPANAMIENTO (alma_id, fecha_ingreso_acompanamiento, via_llegada_acompanamiento_id, cedula_acompanante, nombre_acompanante, estatus_acompanamiento_id, fecha_ultimo_estatus_acompanamiento, pasa_formacion) 
                VALUES (?, CURDATE(), ?, ?, ?, ?, CURDATE(), 0)
            ");
            if (!$stmt_insert) {
                throw new Exception("Error al preparar inserción en Acompañamiento: " . $conn->error);
            }
            $stmt_insert->bind_param("iiisi", $alma_id, $via_llegada_acompanamiento_id, $cedula_acompanante, $nombre_acompanante, $estatus_acompanamiento_id);
            if (!$stmt_insert->execute()) {
                $stmt_insert->close();
                throw new Exception("Error al ejecutar inserción en Acompañamiento: " . $stmt_insert->error);
            }
            $stmt_insert->close();

            // 6. Actualizar registro original en ETAPA_ALCANCE
            $stmt_update = $conn->prepare("UPDATE ETAPA_ALCANCE SET pasa_acompanamiento = 1 WHERE id = ?");
            if (!$stmt_update) {
                throw new Exception("Error al preparar actualización de ETAPA_ALCANCE: " . $conn->error);
            }
            $stmt_update->bind_param("i", $alcance_id);
            if (!$stmt_update->execute()) {
                $stmt_update->close();
                throw new Exception("Error al ejecutar actualización de ETAPA_ALCANCE: " . $stmt_update->error);
            }
            $stmt_update->close();

            error_log("INFO: Transición automática completada exitosamente para alma_id: $alma_id");
            return ['status' => 'success', 'message' => 'Transición automática completada exitosamente.'];

        } catch (Exception $e) {
            error_log("ERROR: Error en transición automática: " . $e->getMessage());
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }
}
?>
