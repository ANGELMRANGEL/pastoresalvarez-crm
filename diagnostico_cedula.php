<?php
require_once 'includes/db_connection.php';

$cedula = '10506320';

echo "### DIAGNÓSTICO PARA CÉDULA: $cedula ###\n\n";

try {
    // 1. Datos del Alma
    $sql_alma = "SELECT alma_id, nombre, apellido FROM ALMAS WHERE cedula = ?";
    $stmt = $conn->prepare($sql_alma);
    $stmt->bind_param("s", $cedula);
    $stmt->execute();
    $alma = $stmt->get_result()->fetch_assoc();

    if (!$alma) {
        die("Error: Persona no encontrada en la tabla ALMAS.\n");
    }

    echo "Persona: " . $alma['nombre'] . " " . $alma['apellido'] . " (ID: " . $alma['alma_id'] . ")\n";
    $alma_id = $alma['alma_id'];

    // 2. Buscar Supervisor Jerárquico
    $sql_sup = "SELECT 'Mentor (Formación)' as tipo, cedula_mentor as supervisor_cedula FROM ETAPA_FORMACION WHERE alma_id = ?
                UNION
                SELECT 'Acompañante (Acompañamiento)', cedula_acompanante FROM ETAPA_ACOMPANAMIENTO WHERE alma_id = ?
                UNION
                SELECT 'Hacedor (Alcance)', cedula_hacedor FROM ETAPA_ALCANCE WHERE alma_id = ?
                LIMIT 1";
    $stmt_sup = $conn->prepare($sql_sup);
    $stmt_sup->bind_param("iii", $alma_id, $alma_id, $alma_id);
    $stmt_sup->execute();
    $sup = $stmt_sup->get_result()->fetch_assoc();

    if (!$sup || empty($sup['supervisor_cedula'])) {
        echo "Supervisor: No tiene mentor/hacedor asignado en las tablas de etapas.\n";
    } else {
        echo "Supervisor Encontrado: " . $sup['tipo'] . " con cédula " . $sup['supervisor_cedula'] . "\n";
        $sup_cedula = $sup['supervisor_cedula'];

        // 3. Buscar Territorio del Supervisor en OBREROS
        $sql_obr = "SELECT territorio_id FROM OBREROS WHERE cedula = ?";
        $stmt_obr = $conn->prepare($sql_obr);
        $stmt_obr->bind_param("s", $sup_cedula);
        $stmt_obr->execute();
        $obr = $stmt_obr->get_result()->fetch_assoc();

        if (!$obr) {
            echo "Territorio: El supervisor no está en la tabla OBREROS, por lo que no tiene territorio asignado.\n";
        } else {
            echo "Territorio del Supervisor: " . $obr['territorio_id'] . "\n";
            $territorio_id = $obr['territorio_id'];

            // 4. Buscar Mayordomo del Territorio en USUARIOS
            $sql_may = "SELECT nombre, cedula FROM USUARIOS 
                        WHERE territorio_id = ? 
                        AND (rol = 'Mayordomo' OR rol_secundario = 'Mayordomo' OR rol_terciario = 'Mayordomo')";
            $stmt_may = $conn->prepare($sql_may);
            $stmt_may->bind_param("i", $territorio_id);
            $stmt_may->execute();
            $result_may = $stmt_may->get_result();

            if ($result_may->num_rows === 0) {
                echo "Mayordomo Oficial: No hay un Mayordomo registrado para el Territorio $territorio_id en la tabla USUARIOS.\n";
            } else {
                echo "Mayordomos Encontrados para el Territorio $territorio_id:\n";
                while ($m = $result_may->fetch_assoc()) {
                    echo "- " . $m['nombre'] . " (Cédula: " . $m['cedula'] . ")\n";
                }
            }
        }
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
