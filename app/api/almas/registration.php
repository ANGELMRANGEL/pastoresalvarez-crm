<?php
// Iniciar sesión para cualquier uso futuro, aunque los datos principales vienen por POST
session_start();

// Incluir la conexión a la base de datos
require_once '../../../includes/db_connection.php';

// Establecer la cabecera para la respuesta JSON
header('Content-Type: application/json');

// Respuesta por defecto
$response = ['success' => false, 'message' => 'Tipo de formulario no reconocido.'];

// Obtener el tipo de formulario para decidir qué lógica ejecutar
$formType = $_POST['formType'] ?? null;

// ========= LÓGICA PARA EL FORMULARIO TIPO PIR =========
if ($formType === 'pir') {

    // --- Recopilar datos del POST ---
    $via_de_llegada_nombre = $_POST['via_llegada'] ?? ''; // Get the name
    $fecha_guardia = date('Y-m-d'); // Tomar fecha actual
    $red_guardia = $_POST['red_guardia'] ?? '';
    $captador = $_POST['captador'] ?? '';
    $nombre = $_POST['nombre'] ?? '';
    $apellido = $_POST['apellido'] ?? '';
    $cedula = $_POST['cedula'] ?? '';
    $sexo = (string)($_POST['sexo'] ?? '');
    $rango_edad_id = $_POST['rango_edad_id'] ?? null;
    $telefono = $_POST['telefono'] ?? '';
    $sector = $_POST['sector'] ?? '';
    $barrio_urb = $_POST['barrio_urb'] ?? null;
    $av_calle = $_POST['av_calle'] ?? null;
    $casa_apto = $_POST['casa_apto'] ?? null;
    $nombre_invito = $_POST['nombre_invito'] ?? '';
    $telefono_invito = $_POST['telefono_invito'] ?? '';
    $peticion_oracion = $_POST['peticion_oracion'] ?? '';
    $red_pastoral = $_POST['red_pastoral'] ?? '';
    $pasa_alcance = 0; // Valor fijo para PIR

    // --- Validación --- 
    if (empty($red_guardia) || empty($captador) || empty($nombre) || empty($apellido) || empty($telefono) || empty($sexo) || empty($rango_edad_id)) {
        $response['message'] = 'Por favor, complete todos los campos obligatorios.';
        echo json_encode($response);
        exit;
    }

    // --- Verificación de Duplicados (PIR) ---
    // Si ya existe un registro con los mismos datos hoy, devolvemos éxito sin insertar de nuevo.
    $stmt_check_dup = $conn->prepare("SELECT id FROM TOMADEDATOS WHERE fecha_guardia = ? AND nombre = ? AND apellido = ? AND telefono = ? AND cedula = ?");
    $stmt_check_dup->bind_param("sssss", $fecha_guardia, $nombre, $apellido, $telefono, $cedula);
    $stmt_check_dup->execute();
    $stmt_check_dup->store_result();
    if ($stmt_check_dup->num_rows > 0) {
        $stmt_check_dup->close();
        $response['success'] = true;
        $response['message'] = "Registro PIR guardado exitosamente.";
        echo json_encode($response);
        exit;
    }
    $stmt_check_dup->close();

    // Obtener el ID de la vía de llegada
    $via_llegada_id = null;
    $stmt_get_via_id = $conn->prepare("SELECT id FROM VIA_LLEGADA_ALCANCE WHERE nombre = ?");
    $stmt_get_via_id->bind_param("s", $via_de_llegada_nombre);
    $stmt_get_via_id->execute();
    $result_via_id = $stmt_get_via_id->get_result();
    if ($row_via_id = $result_via_id->fetch_assoc()) {
        $via_llegada_id = $row_via_id['id'];
    }
    $stmt_get_via_id->close();

    if (is_null($via_llegada_id)) {
        $response['message'] = 'Error: Vía de llegada no válida.';
        echo json_encode($response);
        exit;
    }

    // --- Inserción en la BD ---
    $sql = "INSERT INTO TOMADEDATOS ( 
                fecha_guardia, red_guardia, captador, nombre, apellido, cedula, sexo, rango_edad_id, telefono, 
                sector, barrio_urb, av_calle, casa_apto, nombre_invito, telefono_invito, 
                peticion_oracion, red_pastoral, via_de_llegada, pasa_alcance
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sssssssisssssssssii", 
        $fecha_guardia, $red_guardia, $captador, $nombre, $apellido, $cedula, $sexo, $rango_edad_id, $telefono, 
        $sector, $barrio_urb, $av_calle, $casa_apto, $nombre_invito, $telefono_invito, 
        $peticion_oracion, $red_pastoral, $via_llegada_id, $pasa_alcance
    );

    if ($stmt->execute()) {
        $response['success'] = true;
        $response['message'] = "Registro PIR guardado exitosamente.";
    } else {
        $response['message'] = "Error al guardar el registro: " . $stmt->error;
    }
    $stmt->close();

// ========= LÓGICA PARA EL FORMULARIO TIPO ALCANCE =========
} else if ($formType === 'alcance') {

    // --- Recopilar datos del POST ---
    $via_de_llegada = $_POST['via_llegada'] ?? 'Formulario Web';
    $cedula_hacedor = $_POST['cedula_hacedor'] ?? null;
    $nombre = $_POST['nombre'] ?? null;
    $apellido = $_POST['apellido'] ?? null;
    $telefono = $_POST['telefono'] ?? null;
        $sexo = $_POST['sexo'] ?? '';
    $rango_edad_id = $_POST['rango_edad_id'] ?? null;
    $necesidad_inmediata = $_POST['necesidad_inmediata'] ?? 'N/A';
    $estrategia_alcance = $_POST['estrategia_alcance'] ?? 'Contacto Directo';
    $is_emergency = isset($_POST['btn-911-active']) && $_POST['btn-911-active'] == '1';

    // --- Validación del Hacedor ---
    if ($is_emergency) {
        if (empty($cedula_hacedor)) {
            $cedula_hacedor = '911';
            $nombre_hacedor = 'EMERGENCIA 911';
        } else {
            // Cedula is provided, let's try to get the name, but don't fail if not found.
            // Join with ALMAS to get the full name
            $sql_get_name = "SELECT CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), ' ', SUBSTRING_INDEX(A.apellido, ' ', 1)) AS nombre_completo 
                             FROM OBREROS O 
                             JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ?";
            $stmt_get_name = $conn->prepare($sql_get_name);
            $stmt_get_name->bind_param("s", $cedula_hacedor);
            $stmt_get_name->execute();
            $result_name = $stmt_get_name->get_result();
            if ($result_name->num_rows > 0) {
                $nombre_hacedor = $result_name->fetch_assoc()['nombre_completo'];
            } else {
                $nombre_hacedor = 'Hacedor no verificado';
            }
            $stmt_get_name->close();
        }
    } else {
        // Not an emergency, so validation is mandatory.
        if (empty($cedula_hacedor) || $cedula_hacedor === '911') { // Ensure 911 isn't treated as a valid hacedor
            // If cedula_hacedor is empty or '911', it's an error for non-emergency
            // This also prevents '911' from being looked up as a real hacedor
            error_log("Error: cedula_hacedor is empty or '911' for non-emergency.");
            $response['message'] = 'Error: La cédula del hacedor es obligatoria.';
            echo json_encode($response);
            exit;
        }
        $sql_check_hacedor = "SELECT CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), ' ', SUBSTRING_INDEX(A.apellido, ' ', 1)) AS nombre_completo FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ? AND O.hacedor = 1 AND O.Activo = 1";
        $stmt_check_hacedor = $conn->prepare($sql_check_hacedor);
        $stmt_check_hacedor->bind_param("s", $cedula_hacedor);
        if (!$stmt_check_hacedor->execute()) {
            error_log("Error executing hacedor check: " . $stmt_check_hacedor->error);
            throw new Exception("Error al verificar hacedor.");
        }
        $result_hacedor = $stmt_check_hacedor->get_result();
        if ($result_hacedor->num_rows === 0) {
            $response['message'] = 'Error: La cédula proporcionada no corresponde a un hacedor válido o activo.';
            echo json_encode($response);
            exit;
        }
        $nombre_hacedor = $result_hacedor->fetch_assoc()['nombre_completo'];
        // Re-fetch name using ALMAS join to ensure consistency
        $sql_get_name_from_almas = "SELECT CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), ' ', SUBSTRING_INDEX(A.apellido, ' ', 1)) AS nombre_completo FROM ALMAS A WHERE A.cedula = ?";
        $stmt_get_name_from_almas = $conn->prepare($sql_get_name_from_almas);
        $stmt_get_name_from_almas->bind_param("s", $cedula_hacedor);
        $stmt_get_name_from_almas->execute();
        $nombre_hacedor = $stmt_get_name_from_almas->get_result()->fetch_assoc()['nombre_completo'] ?? 'Hacedor Desconocido';
        $stmt_get_name_from_almas->close();
    }

    // --- Validación de Datos del Pez ---
    if (empty($telefono) || empty($nombre) || empty($apellido) || empty($sexo) || empty($rango_edad_id)) {
        $response['message'] = 'Error: Todos los campos para registrar a la persona son obligatorios.';
        echo json_encode($response);
        exit;
    }

    // --- Verificación de Duplicados (Alcance) ---
    // Si ya existe un registro con los mismos datos hoy, devolvemos éxito sin insertar de nuevo.
    $fecha_actual_check = date('Y-m-d');
    $stmt_check_dup = $conn->prepare("SELECT a.alma_id FROM ALMAS a JOIN ETAPA_ALCANCE ea ON a.alma_id = ea.alma_id WHERE a.nombre = ? AND a.apellido = ? AND a.telefono = ? AND ea.fecha_ingreso_alcance = ?");
    $stmt_check_dup->bind_param("ssss", $nombre, $apellido, $telefono, $fecha_actual_check);
    $stmt_check_dup->execute();
    $stmt_check_dup->store_result();
    if ($stmt_check_dup->num_rows > 0) {
        $stmt_check_dup->close();
        $response['success'] = true;
        $response['message'] = 'Persona registrada en Alcance exitosamente.';
        echo json_encode($response);
        $conn->close();
        exit;
    }
    $stmt_check_dup->close();

    // --- Transacción en la BD ---
    $conn->begin_transaction();
    try {
        // Insertar en ALMAS
        $sql_almas = "INSERT INTO ALMAS (telefono, nombre, apellido, sexo, rango_edad_id, necesidad_inmediata, red_pastoral, pais) VALUES (?, ?, ?, ?, ?, ?, 'Pastores Alvarez', 'Venezuela')";
        $stmt_almas = $conn->prepare($sql_almas);
        $stmt_almas->bind_param("ssssis", $telefono, $nombre, $apellido, $sexo, $rango_edad_id, $necesidad_inmediata);
        $stmt_almas->execute();
        $alma_id = $conn->insert_id;
        $stmt_almas->close();

        // Insertar en ETAPA_ALCANCE
        $fecha_actual = date('Y-m-d');
        $estatus_inicial_id = 0; //  = Por Contactar
        $is_911 = $is_emergency ? 1 : 0;

        // Obtener el ID de la vía de llegada
        $via_llegada_id = null;
        $stmt_get_via_id = $conn->prepare("SELECT id FROM VIA_LLEGADA_ALCANCE WHERE nombre = ?");
        $stmt_get_via_id->bind_param("s", $via_de_llegada);
        $stmt_get_via_id->execute();
        $result_via_id = $stmt_get_via_id->get_result();
        if ($row_via_id = $result_via_id->fetch_assoc()) {
            $via_llegada_id = $row_via_id['id'];
        }
        $stmt_get_via_id->close();

        $sql_alcance = "INSERT INTO ETAPA_ALCANCE (alma_id, fecha_ingreso_alcance, via_llegada_alcance_id, cedula_hacedor, nombre_hacedor, estrategia_alcance, estatus_alcance_id, fecha_ultimo_estatus_alcance, necesidad_inmediata, emergencia_911) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt_alcance = $conn->prepare($sql_alcance);
        $stmt_alcance->bind_param("isississsi", $alma_id, $fecha_actual, $via_llegada_id, $cedula_hacedor, $nombre_hacedor, $estrategia_alcance, $estatus_inicial_id, $fecha_actual, $necesidad_inmediata, $is_911);
        $stmt_alcance->execute();
        $stmt_alcance->close();

        $conn->commit();
        $response = ['success' => true, 'message' => 'Persona registrada en Alcance exitosamente.'];

        // --- NOTIFICACIÓN AUTOMÁTICA DE EMERGENCIA 911 ---
        if ($is_911) {
            try {
                if (file_exists(__DIR__ . '/../push/push_helper.php')) {
                    require_once __DIR__ . '/../push/push_helper.php';
                    
                    $target_cedulas = [];

                    // 1. Obtener Pastores, Admins, y Coordinadores Reforma/Kids
                    $query_global = "SELECT DISTINCT cedula FROM USUARIOS 
                                     WHERE rol IN ('Pastor', 'Pastora', 'Admin', 'Coordinador Reforma', 'Coordinador Reforma Kids')
                                        OR rol_secundario IN ('Pastor', 'Pastora', 'Admin', 'Coordinador Reforma', 'Coordinador Reforma Kids')
                                        OR rol_terciario IN ('Pastor', 'Pastora', 'Admin', 'Coordinador Reforma', 'Coordinador Reforma Kids')";
                    $res_global = $conn->query($query_global);
                    if ($res_global) {
                        while ($row = $res_global->fetch_assoc()) {
                            if (!empty($row['cedula'])) {
                                $target_cedulas[] = $row['cedula'];
                            }
                        }
                    }

                    // 2. Obtener el Mayordomo del territorio del hacedor asignado (si aplica)
                    if (!empty($cedula_hacedor) && $cedula_hacedor !== '911') {
                        $query_mayordomo = "SELECT t.mayordomo_id FROM OBREROS o 
                                            JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio 
                                            WHERE o.cedula = ?";
                        $stmt_m = $conn->prepare($query_mayordomo);
                        if ($stmt_m) {
                            $stmt_m->bind_param("s", $cedula_hacedor);
                            $stmt_m->execute();
                            $res_m = $stmt_m->get_result()->fetch_assoc();
                            if ($res_m && !empty($res_m['mayordomo_id'])) {
                                $target_cedulas[] = $res_m['mayordomo_id'];
                            }
                            $stmt_m->close();
                        }
                    }

                    // Eliminar duplicados
                    $target_cedulas = array_unique($target_cedulas);

                    $title = "🚨 EMERGENCIA 911";
                    $body = "El alma " . trim($nombre . " " . $apellido) . " ha sido registrada en Emergencia 911.";
                    // Enlace directo de búsqueda en la app móvil
                    $url = "/app/seguimiento.php?view=alcance&search=" . urlencode($telefono);

                    foreach ($target_cedulas as $target_cedula) {
                        sendPushNotification($conn, $target_cedula, $title, $body, $url);
                    }
                }
            } catch (Exception $push_ex) {
                error_log("Error dispatching 911 registration push: " . $push_ex->getMessage());
            }
        }

    } catch (mysqli_sql_exception $exception) {
        $conn->rollback();
        $response = ['success' => false, 'message' => 'Error al registrar en la base de datos: ' . $exception->getMessage()];
    }

// ========= LÓGICA PARA EL FORMULARIO TIPO FAMILIA =========
} else if ($formType === 'familia') {

    // --- Recopilar datos ---
    $apellido_familia = $_POST['apellido_familia'] ?? '';
    $representante_nombre = $_POST['representante_nombre'] ?? '';
    $representante_telefono = $_POST['representante_telefono'] ?? '';
    $sector = $_POST['sector'] ?? '';
    $lat = $_POST['lat'] ?? null;
    $lng = $_POST['lng'] ?? null;

    // --- Validación básica ---
    if (empty($apellido_familia) || empty($representante_nombre) || empty($representante_telefono)) {
        $response['message'] = 'Por favor, complete los campos obligatorios de la familia.';
        echo json_encode($response);
        exit;
    }

    // --- Inserción en la BD ---
    $sql_fam = "INSERT INTO FAMILIAS (apellido_familia, representante_nombre, representante_telefono, latitud, longitud, sector, es_mayordomo) VALUES (?, ?, ?, ?, ?, ?, 0)";
    $stmt_fam = $conn->prepare($sql_fam);
    $stmt_fam->bind_param("sssdds", $apellido_familia, $representante_nombre, $representante_telefono, $lat, $lng, $sector);

    if ($stmt_fam->execute()) {
        $response = ['success' => true, 'message' => 'Familia registrada exitosamente con ubicación.'];
    } else {
        $response = ['success' => false, 'message' => 'Error al registrar la familia: ' . $stmt_fam->error];
    }
    $stmt_fam->close();
}

// Cerrar la conexión y enviar la respuesta final
$conn->close();
echo json_encode($response);
exit;
?>