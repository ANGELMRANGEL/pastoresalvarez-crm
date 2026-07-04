<?php
require_once '../includes/auth_check.php';

// Roles permitidos
$allowed_roles = ['Admin', 'Pastor'];
if (!in_array($_SESSION['role'], $allowed_roles)) {
    header("location: dashboard.php");
    exit;
}

require_once '../includes/db_connection.php';

// --- API BACKEND HANDLER ---
if (isset($_GET['ajax_action'])) {
    ob_clean();
    ini_set('display_errors', 1);
    header('Content-Type: application/json');
    $action = $_GET['ajax_action'];
    $response = ['status' => 'error', 'message' => 'Acción no válida'];

    // --- FUNCIONES AUXILIARES PARA GESTIÓN DE ROLES (JERARQUÍA) ---
    
    function get_role_priority($role) {
        if (empty($role)) return 100;
        if ($role === 'Admin') return 0;
        if ($role === 'Pastor' || $role === 'Pastora') return 10;
        if ($role === 'Mayordomo') return 20;
        if (strpos($role, 'Coordinador') === 0) return 30;
        if (strpos($role, 'Enlace') === 0) return 40;
        return 50; // Otros (Usuario, Auditor, etc)
    }

    function sort_roles($roles) {
        // Filtrar vacíos y duplicados
        $roles = array_unique(array_filter($roles, function($r) { return !empty($r); }));
        
        // Ordenar por prioridad (menor número = mayor jerarquía)
        usort($roles, function($a, $b) {
            return get_role_priority($a) - get_role_priority($b);
        });
        
        // Reindexar y limitar a 3
        return array_slice(array_values($roles), 0, 3);
    }

    function update_user_roles_db($conn, $user_id, $roles) {
        $r1 = $roles[0] ?? null;
        $r2 = $roles[1] ?? null;
        $r3 = $roles[2] ?? null;

        $stmt = $conn->prepare("UPDATE USUARIOS SET rol = ?, rol_secundario = ?, rol_terciario = ? WHERE id = ?");
        $stmt->bind_param("sssi", $r1, $r2, $r3, $user_id);
        $stmt->execute();
        $stmt->close();
    }

    // Añade un rol al usuario respetando la jerarquía y desplazando los existentes
    function add_role_to_user($conn, $user_id, $new_role) {
        // 1. Verificar unicidad para Coordinadores
        if (strpos($new_role, 'Coordinador') === 0) {
            // Buscar quién tiene este rol actualmente
            $sql = "SELECT id FROM USUARIOS WHERE rol = ? OR rol_secundario = ? OR rol_terciario = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sss", $new_role, $new_role, $new_role);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                if ($row['id'] != $user_id) {
                    // Quitar el rol al usuario anterior
                    $u_id = $row['id'];
                    $s = $conn->prepare("SELECT rol, rol_secundario, rol_terciario FROM USUARIOS WHERE id = ?");
                    $s->bind_param("i", $u_id);
                    $s->execute();
                    $u_data = $s->get_result()->fetch_assoc();
                    $s->close();
                    
                    $roles = [$u_data['rol'], $u_data['rol_secundario'], $u_data['rol_terciario']];
                    $roles = array_diff($roles, [$new_role]); // Remover rol
                    $sorted = sort_roles($roles);
                    update_user_roles_db($conn, $u_id, $sorted);
                }
            }
            $stmt->close();
        }

        $stmt = $conn->prepare("SELECT rol, rol_secundario, rol_terciario FROM USUARIOS WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $u = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$u) return;
        
        $r1 = $u['rol'] ?? '';
        $r2 = $u['rol_secundario'] ?? '';
        $r3 = $u['rol_terciario'] ?? '';
        
        // Si ya tiene el rol, no hacemos nada
        if (in_array($new_role, array_filter([$r1, $r2, $r3]))) return;

        if (!empty($r1) && !empty($r2) && !empty($r3)) {
            // Si los 3 están ocupados, se descarta el terciario (r3) y se agrega el nuevo
            $current_roles = [$r1, $r2, $new_role];
        } else {
            // Sino, agrupamos los no vacíos y agregamos el nuevo
            $current_roles = array_filter([$r1, $r2, $r3]);
            $current_roles[] = $new_role;
        }

        // Ordenamos según la jerarquía establecida (pastor > mayordomo > coordinador > enlace)
        $sorted_roles = sort_roles($current_roles);

        update_user_roles_db($conn, $user_id, $sorted_roles);

        // 2. Actualizar tabla OBREROS para Coordinadores específicos (Global)
        if (strpos($new_role, 'Coordinador') === 0) {
            $col = '';
            if ($new_role === 'Coordinador de Alcance') $col = 'coordinador_alcance_id';
            elseif ($new_role === 'Coordinador de Acompañamiento') $col = 'coordinador_acompanamiento_id';
            elseif ($new_role === 'Coordinador de Formación') $col = 'coordinador_formacion_id';
            
            if ($col) {
                $conn->query("UPDATE OBREROS SET $col = $user_id");
            }
        }
    }

    // --- FUNCIÓN DE SINCRONIZACIÓN MAESTRA ---
    function synchronize_territory_data($conn, $territorio_id) {
        if (!$territorio_id) return;

        // 1. Obtener configuración maestra del Territorio
        $stmt = $conn->prepare("SELECT mayordomo_id, enlace_alcance_id, enlace_acompanamiento_id, enlace_formacion_id FROM TERRITORIOS WHERE id_territorio = ?");
        $stmt->bind_param("i", $territorio_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $terr = $res->fetch_assoc();
        $stmt->close();

        if (!$terr) return;

        $mayordomo_cedula = $terr['mayordomo_id']; 
        $enlace_alc = !empty($terr['enlace_alcance_id']) ? $terr['enlace_alcance_id'] : 0;
        $enlace_aco = !empty($terr['enlace_acompanamiento_id']) ? $terr['enlace_acompanamiento_id'] : 0;
        $enlace_for = !empty($terr['enlace_formacion_id']) ? $terr['enlace_formacion_id'] : 0;

        // 2. Sincronizar OBREROS: No heredan campos de enlace directamente en la tabla OBREROS porque pertenecen a la tabla TERRITORIOS
        // (Solo se mantiene el territorio_id en OBREROS, lo cual ya se hace al asignarlos)
        // No se ejecuta query de UPDATE SET enlace_alcance_id en OBREROS.

        // 3. Sincronizar USUARIOS (Enlaces y Mayordomo): Asegurar territorio_id correcto
        $ids_enlaces = array_filter([$enlace_alc, $enlace_aco, $enlace_for], function($id) { return $id > 0; });
        if (!empty($ids_enlaces)) {
            $ids_str = implode(',', $ids_enlaces);
            $conn->query("UPDATE USUARIOS SET territorio_id = $territorio_id WHERE id IN ($ids_str)");
        }
        if ($mayordomo_cedula) {
            $stmt_may = $conn->prepare("UPDATE USUARIOS SET territorio_id = ? WHERE cedula = ?");
            $stmt_may->bind_param("is", $territorio_id, $mayordomo_cedula);
            $stmt_may->execute();
            $stmt_may->close();
        }

        // 4. Limpiar usuarios desvinculados (Integridad)
        // Establecer territorio_id = NULL para usuarios que apuntan a este territorio pero NO están en la lista actual
        $ids_to_keep = array_filter([$enlace_alc, $enlace_aco, $enlace_for], function($id) { return $id > 0; });
        $ids_str = !empty($ids_to_keep) ? implode(',', $ids_to_keep) : '0';
        
        $sql_clean = "UPDATE USUARIOS SET territorio_id = 18 WHERE territorio_id = ? AND id NOT IN ($ids_str)";
        if ($mayordomo_cedula) {
            $sql_clean .= " AND cedula != ?";
            $stmt_clean = $conn->prepare($sql_clean);
            $stmt_clean->bind_param("is", $territorio_id, $mayordomo_cedula);
        } else {
            $stmt_clean = $conn->prepare($sql_clean);
            $stmt_clean->bind_param("i", $territorio_id);
        }
        $stmt_clean->execute();
        $stmt_clean->close();
    }

    try {
        // 1. BUSCAR ALMAS (AUTOCOMPLETE)
        if ($action === 'search_almas') {
            $term = $_GET['term'] ?? '';
            $sql = "SELECT a.cedula, a.nombre, a.apellido, a.fecha_nacimiento, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre_completo,
                    CASE WHEN o.cedula IS NOT NULL THEN 1 ELSE 0 END as is_obrero
                    FROM ALMAS a
                    LEFT JOIN OBREROS o ON a.cedula = o.cedula
                    WHERE (a.nombre LIKE ? OR a.apellido LIKE ? OR a.cedula LIKE ?) AND a.cedula IS NOT NULL AND a.cedula != 0
                    LIMIT 10";
            $stmt = $conn->prepare($sql);
            $like = "%$term%";
            $stmt->bind_param("sss", $like, $like, $like);
            $stmt->execute();
            $result = $stmt->get_result();
            $data = [];
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
            $response = ['status' => 'success', 'data' => $data];
        }

        // 1.5 BUSCAR USUARIOS PARA ASIGNAR (AUTOCOMPLETE)
        elseif ($action === 'search_users_assign') {
            $term = $_GET['term'] ?? '';
            $like = "%$term%";
            $sql = "SELECT u.id, u.cedula, u.nombre_usuario, u.pin, 
                           CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre_real 
                    FROM USUARIOS u 
                    LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                    WHERE u.nombre_usuario LIKE ? OR CONCAT_WS(' ', a.nombre, a.apellido) LIKE ? 
                    ORDER BY (u.nombre_usuario LIKE ?) DESC, nombre_real ASC
                    LIMIT 10";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sss", $like, $like, $like);
            $stmt->execute();
            $result = $stmt->get_result();
            $data = [];
            while ($row = $result->fetch_assoc()) {
                $realName = !empty($row['nombre_real']) ? $row['nombre_real'] : 'Sin Nombre';
                $row['nombre_completo'] = $row['nombre_usuario'] . " (" . $realName . ")";
                $data[] = $row;
            }
            $response = ['status' => 'success', 'data' => $data];
        }

        // 2. VERIFICAR USUARIO
        elseif ($action === 'check_user') {
            $cedula = $_GET['cedula'] ?? '';
            $stmt = $conn->prepare("SELECT id, nombre_usuario FROM USUARIOS WHERE cedula = ?");
            $stmt->bind_param("s", $cedula);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $response = ['status' => 'success', 'exists' => true, 'user_id' => $row['id'], 'username' => $row['nombre_usuario']];
            } else {
                $response = ['status' => 'success', 'exists' => false];
            }
        }

        // 3. CREAR USUARIO
        elseif ($action === 'create_user') {
            $cedula = $_POST['cedula'];
            $nombre_usuario = $_POST['nombre_usuario'];
            $pin = $_POST['pin'];
            $rol = $_POST['rol'];
            $territorio_id = !empty($_POST['territorio_id']) ? $_POST['territorio_id'] : 18;
            
            $stmt = $conn->prepare("INSERT INTO USUARIOS (cedula, nombre_usuario, pin, rol, territorio_id) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssi", $cedula, $nombre_usuario, $pin, $rol, $territorio_id);
            if ($stmt->execute()) {
                $response = ['status' => 'success', 'user_id' => $stmt->insert_id];
                $new_user_id = $stmt->insert_id;

                // --- NUEVO: Propagar asignación a la tabla TERRITORIOS ---
                if ($territorio_id) {
                    $col_terr = null;
                    $val_terr = null;
                    $type_terr = '';

                    if ($rol === 'Mayordomo') {
                        $col_terr = 'mayordomo_id'; $val_terr = $cedula; $type_terr = 's';
                    } elseif (strpos($rol, 'Enlace Alcance') !== false) {
                        $col_terr = 'enlace_alcance_id'; $val_terr = $new_user_id; $type_terr = 'i';
                    } elseif (strpos($rol, 'Enlace Acompañamiento') !== false) {
                        $col_terr = 'enlace_acompanamiento_id'; $val_terr = $new_user_id; $type_terr = 'i';
                    } elseif (strpos($rol, 'Enlace Formación') !== false) {
                        $col_terr = 'enlace_formacion_id'; $val_terr = $new_user_id; $type_terr = 'i';
                    }

                    if ($col_terr) {
                        $stmt_t = $conn->prepare("UPDATE TERRITORIOS SET $col_terr = ? WHERE id_territorio = ?");
                        $stmt_t->bind_param($type_terr . "i", $val_terr, $territorio_id);
                        $stmt_t->execute();
                        $stmt_t->close();
                    }
                }
                
                // Sincronizar OBREROS si existe coincidencia de cédula
                if (!empty($cedula)) {
                    $stmt_o = $conn->prepare("UPDATE OBREROS SET territorio_id = ? WHERE cedula = ?");
                    $stmt_o->bind_param("is", $territorio_id, $cedula);
                    $stmt_o->execute();
                    $stmt_o->close();

                    if ($territorio_id) {
                        synchronize_territory_data($conn, $territorio_id);
                    }
                }
            } else {
                throw new Exception("Error al crear usuario: " . $stmt->error);
            }
        }

        // 4. OBTENER TERRITORIOS
        elseif ($action === 'get_territories') {
            $sql = "SELECT t.*, 
                    CONCAT(SUBSTRING_INDEX(am.nombre, ' ', 1), IF(LOCATE(' ', am.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(am.nombre, LOCATE(' ', am.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(am.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(am.apellido, ' ', 2), SUBSTRING_INDEX(am.apellido, ' ', 1))) as mayordomo_nombre,
                    CONCAT(SUBSTRING_INDEX(aa.nombre, ' ', 1), IF(LOCATE(' ', aa.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(aa.nombre, LOCATE(' ', aa.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(aa.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(aa.apellido, ' ', 2), SUBSTRING_INDEX(aa.apellido, ' ', 1))) as enlace_alcance_nombre,
                    ua.cedula as enlace_alcance_cedula,
                    CONCAT(SUBSTRING_INDEX(ac.nombre, ' ', 1), IF(LOCATE(' ', ac.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(ac.nombre, LOCATE(' ', ac.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(ac.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(ac.apellido, ' ', 2), SUBSTRING_INDEX(ac.apellido, ' ', 1))) as enlace_acompanamiento_nombre,
                    uc.cedula as enlace_acompanamiento_cedula,
                    CONCAT(SUBSTRING_INDEX(af.nombre, ' ', 1), IF(LOCATE(' ', af.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(af.nombre, LOCATE(' ', af.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(af.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(af.apellido, ' ', 2), SUBSTRING_INDEX(af.apellido, ' ', 1))) as enlace_formacion_nombre,
                    uf.cedula as enlace_formacion_cedula
                    FROM TERRITORIOS t
                    LEFT JOIN ALMAS am ON t.mayordomo_id = am.cedula
                    LEFT JOIN USUARIOS ua ON t.enlace_alcance_id = ua.id LEFT JOIN ALMAS aa ON ua.cedula = aa.cedula
                    LEFT JOIN USUARIOS uc ON t.enlace_acompanamiento_id = uc.id LEFT JOIN ALMAS ac ON uc.cedula = ac.cedula
                    LEFT JOIN USUARIOS uf ON t.enlace_formacion_id = uf.id LEFT JOIN ALMAS af ON uf.cedula = af.cedula
                    ORDER BY t.territorio";
            $res = $conn->query($sql);
            $data = $res->fetch_all(MYSQLI_ASSOC);
            
            foreach ($data as &$row) {
                if (in_array($row['mayordomo_id'], ['00001', '00002', '00003'])) $row['mayordomo_nombre'] = 'Sin Enlace';
                if (in_array($row['enlace_alcance_cedula'], ['00001', '00002', '00003'])) $row['enlace_alcance_nombre'] = 'Sin Enlace';
                if (in_array($row['enlace_acompanamiento_cedula'], ['00001', '00002', '00003'])) $row['enlace_acompanamiento_nombre'] = 'Sin Enlace';
                if (in_array($row['enlace_formacion_cedula'], ['00001', '00002', '00003'])) $row['enlace_formacion_nombre'] = 'Sin Enlace';
            }
            $response = ['status' => 'success', 'data' => $data];
        }

        // 5. GUARDAR TERRITORIO
        elseif ($action === 'save_territory') {
            $id = $_POST['id'] ?? null;
            $nombre = $_POST['territorio'];
            $ubicacion = $_POST['ubicacion'];
            $mayordomo_id = !empty($_POST['mayordomo_id']) ? $_POST['mayordomo_id'] : null; // Cedula
            $enlace_alc = !empty($_POST['enlace_alcance_id']) ? $_POST['enlace_alcance_id'] : null; // User ID
            $enlace_aco = !empty($_POST['enlace_acompanamiento_id']) ? $_POST['enlace_acompanamiento_id'] : null; // User ID
            $enlace_for = !empty($_POST['enlace_formacion_id']) ? $_POST['enlace_formacion_id'] : null; // User ID

            $conn->begin_transaction();
            try {
                // 1. Limpiar asignaciones previas de estos usuarios en otros territorios (para garantizar unicidad)
                if ($enlace_alc) $conn->query("UPDATE TERRITORIOS SET enlace_alcance_id = NULL WHERE enlace_alcance_id = $enlace_alc");
                if ($enlace_aco) $conn->query("UPDATE TERRITORIOS SET enlace_acompanamiento_id = NULL WHERE enlace_acompanamiento_id = $enlace_aco");
                if ($enlace_for) $conn->query("UPDATE TERRITORIOS SET enlace_formacion_id = NULL WHERE enlace_formacion_id = $enlace_for");

                // 2. Guardar/Actualizar Territorio
                if ($id) {
                    $stmt = $conn->prepare("UPDATE TERRITORIOS SET territorio=?, ubicacion=?, mayordomo_id=?, enlace_alcance_id=?, enlace_acompanamiento_id=?, enlace_formacion_id=? WHERE id_territorio=?");
                    $stmt->bind_param("sssiiii", $nombre, $ubicacion, $mayordomo_id, $enlace_alc, $enlace_aco, $enlace_for, $id);
                } else {
                    $stmt = $conn->prepare("INSERT INTO TERRITORIOS (territorio, ubicacion, mayordomo_id, enlace_alcance_id, enlace_acompanamiento_id, enlace_formacion_id) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("sssiii", $nombre, $ubicacion, $mayordomo_id, $enlace_alc, $enlace_aco, $enlace_for);
                }
                
                if (!$stmt->execute()) {
                    throw new Exception($stmt->error);
                }
                $territorio_id = $id ? $id : $conn->insert_id;
                $stmt->close();

                // 3. Asignar Roles (La sincronización de IDs se hace en synchronize_territory_data)
                if ($enlace_alc) add_role_to_user($conn, $enlace_alc, 'Enlace Alcance');
                if ($enlace_aco) add_role_to_user($conn, $enlace_aco, 'Enlace Acompañamiento');
                if ($enlace_for) add_role_to_user($conn, $enlace_for, 'Enlace Formación');
                
                if ($mayordomo_id) {
                    // Buscar ID de usuario por cédula para asignar rol
                    $res_m = $conn->query("SELECT id FROM USUARIOS WHERE cedula = '$mayordomo_id'");
                    if ($u_m = $res_m->fetch_assoc()) {
                        add_role_to_user($conn, $u_m['id'], 'Mayordomo');
                    }
                }

                // 4. EJECUTAR SINCRONIZACIÓN MAESTRA
                synchronize_territory_data($conn, $territorio_id);

                $conn->commit();
                $response = ['status' => 'success'];
            } catch (Exception $e) {
                $conn->rollback();
                throw $e;
            }
        }

        // 6. OBTENER ENLACES
        elseif ($action === 'get_enlaces') {
            // MODIFICADO: Se seleccionan las columnas de ID de enlace de la tabla territorios para validar la asignación
            $sql = "SELECT u.id, u.rol, u.rol_secundario, u.rol_terciario, u.cedula, u.nombre_usuario, 
                           CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre_completo, 
                           t.territorio, t.id_territorio,
                           t.enlace_alcance_id, t.enlace_acompanamiento_id, t.enlace_formacion_id
                    FROM USUARIOS u
                    LEFT JOIN ALMAS a ON u.cedula = a.cedula
                    LEFT JOIN OBREROS o ON u.cedula = o.cedula
                    LEFT JOIN TERRITORIOS t ON (t.enlace_alcance_id = u.id OR t.enlace_acompanamiento_id = u.id OR t.enlace_formacion_id = u.id OR (o.territorio_id = t.id_territorio AND t.id_territorio = 18))
                    WHERE (u.rol LIKE 'Enlace%' OR u.rol_secundario LIKE 'Enlace%' OR u.rol_terciario LIKE 'Enlace%') AND u.nombre_usuario != 'Sin Enlace'
                    ORDER BY u.rol, nombre_completo";
            $res = $conn->query($sql);
            
            // Agrupar filas por usuario para procesar territorios múltiples
            $usersData = [];
            while ($row = $res->fetch_assoc()) {
                $usersData[$row['id']][] = $row;
            }
            
            // Agrupar por etapa
            $grouped = ['alcance' => [], 'acompanamiento' => [], 'formacion' => []];
            
            foreach ($usersData as $userId => $rows) {
                // Usamos la primera fila para datos básicos del usuario
                $baseRow = $rows[0];
                if (in_array($baseRow['cedula'], ['00001', '00002', '00003'])) {
                    $baseRow['nombre_completo'] = 'Sin Enlace';
                }
                
                // Recopilar todos los roles de Enlace que tiene el usuario
                $userRoles = [];
                foreach (['rol', 'rol_secundario', 'rol_terciario'] as $col) {
                    if (!empty($baseRow[$col]) && stripos($baseRow[$col], 'Enlace') !== false) {
                        $userRoles[] = $baseRow[$col];
                    }
                }
                $userRoles = array_unique($userRoles);

                // Procesar cada rol encontrado
                foreach ($userRoles as $role) {
                    $roleLower = strtolower($role);
                    $category = '';
                    $territoryCheckCol = '';

                    if (strpos($roleLower, 'alcance') !== false) { $category = 'alcance'; $territoryCheckCol = 'enlace_alcance_id'; }
                    elseif (strpos($roleLower, 'acompañamiento') !== false || strpos($roleLower, 'acompanamiento') !== false) { $category = 'acompanamiento'; $territoryCheckCol = 'enlace_acompanamiento_id'; }
                    elseif (strpos($roleLower, 'formación') !== false || strpos($roleLower, 'formacion') !== false) { $category = 'formacion'; $territoryCheckCol = 'enlace_formacion_id'; }

                    if ($category) {
                        // Buscar si tiene territorio asignado PARA ESTE ROL ESPECÍFICO
                        $territoryFound = null;
                        foreach ($rows as $tRow) {
                            if ($tRow['id_territorio'] && $tRow[$territoryCheckCol] == $userId) {
                                $territoryFound = $tRow['territorio'];
                                break; // Asumimos un territorio por rol
                            }
                        }

                        $item = $baseRow;
                        $item['rol'] = $role; // Mostrar el rol específico en esta entrada
                        $item['territorio'] = ($territoryFound) ? $territoryFound : ( ($baseRow['id_territorio'] == 18) ? 'Sin territorio' : null );
                        
                        $grouped[$category][] = $item;
                    }
                }
            }
            $response = ['status' => 'success', 'data' => $grouped];
        }

        // 7. OBTENER OBREROS PARA DRAG & DROP
        elseif ($action === 'get_obreros_for_enlace') {
            $enlace_id = $_GET['enlace_id'];
            $stage = $_GET['stage']; // alcance, acompanamiento, formacion
            $col = "enlace_{$stage}_id";
            
            // Mapear la etapa al nombre del rol para la verificación de "Sin Enlace"
            $stage_role_map = [
                'alcance' => 'Enlace Alcance',
                'acompanamiento' => 'Enlace Acompañamiento',
                'formacion' => 'Enlace Formación'
            ];
            $stage_role = $stage_role_map[$stage] ?? '';
            
            // Asignados
            $sqlAssigned = "SELECT o.cedula, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre 
                            FROM OBREROS o JOIN ALMAS a ON o.cedula = a.cedula 
                            WHERE o.$col = ? AND o.activo = 1 AND o.cedula != '0'";
            $stmt = $conn->prepare($sqlAssigned);
            $stmt->bind_param("i", $enlace_id);
            $stmt->execute();
            $assigned = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

            // Sin Asignar: Incluye NULL, 0, o usuarios con nombre_usuario = 'Sin Enlace' para esta etapa específica
            $sqlUnassigned = "SELECT o.cedula, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre 
                              FROM OBREROS o 
                              JOIN ALMAS a ON o.cedula = a.cedula 
                              LEFT JOIN USUARIOS u ON o.$col = u.id
                              WHERE (o.$col IS NULL OR o.$col = 0 OR (u.nombre_usuario = 'Sin Enlace' AND (u.rol = ? OR u.rol_secundario = ? OR u.rol_terciario = ?))) 
                              AND o.activo = 1 AND o.cedula != '0'";
            
            $stmtUn = $conn->prepare($sqlUnassigned);
            $stmtUn->bind_param("sss", $stage_role, $stage_role, $stage_role);
            $stmtUn->execute();
            $unassigned = $stmtUn->get_result()->fetch_all(MYSQLI_ASSOC);

            $response = ['status' => 'success', 'assigned' => $assigned, 'unassigned' => $unassigned];
        }

        // 8. ASIGNAR OBRERO (DRAG & DROP)
        elseif ($action === 'assign_obrero') {
            $cedula = $_POST['cedula'];
            $enlace_id = $_POST['enlace_id']; // 0 para desasignar
            $stage = $_POST['stage'];
            $col = "enlace_{$stage}_id";

            $stmt = $conn->prepare("UPDATE OBREROS SET $col = ? WHERE cedula = ?");
            $stmt->bind_param("is", $enlace_id, $cedula);
            if ($stmt->execute()) {
                $response = ['status' => 'success'];
            } else {
                throw new Exception($stmt->error);
            }
        }

        // 9. OBTENER COORDINADORES
        elseif ($action === 'get_coordinators') {
            $sql = "SELECT u.*, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre_completo 
                    FROM USUARIOS u LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                    WHERE u.rol LIKE 'Coordinador%' OR u.rol_secundario LIKE 'Coordinador%' OR u.rol_terciario LIKE 'Coordinador%' ORDER BY u.rol";
            $res = $conn->query($sql);
            $data = $res->fetch_all(MYSQLI_ASSOC);
            foreach ($data as &$row) {
                if (in_array($row['cedula'], ['00001', '00002', '00003'])) {
                    $row['nombre_completo'] = 'Sin Enlace';
                }
            }
            $response = ['status' => 'success', 'data' => $data];
        }

        // 9.5 OBTENER PASTORES
        elseif ($action === 'get_pastores') {
            $sql = "SELECT u.*, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre_completo 
                    FROM USUARIOS u LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                    WHERE u.rol IN ('Pastor', 'Pastora') OR u.rol_secundario IN ('Pastor', 'Pastora') OR u.rol_terciario IN ('Pastor', 'Pastora') ORDER BY u.rol";
            $res = $conn->query($sql);
            $data = $res->fetch_all(MYSQLI_ASSOC);
            $response = ['status' => 'success', 'data' => $data];
        }

        // 10. OBTENER USUARIOS
        elseif ($action === 'get_users') {
            $sql = "SELECT u.id, u.cedula, u.nombre_usuario, u.rol, u.rol_secundario, u.rol_terciario, 
                           COALESCE(u.territorio_id, o.territorio_id) as territorio_id, 
                           t.territorio as nombre_territorio, 
                           CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre_completo 
                    FROM USUARIOS u 
                    LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                    LEFT JOIN OBREROS o ON u.cedula = o.cedula
                    LEFT JOIN TERRITORIOS t ON COALESCE(u.territorio_id, o.territorio_id) = t.id_territorio
                    WHERE u.nombre_usuario != 'Sin Enlace' AND u.nombre_usuario != 'admin'
                    ORDER BY nombre_completo";
            $res = $conn->query($sql);
            $data = $res->fetch_all(MYSQLI_ASSOC);
            foreach ($data as &$row) {
                if ($row['territorio_id'] == 18 && empty($row['nombre_territorio'])) {
                    $row['nombre_territorio'] = 'Sin territorio';
                }
                if (in_array($row['cedula'], ['00001', '00002', '00003'])) {
                    $row['nombre_completo'] = 'Sin Enlace';
                }
            }
            $response = ['status' => 'success', 'data' => $data];
        }

        // 11. OBTENER DETALLES DE USUARIO
        elseif ($action === 'get_user') {
            $id = $_GET['id'];
            $stmt = $conn->prepare("SELECT u.*, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre_completo 
                                    FROM USUARIOS u LEFT JOIN ALMAS a ON u.cedula = a.cedula 
                                    WHERE u.id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $data = $stmt->get_result()->fetch_assoc();
            if ($data && in_array($data['cedula'], ['00001', '00002', '00003'])) {
                $data['nombre_completo'] = 'Sin Enlace';
            }
            $response = ['status' => 'success', 'data' => $data];
        }

        // 12. ACTUALIZAR USUARIO
        elseif ($action === 'update_user') {
            $id = $_POST['id'];
            $nombre_usuario = $_POST['nombre_usuario'];
            
            // Obtener roles actuales para preservar los que no vienen en el formulario (secundario/terciario)
            $stmt_curr = $conn->prepare("SELECT rol_secundario, rol_terciario FROM USUARIOS WHERE id = ?");
            $stmt_curr->bind_param("i", $id);
            $stmt_curr->execute();
            $curr_roles = $stmt_curr->get_result()->fetch_assoc();
            $stmt_curr->close();

            $rol_principal = $_POST['rol'];
            $rol_secundario = isset($_POST['rol_secundario']) ? $_POST['rol_secundario'] : ($curr_roles['rol_secundario'] ?? null);
            $rol_terciario = isset($_POST['rol_terciario']) ? $_POST['rol_terciario'] : ($curr_roles['rol_terciario'] ?? null);
            $territorio_id = !empty($_POST['territorio_id']) ? $_POST['territorio_id'] : null;
            $pin = $_POST['pin'];
            $cedula = $_POST['cedula'];
            
            // Ordenar roles antes de guardar
            $sorted_roles = sort_roles([$rol_principal, $rol_secundario, $rol_terciario]);
            
            $sql = "UPDATE USUARIOS SET nombre_usuario = ?, rol = ?, rol_secundario = ?, rol_terciario = ?, cedula = ?, territorio_id = ?";
            $params = [$nombre_usuario, $sorted_roles[0] ?? null, $sorted_roles[1] ?? null, $sorted_roles[2] ?? null, $cedula, $territorio_id];
            $types = "sssssi";
            
            if (!empty($pin)) {
                $sql .= ", pin = ?";
                $params[] = $pin;
                $types .= "s";
            }
            
            $sql .= " WHERE id = ?";
            $params[] = $id;
            $types .= "i";
            
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            
            if ($stmt->execute()) {
                // --- NUEVO: Propagar asignación a la tabla TERRITORIOS (Actualización) ---
                if ($territorio_id) {
                    // Revisar roles para actualizar la tabla maestra de territorios
                    $roles_to_check = $sorted_roles;
                    foreach ($roles_to_check as $r) {
                        $col_terr = null;
                        $val_terr = null;
                        $type_terr = '';

                        if ($r === 'Mayordomo') {
                            $col_terr = 'mayordomo_id'; $val_terr = $cedula; $type_terr = 's';
                        } elseif (strpos($r, 'Enlace Alcance') !== false) {
                            $col_terr = 'enlace_alcance_id'; $val_terr = $id; $type_terr = 'i';
                        } elseif (strpos($r, 'Enlace Acompañamiento') !== false) {
                            $col_terr = 'enlace_acompanamiento_id'; $val_terr = $id; $type_terr = 'i';
                        } elseif (strpos($r, 'Enlace Formación') !== false) {
                            $col_terr = 'enlace_formacion_id'; $val_terr = $id; $type_terr = 'i';
                        }

                        if ($col_terr) {
                            $stmt_t = $conn->prepare("UPDATE TERRITORIOS SET $col_terr = ? WHERE id_territorio = ?");
                            $stmt_t->bind_param($type_terr . "i", $val_terr, $territorio_id);
                            $stmt_t->execute();
                            $stmt_t->close();
                        }
                    }
                }

                // Sincronizar OBREROS si existe coincidencia de cédula y es realmente un obrero
                if (!empty($cedula)) {
                    // Verificar si existe como OBRERO primero
                    $res_check_ob = $conn->query("SELECT territorio_id FROM OBREROS WHERE cedula = '$cedula'");
                    if ($res_check_ob && $res_check_ob->num_rows > 0) {
                        $row_old = $res_check_ob->fetch_assoc();
                        $old_territorio_id = $row_old ? (int)$row_old['territorio_id'] : 18;

                        $stmt_o = $conn->prepare("UPDATE OBREROS SET territorio_id = ? WHERE cedula = ?");
                        $stmt_o->bind_param("is", $territorio_id, $cedula);
                        $stmt_o->execute();
                        $stmt_o->close();

                        // Si cambió de territorio, procesar la mudanza de discípulos
                        if ($territorio_id && $territorio_id != $old_territorio_id) {
                            $almas_migrar = isset($_POST['almas_migrar']) ? json_decode($_POST['almas_migrar'], true) : [];
                            
                            // Obtener mayordomo del territorio que abandona (old_territorio_id)
                            $res_may = $conn->query("SELECT mayordomo_id FROM TERRITORIOS WHERE id_territorio = $old_territorio_id");
                            $row_may = $res_may->fetch_assoc();
                            $mayordomo_cedula = ($row_may && !empty($row_may['mayordomo_id'])) ? $row_may['mayordomo_id'] : '0';

                            // Procesar migrar/quedar
                            foreach ($almas_migrar as $item) {
                                $alma_id = (int)$item['alma_id'];
                                $stage = $item['stage']; // 'alcance', 'acompanamiento', 'formacion'
                                $mudarse = (int)$item['mudarse']; // 1 o 0

                                $table = '';
                                $col_obrero = '';
                                if ($stage === 'alcance') {
                                    $table = 'ETAPA_ALCANCE'; $col_obrero = 'cedula_hacedor';
                                } elseif ($stage === 'acompanamiento') {
                                    $table = 'ETAPA_ACOMPANAMIENTO'; $col_obrero = 'cedula_acompanante';
                                } elseif ($stage === 'formacion') {
                                    $table = 'ETAPA_FORMACION'; $col_obrero = 'cedula_mentor';
                                }

                                if ($table) {
                                    if ($mudarse === 1) {
                                        $conn->query("UPDATE $table SET territorio_id = $territorio_id WHERE alma_id = $alma_id");
                                    } else {
                                        $conn->query("UPDATE $table SET $col_obrero = '$mayordomo_cedula', territorio_id = $old_territorio_id WHERE alma_id = $alma_id");
                                    }
                                }
                            }
                        }

                        if ($territorio_id) {
                            synchronize_territory_data($conn, $territorio_id);
                        } else {
                            // Si se quita el territorio, se mantiene territorio_id = 18 (Sin territorio)
                            $conn->query("UPDATE OBREROS SET territorio_id = 18 WHERE cedula = '$cedula'");
                        }
                    }
                }
                $response = ['status' => 'success'];
            } else {
                throw new Exception($stmt->error);
            }
        }

        // 13. ELIMINAR TERRITORIO
        elseif ($action === 'delete_territory') {
            $id = $_POST['id'];
            $conn->begin_transaction();
            try {
                $conn->query("UPDATE OBREROS SET territorio_id = 18 WHERE territorio_id = $id");
                $conn->query("UPDATE USUARIOS SET territorio_id = 18 WHERE territorio_id = $id");
                $conn->query("DELETE FROM TERRITORIOS WHERE id_territorio = $id");
                $conn->commit();
                $response = ['status' => 'success'];
            } catch (Exception $e) {
                $conn->rollback();
                throw $e;
            }
        }

        // 14. ELIMINAR USUARIO
        elseif ($action === 'delete_user') {
            $id = $_POST['id'];
            if ($conn->query("DELETE FROM USUARIOS WHERE id = $id")) {
                $response = ['status' => 'success'];
            } else {
                throw new Exception($conn->error);
            }
        }

        // 15. ACTUALIZAR ENLACE COMPLETO (DESDE MODAL UNIFICADA)
        elseif ($action === 'update_enlace_full') {
            $user_id = $_POST['user_id'];
            $cedula = $_POST['cedula'];
            $rol = $_POST['rol'];
            $territorio_id = !empty($_POST['territorio_id']) ? $_POST['territorio_id'] : null;

            $conn->begin_transaction();
            try {
                // 1. Actualizar Usuario (Cedula y Rol)
                $stmt = $conn->prepare("UPDATE USUARIOS SET cedula = ? WHERE id = ?");
                $stmt->bind_param("si", $cedula, $user_id);
                $stmt->execute();
                
                // Actualizar Rol usando lógica de slots
                add_role_to_user($conn, $user_id, $rol);

                // 2. Identificar territorios afectados antes de limpiar (para sincronizar después)
                $affected_territories = [];
                $res_t = $conn->query("SELECT id_territorio FROM TERRITORIOS WHERE enlace_alcance_id = $user_id OR enlace_acompanamiento_id = $user_id OR enlace_formacion_id = $user_id");
                while($row_t = $res_t->fetch_assoc()) {
                    $affected_territories[] = $row_t['id_territorio'];
                }

                // 3. Desvincular de cualquier territorio anterior (limpieza)
                $conn->query("UPDATE TERRITORIOS SET enlace_alcance_id = NULL WHERE enlace_alcance_id = $user_id");
                $conn->query("UPDATE TERRITORIOS SET enlace_acompanamiento_id = NULL WHERE enlace_acompanamiento_id = $user_id");
                $conn->query("UPDATE TERRITORIOS SET enlace_formacion_id = NULL WHERE enlace_formacion_id = $user_id");

                // 4. Vincular al nuevo territorio (si se seleccionó uno)
                if ($territorio_id) {
                    $col = '';
                    if (stripos($rol, 'Alcance') !== false) $col = 'enlace_alcance_id';
                    elseif (stripos($rol, 'Acompañamiento') !== false || stripos($rol, 'Acompanamiento') !== false) $col = 'enlace_acompanamiento_id';
                    elseif (stripos($rol, 'Formación') !== false || stripos($rol, 'Formacion') !== false) $col = 'enlace_formacion_id';

                    if ($col) {
                        $conn->query("UPDATE TERRITORIOS SET $col = $user_id WHERE id_territorio = $territorio_id");
                        $affected_territories[] = $territorio_id;
                    }
                }

                // Sincronizar OBREROS si existe coincidencia de cédula y es realmente un obrero
                if (!empty($cedula)) {
                    $res_check_ob = $conn->query("SELECT territorio_id FROM OBREROS WHERE cedula = '$cedula'");
                    if ($res_check_ob && $res_check_ob->num_rows > 0) {
                        $row_old = $res_check_ob->fetch_assoc();
                        $old_territorio_id = $row_old ? (int)$row_old['territorio_id'] : 18;
                        $new_target_terr = $territorio_id ? (int)$territorio_id : 18;

                        $stmt_o = $conn->prepare("UPDATE OBREROS SET territorio_id = ? WHERE cedula = ?");
                        $stmt_o->bind_param("is", $new_target_terr, $cedula);
                        $stmt_o->execute();
                        $stmt_o->close();

                        // Si cambió de territorio, procesar la mudanza de discípulos
                        if ($new_target_terr != $old_territorio_id) {
                            $almas_migrar = isset($_POST['almas_migrar']) ? json_decode($_POST['almas_migrar'], true) : [];
                            
                            // Obtener mayordomo del territorio que abandona (old_territorio_id)
                            $res_may = $conn->query("SELECT mayordomo_id FROM TERRITORIOS WHERE id_territorio = $old_territorio_id");
                            $row_may = $res_may->fetch_assoc();
                            $mayordomo_cedula = ($row_may && !empty($row_may['mayordomo_id'])) ? $row_may['mayordomo_id'] : '0';

                            // Procesar migrar/quedar
                            foreach ($almas_migrar as $item) {
                                $alma_id = (int)$item['alma_id'];
                                $stage = $item['stage']; // 'alcance', 'acompanamiento', 'formacion'
                                $mudarse = (int)$item['mudarse']; // 1 o 0

                                $table = '';
                                $col_obrero = '';
                                if ($stage === 'alcance') {
                                    $table = 'ETAPA_ALCANCE'; $col_obrero = 'cedula_hacedor';
                                } elseif ($stage === 'acompanamiento') {
                                    $table = 'ETAPA_ACOMPANAMIENTO'; $col_obrero = 'cedula_acompanante';
                                } elseif ($stage === 'formacion') {
                                    $table = 'ETAPA_FORMACION'; $col_obrero = 'cedula_mentor';
                                }

                                if ($table) {
                                    if ($mudarse === 1) {
                                        $conn->query("UPDATE $table SET territorio_id = $new_target_terr WHERE alma_id = $alma_id");
                                    } else {
                                        $conn->query("UPDATE $table SET $col_obrero = '$mayordomo_cedula', territorio_id = $old_territorio_id WHERE alma_id = $alma_id");
                                    }
                                }
                            }
                        }

                        if ($new_target_terr && $new_target_terr != 18) {
                            $affected_territories[] = $new_target_terr;
                        }
                    }
                }
                
                // 5. Sincronizar todos los territorios afectados
                $affected_territories = array_unique($affected_territories);
                foreach ($affected_territories as $tid) {
                    synchronize_territory_data($conn, $tid);
                }

                $conn->commit();
                $response = ['status' => 'success'];
            } catch (Exception $e) {
                $conn->rollback();
                throw $e;
            }
        }

        // 16. ASIGNAR ROL A USUARIO EXISTENTE
        elseif ($action === 'assign_role') {
            $user_id = $_POST['user_id'];
            $rol = $_POST['rol'];
            add_role_to_user($conn, $user_id, $rol);
            $response = ['status' => 'success'];
        }

        // 17. REMOVER ROL (SIN ELIMINAR USUARIO)
        elseif ($action === 'remove_role') {
            $user_id = $_POST['id'];
            $type = $_POST['type']; // 'Coordinador' o 'Enlace'

            $conn->begin_transaction();
            try {
                // 1. Obtener roles actuales
                $stmt = $conn->prepare("SELECT rol, rol_secundario, rol_terciario FROM USUARIOS WHERE id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $u = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($u) {
                    $roles = [$u['rol'], $u['rol_secundario'], $u['rol_terciario']];
                    $new_roles = [];
                    $removed_roles = [];

                    foreach ($roles as $r) {
                        if (strpos($r, $type) !== false) {
                            $removed_roles[] = $r;
                        } else {
                            $new_roles[] = $r;
                        }
                    }

                    // Actualizar roles del usuario (reordenar)
                    $sorted = sort_roles($new_roles);
                    update_user_roles_db($conn, $user_id, $sorted);

                    // Limpiar relaciones en TERRITORIOS y OBREROS
                    foreach ($removed_roles as $r) {
                        $col = '';
                        if (stripos($r, 'Alcance') !== false) $col = strpos($r, 'Coordinador') !== false ? 'coordinador_alcance_id' : 'enlace_alcance_id';
                        elseif (stripos($r, 'Acompañamiento') !== false || stripos($r, 'Acompanamiento') !== false) $col = strpos($r, 'Coordinador') !== false ? 'coordinador_acompanamiento_id' : 'enlace_acompanamiento_id';
                        elseif (stripos($r, 'Formación') !== false || stripos($r, 'Formacion') !== false) $col = strpos($r, 'Coordinador') !== false ? 'coordinador_formacion_id' : 'enlace_formacion_id';
                        
                        if ($col) {
                            if (strpos($r, 'Enlace') !== false) $conn->query("UPDATE TERRITORIOS SET $col = NULL WHERE $col = $user_id");
                            $conn->query("UPDATE OBREROS SET $col = 0 WHERE $col = $user_id");
                        }
                    }
                }
                $conn->commit();
                $response = ['status' => 'success'];
            } catch (Exception $e) {
                $conn->rollback();
                $response['message'] = $e->getMessage();
            }
        }

        // 18. OBTENER OBREROS PARA TERRITORIO (DRAG & DROP)
        elseif ($action === 'get_obreros_for_territory') {
            $territorio_id = $_GET['territorio_id'];
            
            // Asignados al territorio
            $sqlAssigned = "SELECT o.cedula, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre 
                            FROM OBREROS o JOIN ALMAS a ON o.cedula = a.cedula 
                            WHERE o.territorio_id = ? AND o.activo = 1 AND o.cedula != '0'";
            $stmt = $conn->prepare($sqlAssigned);
            $stmt->bind_param("i", $territorio_id);
            $stmt->execute();
            $assigned = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

            // Sin Asignar (territorio_id NULL o 0)
            $sqlUnassigned = "SELECT o.cedula, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre 
                              FROM OBREROS o JOIN ALMAS a ON o.cedula = a.cedula 
                              WHERE (o.territorio_id IS NULL OR o.territorio_id = 0 OR o.territorio_id = 18) AND o.activo = 1 AND o.cedula != '0'";
            $resUn = $conn->query($sqlUnassigned);
            $unassigned = $resUn->fetch_all(MYSQLI_ASSOC);

            $response = ['status' => 'success', 'assigned' => $assigned, 'unassigned' => $unassigned];
        }

        // 19. ASIGNAR OBRERO A TERRITORIO
        elseif ($action === 'assign_obrero_to_territory') {
            $cedula = $_POST['cedula'];
            $territorio_id = $_POST['territorio_id']; // 0 para desasignar

            $conn->begin_transaction();
            try {
                if ($territorio_id > 0) {
                    // Asignar territorio (la sincronización de enlaces se hará con la función maestra)
                    $stmt = $conn->prepare("UPDATE OBREROS SET territorio_id = ? WHERE cedula = ?");
                    $stmt->bind_param("is", $territorio_id, $cedula);
                    
                    // Sincronizar Usuario si existe
                    $conn->query("UPDATE USUARIOS SET territorio_id = $territorio_id WHERE cedula = '$cedula'");
                } else {
                    // Desasignar (mandar a territorio 18)
                    $stmt = $conn->prepare("UPDATE OBREROS SET territorio_id = 18 WHERE cedula = ?");
                    $stmt->bind_param("s", $cedula);

                    // Desasignar Usuario si existe
                    $stmtU = $conn->prepare("UPDATE USUARIOS SET territorio_id = 18 WHERE cedula = ?");
                    $stmtU->bind_param("s", $cedula);
                    $stmtU->execute();
                    $stmtU->close();
                }
                
                if (!$stmt->execute()) throw new Exception($stmt->error);
                $stmt->close();
                
                // Ejecutar sincronización maestra para el territorio destino
                if ($territorio_id > 0) {
                    synchronize_territory_data($conn, $territorio_id);
                }
                
                $conn->commit();
                $response = ['status' => 'success'];
            } catch (Exception $e) {
                $conn->rollback();
                throw $e;
            }
        }

        // 20. GUARDAR LISTA DE OBREROS (BULK SAVE)
        elseif ($action === 'save_obreros_list') {
            $target_type = $_POST['target_type']; // 'enlace' or 'territorio'
            $target_id = $_POST['target_id'];
            $obreros = isset($_POST['obreros']) ? $_POST['obreros'] : []; // Array of cedulas

            $conn->begin_transaction();
            try {
                if ($target_type === 'enlace') {
                    // Nota: enlace_xxx_id no existe en la tabla OBREROS en el esquema actual.
                    // Para asignar obreros a un enlace, lo que se hace es que los obreros pertenecen a un territorio
                    // y ese territorio tiene asignado un enlace. Los obreros no se vinculan directamente al enlace.
                    // No realizamos cambios a OBREROS por enlace en la DB porque se infiere a través de su territorio_id.
                    
                } elseif ($target_type === 'territorio') {
                    // 1. Desasignar (Territorio) a los que NO están en la lista
                    $sqlReset = "UPDATE OBREROS SET territorio_id = 18 WHERE territorio_id = ?";
                    
                    if (!empty($obreros)) {
                        $placeholders = implode(',', array_fill(0, count($obreros), '?'));
                        $sqlReset .= " AND cedula NOT IN ($placeholders)";
                        
                        $paramsReset = array_merge([$target_id], $obreros);
                        $typesReset = 'i' . str_repeat('s', count($obreros));
                    } else {
                        $paramsReset = [$target_id];
                        $typesReset = 'i';
                    }

                    $stmtReset = $conn->prepare($sqlReset);
                    $stmtReset->bind_param($typesReset, ...$paramsReset);
                    $stmtReset->execute();

                    // (Opcional: Desasignar usuarios también, pero la lógica de usuarios es más compleja, lo dejamos así por ahora)

                    // 2. Asignar a los que están en la lista
                    if (!empty($obreros)) {
                        // Antes de cambiar, buscar los obreros que estaban en territorio 18 (sin asignar)
                        foreach ($obreros as $ced) {
                            $res_curr = $conn->query("SELECT territorio_id FROM OBREROS WHERE cedula = '$ced'");
                            if ($res_curr && $res_curr->num_rows > 0) {
                                $row_curr = $res_curr->fetch_assoc();
                                $old_t = (int)$row_curr['territorio_id'];
                                if ($old_t === 18) {
                                    // Sincronizar todos sus discípulos al nuevo territorio
                                    $conn->query("UPDATE ETAPA_ALCANCE SET territorio_id = $target_id WHERE cedula_hacedor = '$ced'");
                                    $conn->query("UPDATE ETAPA_ACOMPANAMIENTO SET territorio_id = $target_id WHERE cedula_acompanante = '$ced'");
                                    $conn->query("UPDATE ETAPA_FORMACION SET territorio_id = $target_id WHERE cedula_mentor = '$ced'");
                                }
                            }
                        }

                        $placeholders = implode(',', array_fill(0, count($obreros), '?'));
                        
                        // Obreros (Solo asignamos territorio, la función maestra llenará los enlaces)
                        $sqlAssign = "UPDATE OBREROS SET territorio_id = ? WHERE cedula IN ($placeholders)";
                        $stmtAssign = $conn->prepare($sqlAssign);
                        $paramsAssign = array_merge([$target_id], $obreros);
                        $typesAssign = 'i' . str_repeat('s', count($obreros));
                        $stmtAssign->bind_param($typesAssign, ...$paramsAssign);
                        $stmtAssign->execute();

                        // Usuarios
                        $sqlAssignU = "UPDATE USUARIOS SET territorio_id = ? WHERE cedula IN ($placeholders)";
                        $stmtAssignU = $conn->prepare($sqlAssignU);
                        $paramsAssignU = array_merge([$target_id], $obreros);
                        $typesAssignU = 'i' . str_repeat('s', count($obreros));
                        $stmtAssignU->bind_param($typesAssignU, ...$paramsAssignU);
                        $stmtAssignU->execute();
                    }
                    
                    // 3. Sincronización Maestra
                    synchronize_territory_data($conn, $target_id);
                }
                
                $conn->commit();
                $response = ['status' => 'success'];
            } catch (Exception $e) {
                $conn->rollback();
                $response['message'] = $e->getMessage();
            }
        }

        // 21. OBTENER OBREROS (NUEVO)
        elseif ($action === 'get_obreros') {
            $sql = "SELECT o.cedula, o.hacedor, o.acompanante, o.mentor, o.activo, o.pin, o.territorio_id, t.territorio as nombre_territorio,
                           CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1))) as nombre_completo,
                           a.telefono,
                           (
                               (SELECT COUNT(*) FROM ETAPA_ALCANCE ea LEFT JOIN ESTATUS_DE_ALCANCE s ON ea.estatus_alcance_id = s.id WHERE ea.cedula_hacedor = o.cedula AND (s.estatus NOT IN ('Alcanzado', 'No alcanzado') OR s.estatus IS NULL)) +
                               (SELECT COUNT(*) FROM ETAPA_ACOMPANAMIENTO ea LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO s ON ea.estatus_acompanamiento_id = s.id WHERE ea.cedula_acompanante = o.cedula AND (s.estatus NOT IN ('No Ganado', 'Desistió', 'Ganado', 'Otra red', 'Otra Iglesia') OR s.estatus IS NULL)) +
                               (SELECT COUNT(*) FROM ETAPA_FORMACION ef LEFT JOIN ESTATUS_DE_FORMACION s ON ef.estatus_formacion_id = s.id WHERE ef.cedula_mentor = o.cedula AND (s.estatus NOT IN ('No Continúa', 'Desistió', 'Otra red', 'Otra Iglesia') OR s.estatus IS NULL))
                           ) as total_almas
                    FROM OBREROS o
                    LEFT JOIN ALMAS a ON o.cedula = a.cedula
                    LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio
                    ORDER BY nombre_completo";
            $res = $conn->query($sql);
            $data = $res->fetch_all(MYSQLI_ASSOC);
            foreach ($data as &$row) {
                if ($row['territorio_id'] == 18 && empty($row['nombre_territorio'])) {
                    $row['nombre_territorio'] = 'Sin territorio';
                }
            }
            $response = ['status' => 'success', 'data' => $data];
        }

        // 22. TOGGLE ROL OBRERO (NUEVO)
        elseif ($action === 'toggle_obrero_role') {
            $cedula = $_POST['cedula'];
            $field = $_POST['field']; // hacedor, acompanante, mentor, activo
            $value = (int)$_POST['value'];
            
            $allowed_fields = ['hacedor', 'acompanante', 'mentor', 'activo'];
            if (!in_array($field, $allowed_fields)) throw new Exception("Campo no permitido");
            
            $stmt = $conn->prepare("UPDATE OBREROS SET $field = ? WHERE cedula = ?");
            $stmt->bind_param("is", $value, $cedula);
            if ($stmt->execute()) {
                $response = ['status' => 'success'];
            } else {
                throw new Exception($stmt->error);
            }
        }

        // 23. ELIMINAR OBRERO (NUEVO)
        elseif ($action === 'delete_obrero_from_gestion') {
            $cedula = $_POST['cedula'];
            if ($conn->query("DELETE FROM OBREROS WHERE cedula = '$cedula'")) {
                $response = ['status' => 'success'];
            } else {
                throw new Exception($conn->error);
            }
        }

        // 24. ACTUALIZAR DATOS OBRERO (PIN/TERRITORIO) (NUEVO)
        elseif ($action === 'update_obrero_data') {
            $cedula = $_POST['cedula'];
            $pin = $_POST['pin'];
            $territorio_id = !empty($_POST['territorio_id']) ? (int)$_POST['territorio_id'] : null;
            $almas_migrar = isset($_POST['almas_migrar']) ? json_decode($_POST['almas_migrar'], true) : [];
            
            $conn->begin_transaction();
            try {
                // Obtener territorio anterior
                $res_old = $conn->query("SELECT territorio_id FROM OBREROS WHERE cedula = '$cedula'");
                $row_old = $res_old->fetch_assoc();
                $old_territorio_id = $row_old ? (int)$row_old['territorio_id'] : 18;

                $stmt = $conn->prepare("UPDATE OBREROS SET pin = ?, territorio_id = ? WHERE cedula = ?");
                $stmt->bind_param("sis", $pin, $territorio_id, $cedula);
                if (!$stmt->execute()) {
                    throw new Exception($stmt->error);
                }
                $stmt->close();
                
                // Si cambió de territorio, procesar la mudanza de discípulos
                if ($territorio_id && $territorio_id != $old_territorio_id) {
                    // Obtener mayordomo del territorio que abandona (old_territorio_id)
                    $res_may = $conn->query("SELECT mayordomo_id FROM TERRITORIOS WHERE id_territorio = $old_territorio_id");
                    $row_may = $res_may->fetch_assoc();
                    $mayordomo_cedula = ($row_may && !empty($row_may['mayordomo_id'])) ? $row_may['mayordomo_id'] : '0';

                    // Procesar migrar/quedar
                    foreach ($almas_migrar as $item) {
                        $alma_id = (int)$item['alma_id'];
                        $stage = $item['stage']; // 'alcance', 'acompanamiento', 'formacion'
                        $mudarse = (int)$item['mudarse']; // 1 o 0

                        $table = '';
                        $col_obrero = '';
                        if ($stage === 'alcance') {
                            $table = 'ETAPA_ALCANCE'; $col_obrero = 'cedula_hacedor';
                        } elseif ($stage === 'acompanamiento') {
                            $table = 'ETAPA_ACOMPANAMIENTO'; $col_obrero = 'cedula_acompanante';
                        } elseif ($stage === 'formacion') {
                            $table = 'ETAPA_FORMACION'; $col_obrero = 'cedula_mentor';
                        }

                        if ($table) {
                            if ($mudarse === 1) {
                                // Cambia su territorio con el obrero
                                $conn->query("UPDATE $table SET territorio_id = $territorio_id WHERE alma_id = $alma_id");
                            } else {
                                // Se queda: mantiene el territorio anterior, pero el obrero se cambia por el mayordomo
                                $conn->query("UPDATE $table SET $col_obrero = '$mayordomo_cedula', territorio_id = $old_territorio_id WHERE alma_id = $alma_id");
                            }
                        }
                    }
                }

                // Sincronizar si se asignó territorio
                if ($territorio_id) {
                    synchronize_territory_data($conn, $territorio_id);
                }
                
                $conn->commit();
                $response = ['status' => 'success'];
            } catch (Exception $e) {
                $conn->rollback();
                throw $e;
            }
        }

        // 25. OBTENER DETALLES COMPLETOS DE OBRERO (NUEVO)
        elseif ($action === 'get_obrero_details') {
            $cedula = $_GET['cedula'];
            
            // 1. Obrero & Alma Info
            $nameExpr = "CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), IF(LOCATE(' ', a.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(a.nombre, LOCATE(' ', a.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(a.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(a.apellido, ' ', 2), SUBSTRING_INDEX(a.apellido, ' ', 1)))";
            
            $sqlInfo = "SELECT o.cedula, o.pin, o.territorio_id, 
                            a.sexo, a.telefono, a.sector,
                            $nameExpr as nombre_completo
                        FROM OBREROS o
                        LEFT JOIN ALMAS a ON o.cedula = a.cedula
                        WHERE o.cedula = ?";
            $stmt = $conn->prepare($sqlInfo);
            $stmt->bind_param("s", $cedula);
            $stmt->execute();
            $info = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            // 2. Alcance
            $sqlAlc = "SELECT ea.alma_id, $nameExpr as nombre, s.estatus FROM ETAPA_ALCANCE ea JOIN ALMAS a ON ea.alma_id = a.alma_id LEFT JOIN ESTATUS_DE_ALCANCE s ON ea.estatus_alcance_id = s.id WHERE ea.cedula_hacedor = ? AND (s.estatus NOT IN ('Alcanzado', 'No alcanzado') OR s.estatus IS NULL)";
            $stmt = $conn->prepare($sqlAlc);
            $stmt->bind_param("s", $cedula);
            $stmt->execute();
            $alcance = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            // 3. Acompañamiento
            $sqlAco = "SELECT ea.alma_id, $nameExpr as nombre, s.estatus FROM ETAPA_ACOMPANAMIENTO ea JOIN ALMAS a ON ea.alma_id = a.alma_id LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO s ON ea.estatus_acompanamiento_id = s.id WHERE ea.cedula_acompanante = ? AND (s.estatus NOT IN ('No Ganado', 'Desistió', 'Ganado', 'Otra red', 'Otra Iglesia') OR s.estatus IS NULL)";
            $stmt = $conn->prepare($sqlAco);
            $stmt->bind_param("s", $cedula);
            $stmt->execute();
            $acompanamiento = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            // 4. Formación
            $sqlFor = "SELECT ef.alma_id, $nameExpr as nombre, s.estatus FROM ETAPA_FORMACION ef JOIN ALMAS a ON ef.alma_id = a.alma_id LEFT JOIN ESTATUS_DE_FORMACION s ON ef.estatus_formacion_id = s.id WHERE ef.cedula_mentor = ? AND (s.estatus NOT IN ('No Continúa', 'Desistió', 'Otra red', 'Otra Iglesia') OR s.estatus IS NULL)";
            $stmt = $conn->prepare($sqlFor);
            $stmt->bind_param("s", $cedula);
            $stmt->execute();
            $formacion = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            // 5. Verificar si es Enlace de algún territorio
            $sqlEnlace = "SELECT t.territorio FROM TERRITORIOS t 
                          JOIN USUARIOS u ON (t.enlace_alcance_id = u.id OR t.enlace_acompanamiento_id = u.id OR t.enlace_formacion_id = u.id)
                          WHERE u.cedula = ?";
            $stmt = $conn->prepare($sqlEnlace);
            $stmt->bind_param("s", $cedula);
            $stmt->execute();
            $resEnlace = $stmt->get_result();
            $es_enlace_de = null;
            if ($rowEnlace = $resEnlace->fetch_assoc()) {
                $es_enlace_de = $rowEnlace['territorio'];
            }
            $stmt->close();

            // 6. Verificar si es Mayordomo de algún territorio
            $sqlMayordomo = "SELECT territorio FROM TERRITORIOS WHERE mayordomo_id = ?";
            $stmt = $conn->prepare($sqlMayordomo);
            $stmt->bind_param("s", $cedula);
            $stmt->execute();
            $resMayordomo = $stmt->get_result();
            $es_mayordomo_de = null;
            if ($rowMayordomo = $resMayordomo->fetch_assoc()) {
                $es_mayordomo_de = $rowMayordomo['territorio'];
            }
            $stmt->close();

            $response = [
                'status' => 'success',
                'info' => $info,
                'alcance' => $alcance,
                'acompanamiento' => $acompanamiento,
                'formacion' => $formacion,
                'es_enlace_de' => $es_enlace_de,
                'es_mayordomo_de' => $es_mayordomo_de
            ];
        }
        
           // 26. CREATE OBRERO FROM ALMA (NUEVO)
        elseif ($action === 'create_obrero_from_alma') {
            $cedula = $_POST['cedula'];
            $pin = $_POST['pin'] ?? '123456';
            $hacedor = isset($_POST['hacedor']) ? 1 : 0;
            $acompanante = isset($_POST['acompanante']) ? 1 : 0;
            $mentor = isset($_POST['mentor']) ? 1 : 0;

            if (empty($cedula)) throw new Exception("La cédula es requerida.");

            // Verificar si ya existe
            $stmt = $conn->prepare("SELECT cedula FROM OBREROS WHERE cedula = ?");
            $stmt->bind_param("s", $cedula);
            $stmt->execute();
            if ($stmt->get_result()->fetch_assoc()) {
                throw new Exception("Esta persona ya es un obrero.");
            }
            $stmt->close();

            // Crear
            $stmt_insert = $conn->prepare("INSERT INTO OBREROS 
                (cedula, pin, hacedor, acompanante, mentor, activo, territorio_id) 
                VALUES (?, ?, ?, ?, ?, 1, 18)");
            $stmt_insert->bind_param("ssiii", $cedula, $pin, $hacedor, $acompanante, $mentor);
            if ($stmt_insert->execute()) {
                $response = ['status' => 'success'];
            } else {
                throw new Exception("Error al crear el obrero: " . $stmt_insert->error);
            }
        }

        // 27. DESASIGNAR ALMA DE OBRERO (NUEVO)
        elseif ($action === 'unassign_alma_from_obrero') {
            $alma_id = $_POST['alma_id'];
            $stage = $_POST['stage']; // alcance, acompanamiento, formacion
            
            $table = '';
            $col = '';
            
            if ($stage === 'alcance') { $table = 'ETAPA_ALCANCE'; $col = 'cedula_hacedor'; }
            elseif ($stage === 'acompanamiento') { $table = 'ETAPA_ACOMPANAMIENTO'; $col = 'cedula_acompanante'; }
            elseif ($stage === 'formacion') { $table = 'ETAPA_FORMACION'; $col = 'cedula_mentor'; }
            
            if ($table) {
                $stmt = $conn->prepare("UPDATE $table SET $col = 0 WHERE alma_id = ?");
                $stmt->bind_param("i", $alma_id);
                if ($stmt->execute()) {
                    $response = ['status' => 'success'];
                } else {
                    throw new Exception($stmt->error);
                }
            } else {
                throw new Exception("Etapa no válida");
            }
        }

        // 28. CHECK INTEGRITY (NUEVO: Detectar incoherencias)
        elseif ($action === 'check_integrity') {
            $inconsistencies = 0;
            
            // (1. Omitido: No se verifican campos de enlaces en OBREROS porque no existen)
            // Se procede directamente con Usuarios vs Territorios

            // 2. Check Usuarios vs Territorios (territorio_id incorrecto en tabla USUARIOS)
            // Enlaces Alcance
            $sqlU1 = "SELECT COUNT(*) as count FROM TERRITORIOS t JOIN USUARIOS u ON t.enlace_alcance_id = u.id WHERE (u.territorio_id IS NULL OR u.territorio_id != t.id_territorio)";
            $inconsistencies += $conn->query($sqlU1)->fetch_assoc()['count'];
            
            // Enlaces Acompañamiento
            $sqlU2 = "SELECT COUNT(*) as count FROM TERRITORIOS t JOIN USUARIOS u ON t.enlace_acompanamiento_id = u.id WHERE (u.territorio_id IS NULL OR u.territorio_id != t.id_territorio)";
            $inconsistencies += $conn->query($sqlU2)->fetch_assoc()['count'];

            // Enlaces Formación
            $sqlU3 = "SELECT COUNT(*) as count FROM TERRITORIOS t JOIN USUARIOS u ON t.enlace_formacion_id = u.id WHERE (u.territorio_id IS NULL OR u.territorio_id != t.id_territorio)";
            $inconsistencies += $conn->query($sqlU3)->fetch_assoc()['count'];

            $response = ['status' => 'success', 'inconsistencies' => $inconsistencies];
        }

        // 29. FIX INTEGRITY (NUEVO: Reparar todo)
        elseif ($action === 'fix_integrity') {
            $res = $conn->query("SELECT id_territorio FROM TERRITORIOS");
            $count = 0;
            while($row = $res->fetch_assoc()) {
                synchronize_territory_data($conn, $row['id_territorio']);
                $count++;
            }
            $response = ['status' => 'success', 'message' => "Sincronización completada en $count territorios."];
        }

    } catch (Exception $e) {
        $response['message'] = $e->getMessage();
    }
    echo json_encode($response);
    exit;
}

$page_title = 'Gestión Unificada';
$back_link = 'dashboard.php';
require_once '../includes/sidebar.php';
?>

<link rel="stylesheet" href="assets/css/gestion.css">


<div class="container container--compact">
    <div class="page-header">
        <a href="<?php echo $back_link; ?>" class="btn-back">⬅</a>
        <div class="page-title-wrapper">
            <h1><?php echo mb_strtoupper($page_title); ?></h1>
            <p id="record-count" class="record-counter"></p>
        </div>
        <div class="header-actions">
            <div id="obreros-header-actions" class="status-filter-group" style="display: none;">
                <label for="chk-show-inactive">
                    <input type="checkbox" id="chk-show-inactive" class="custom-filter"> Mostrar Inactivos
                </label>
            </div>
            <button id="toggleFilterBtn" class="btn btn-secondary" title="Mostrar/Ocultar Filtros">🔍</button>
            <button id="header-add-btn" class="btn btn-primary" style="display: none;">+Nuevo</button>
        </div>
    </div>

    <div class="tabs">
        <div class="tab active" data-tab="territorios">TERRITORIOS <span id="badge-territorios" class="tab-badge">0</span></div>
        <div class="tab" data-tab="enlaces">ENLACES <span id="badge-enlaces" class="tab-badge">0</span></div>
        <div class="tab" data-tab="obreros">OBREROS <span id="badge-obreros" class="tab-badge">0</span></div>
        <div class="tab" data-tab="coordinaciones">COORDINACIONES <span id="badge-coordinaciones" class="tab-badge">0</span></div>
        <div class="tab" data-tab="usuarios">USUARIOS <span id="badge-usuarios" class="tab-badge">0</span></div>
        <div class="tab" data-tab="pastores">PASTORES <span id="badge-pastores" class="tab-badge">0</span></div>
    </div>

    <!-- TAB: TERRITORIOS -->
    <div id="tab-territorios" class="tab-content active">
        <div class="table-responsive-container">
            <table class="user-list-table">
                <thead>
                    <tr>
                        <th>Territorio</th>
                        <th>Coordinador Territorial</th>
                        <th>Enlace Alcance</th>
                        <th>Enlace Acomp.</th>
                        <th>Enlace Form.</th>
                        <th class="actions">Acciones</th>
                    </tr>
                    <tr class="filter-row">
                        <th>
                            <div class="header-filter-dropdown" id="dropdown-terr-territorios">
                                <div class="header-filter-trigger">Todos</div><div class="header-filter-options"></div><input type="hidden" id="filter-terr-territorios" value="">
                            </div>
                        </th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="territories-list"></tbody>
            </table>
        </div>
    </div>

    <!-- TAB: ENLACES -->
    <div id="tab-enlaces" class="tab-content">
        <div class="sub-tabs">
            <div class="sub-tab active" data-stage="alcance">Alcance <span id="badge-enlace-alcance" class="tab-badge">0</span></div>
            <div class="sub-tab" data-stage="acompanamiento">Acompañamiento <span id="badge-enlace-acompanamiento" class="tab-badge">0</span></div>
            <div class="sub-tab" data-stage="formacion">Formación <span id="badge-enlace-formacion" class="tab-badge">0</span></div>
        </div>
        <div id="enlaces-content-alcance" class="enlace-sub-content active"></div>
        <div id="enlaces-content-acompanamiento" class="enlace-sub-content" style="display:none;"></div>
        <div id="enlaces-content-formacion" class="enlace-sub-content" style="display:none;"></div>
    </div>

    <!-- TAB: OBREROS -->
    <div id="tab-obreros" class="tab-content">
        <div class="table-responsive-container">
            <table class="user-list-table">
                <thead>
                    <tr>
                        <th>Cédula</th>
                        <th>Nombre</th>
                        <th>Territorio</th>
                        <th>Activo</th>
                        <th>Hacedor</th>
                        <th>Acompañante</th>
                        <th>Mentor</th>
                        <th class="actions">Acciones</th>
                    </tr>
                    <tr class="filter-row">
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th>
                            <div class="header-filter-dropdown" id="dropdown-terr-obreros">
                                <div class="header-filter-trigger">Todos</div><div class="header-filter-options"></div><input type="hidden" id="filter-terr-obreros" value="">
                            </div>
                        </th>
                        <th>
                            <div class="header-filter-dropdown">
                                <div class="header-filter-trigger">Todos</div>
                                <div class="header-filter-options">
                                    <div class="header-filter-option" data-value="">Todos</div>
                                    <div class="header-filter-option" data-value="Activo">Activo</div>
                                    <div class="header-filter-option" data-value="No Activo">No Activo</div>
                                </div>
                                <input type="hidden" value="">
                            </div>
                        </th>
                        <th>
                            <div class="header-filter-dropdown">
                                <div class="header-filter-trigger">Todos</div>
                                <div class="header-filter-options">
                                    <div class="header-filter-option" data-value="">Todos</div>
                                    <div class="header-filter-option" data-value="Hacedor">Hacedor</div>
                                    <div class="header-filter-option" data-value="No Hacedor">No Hacedor</div>
                                </div>
                                <input type="hidden" value="">
                            </div>
                        </th>
                        <th>
                            <div class="header-filter-dropdown">
                                <div class="header-filter-trigger">Todos</div>
                                <div class="header-filter-options">
                                    <div class="header-filter-option" data-value="">Todos</div>
                                    <div class="header-filter-option" data-value="Acompañante">Acompañante</div>
                                    <div class="header-filter-option" data-value="No Acompañante">No Acompañante</div>
                                </div>
                                <input type="hidden" value="">
                            </div>
                        </th>
                        <th>
                            <div class="header-filter-dropdown">
                                <div class="header-filter-trigger">Todos</div>
                                <div class="header-filter-options">
                                    <div class="header-filter-option" data-value="">Todos</div>
                                    <div class="header-filter-option" data-value="Mentor">Mentor</div>
                                    <div class="header-filter-option" data-value="No Mentor">No Mentor</div>
                                </div>
                                <input type="hidden" value="">
                            </div>
                        </th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="obreros-list"></tbody>
            </table>
        </div>
    </div>

    <!-- TAB: COORDINACIONES -->
    <div id="tab-coordinaciones" class="tab-content">
        <div class="table-responsive-container">
            <table class="user-list-table">
                <thead>
                    <tr>
                        <th>Cédula</th>
                        <th>Nombre</th>
                        <th>Usuario</th>
                        <th>Rol</th>
                        <th class="actions">Acciones</th>
                    </tr>
                    <tr class="filter-row">
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="coordinators-list"></tbody>
            </table>
        </div>
    </div>

    <!-- TAB: USUARIOS -->
    <div id="tab-usuarios" class="tab-content">
        <div class="table-responsive-container">
            <table class="user-list-table">
                <thead>
                    <tr>
                        <th>Cédula</th>
                        <th>Nombre Real</th>
                        <th>Usuario</th>
                        <th>Territorio</th>
                        <th>Rol 1</th>
                        <th>Rol 2</th>
                        <th>Rol 3</th>
                        <th class="actions">Acciones</th>
                    </tr>
                    <tr class="filter-row">
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th>
                            <div class="header-filter-dropdown" id="dropdown-terr-usuarios">
                                <div class="header-filter-trigger">Todos</div><div class="header-filter-options"></div><input type="hidden" id="filter-terr-usuarios" value="">
                            </div>
                        </th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="users-list"></tbody>
            </table>
        </div>
    </div>

    <!-- TAB: PASTORES -->
    <div id="tab-pastores" class="tab-content">
        <div class="table-responsive-container">
            <table class="user-list-table">
                <thead>
                    <tr>
                        <th>Cédula</th>
                        <th>Nombre</th>
                        <th>Usuario</th>
                        <th>Rol</th>
                        <th class="actions">Acciones</th>
                    </tr>
                    <tr class="filter-row">
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th><input type="text" onkeyup="filterTable(this)"></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="pastores-list"></tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL: TERRITORIO -->
<div id="modal-territory" class="modal-overlay">
    <div class="modal-content" style="max-width: 600px; height: auto;">
        <div class="modal-header">
            <h2 id="territory-modal-title">Nuevo Territorio</h2>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal-territory')">&times;</button>
        </div>
        
        <!-- BARRA DE PROGRESO DEL WIZARD -->
        <div class="wizard-steps">
            <div class="wizard-progress-bar" id="wizard-progress"></div>
            <div class="wizard-step active" data-step="1" onclick="goToStep(1)">1<span class="wizard-step-label">Datos</span></div>
            <div class="wizard-step" data-step="2" onclick="goToStep(2)">2<span class="wizard-step-label">Mayordomo</span></div>
            <div class="wizard-step" data-step="3" onclick="goToStep(3)">3<span class="wizard-step-label">Alcance</span></div>
            <div class="wizard-step" data-step="4" onclick="goToStep(4)">4<span class="wizard-step-label">Acomp.</span></div>
            <div class="wizard-step" data-step="5" onclick="goToStep(5)">5<span class="wizard-step-label">Formación</span></div>
            <div class="wizard-step" data-step="6" onclick="goToStep(6)">6<span class="wizard-step-label">Resumen</span></div>
        </div>

        <form id="form-territory" class="modal-form-vertical">
            <div class="modal-body" style="overflow-y: visible; min-height: 250px;">
                <input type="hidden" id="terr-id" name="id">
                
                <!-- PASO 1: DATOS BÁSICOS -->
                <div class="wizard-panel active" data-step="1">
                    <h3>Paso 1: Información Básica</h3>
                    <p>Introduce el nombre y la ubicación de referencia del nuevo territorio de la red.</p>
                    <div class="form-group">
                        <label>Nombre del Territorio <span style="color:red;">*</span></label>
                        <input type="text" class="form-control" name="territorio" id="terr-name" required placeholder="Ej: Territorio Central">
                    </div>
                    <div class="form-group">
                        <label>Ubicación / Zona</label>
                        <input type="text" class="form-control" name="ubicacion" id="terr-location" placeholder="Ej: Sector Las Acacias, Calle 4">
                    </div>
                </div>

                <!-- PASO 2: MAYORDOMO (COORDINADOR TERRITORIAL) -->
                <div class="wizard-panel" data-step="2">
                    <h3>Paso 2: Coordinador Territorial (Mayordomo)</h3>
                    <p>Selecciona la persona encargada de la mayordomía de este territorio.</p>
                    <div class="form-group" style="position: relative;">
                        <label>Coordinador Territorial (Mayordomo)</label>
                        <input type="text" class="form-control search-input" id="search-mayordomo" placeholder="Buscar por nombre, apellido o cédula..." autocomplete="off">
                        <input type="hidden" name="mayordomo_id" id="val-mayordomo">
                        <div class="autocomplete-results" id="res-mayordomo"></div>
                    </div>
                </div>

                <!-- PASO 3: ENLACE ALCANCE -->
                <div class="wizard-panel" data-step="3">
                    <h3>Paso 3: Enlace de Alcance</h3>
                    <p>Asigna un enlace de usuario para coordinar la etapa de Alcance en este territorio.</p>
                    <div class="form-group" style="position: relative;">
                        <label>Enlace Alcance</label>
                        <input type="text" class="form-control search-input" id="search-enlace-alc" placeholder="Buscar por nombre, apellido o cédula..." autocomplete="off">
                        <input type="hidden" name="enlace_alcance_id" id="val-enlace-alc">
                        <div class="autocomplete-results" id="res-enlace-alc"></div>
                    </div>
                </div>

                <!-- PASO 4: ENLACE ACOMPAÑAMIENTO -->
                <div class="wizard-panel" data-step="4">
                    <h3>Paso 4: Enlace de Acompañamiento</h3>
                    <p>Asigna un enlace de usuario para coordinar la etapa de Acompañamiento en este territorio.</p>
                    <div class="form-group" style="position: relative;">
                        <label>Enlace Acompañamiento</label>
                        <input type="text" class="form-control search-input" id="search-enlace-aco" placeholder="Buscar por nombre, apellido o cédula..." autocomplete="off">
                        <input type="hidden" name="enlace_acompanamiento_id" id="val-enlace-aco">
                        <div class="autocomplete-results" id="res-enlace-aco"></div>
                    </div>
                </div>

                <!-- PASO 5: ENLACE FORMACIÓN -->
                <div class="wizard-panel" data-step="5">
                    <h3>Paso 5: Enlace de Formación</h3>
                    <p>Asigna un enlace de usuario para coordinar la etapa de Formación en este territorio.</p>
                    <div class="form-group" style="position: relative;">
                        <label>Enlace Formación</label>
                        <input type="text" class="form-control search-input" id="search-enlace-for" placeholder="Buscar por nombre, apellido o cédula..." autocomplete="off">
                        <input type="hidden" name="enlace_formacion_id" id="val-enlace-for">
                        <div class="autocomplete-results" id="res-enlace-for"></div>
                    </div>
                </div>

                <!-- PASO 6: RESUMEN Y CONFIRMAR -->
                <div class="wizard-panel" data-step="6">
                    <h3>Paso 6: Resumen del Territorio</h3>
                    <p>Por favor, revisa que toda la información ingresada sea correcta antes de guardar.</p>
                    <div class="summary-box">
                        <div class="summary-row">
                            <span class="summary-label">Territorio:</span>
                            <span class="summary-value" id="summary-name">-</span>
                        </div>
                        <div class="summary-row">
                            <span class="summary-label">Ubicación:</span>
                            <span class="summary-value" id="summary-location">-</span>
                        </div>
                        <div class="summary-row">
                            <span class="summary-label">Mayordomo:</span>
                            <span class="summary-value" id="summary-mayordomo">-</span>
                        </div>
                        <div class="summary-row">
                            <span class="summary-label">Enlace Alcance:</span>
                            <span class="summary-value" id="summary-enlace-alc">-</span>
                        </div>
                        <div class="summary-row">
                            <span class="summary-label">Enlace Acompañamiento:</span>
                            <span class="summary-value" id="summary-enlace-aco">-</span>
                        </div>
                        <div class="summary-row">
                            <span class="summary-label">Enlace Formación:</span>
                            <span class="summary-value" id="summary-enlace-for">-</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer" style="padding-top: 15px;">
                <div class="wizard-nav-btns">
                    <button type="button" class="btn btn-secondary" style="margin: 0;" onclick="closeModal('modal-territory')">Cancelar</button>
                    <div>
                        <button type="button" class="btn btn-secondary" id="wizard-btn-prev" onclick="prevStep()">← Atrás</button>
                        <button type="button" class="btn btn-primary" id="wizard-btn-next" onclick="nextStep()">Siguiente →</button>
                        <button type="submit" class="btn btn-success" id="wizard-btn-submit" style="display: none;">Guardar Territorio ✓</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: GESTIÓN ENLACE (DRAG & DROP) -->
<div id="modal-enlace-manage" class="modal-overlay">
    <div class="modal-content" style="max-width: 900px;">
        <div class="modal-header">
            <div style="display:flex; align-items:center; gap:15px;">
                <h2 id="enlace-manage-title">Gestionar Enlace</h2>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal-enlace-manage')">&times;</button>
        </div>
        <div class="modal-body">
        
        <!-- Formulario de Edición de Enlace -->
        <form id="form-manage-enlace-details" class="modal-horizontal-form">
            <div class="form-group" style="flex: 2; position: relative; margin-bottom: 0;">
                <label style="font-size: 0.8rem;">Persona</label>
                <input type="text" class="form-control search-input" id="manage-enlace-search" placeholder="Buscar..." style="padding: 8px; font-size: 0.9rem;">
                <input type="hidden" id="manage-enlace-cedula" name="cedula">
                <div class="autocomplete-results" id="res-manage-enlace"></div>
            </div>
            <div class="form-group" style="flex: 1.5; margin-bottom: 0;">
                <label style="font-size: 0.8rem;">Rol</label>
                <select class="form-control" id="manage-enlace-role-select" name="rol" style="padding: 8px; font-size: 0.9rem;"></select>
            </div>
            <div class="form-group" style="flex: 1.5; margin-bottom: 0;">
                <label style="font-size: 0.8rem;">Territorio</label>
                <select class="form-control" id="manage-enlace-territory-select" name="territorio_id" style="padding: 8px; font-size: 0.9rem;"></select>
            </div>
            <button type="submit" class="btn btn-primary" style="margin:0; padding: 8px 15px; font-size: 0.85rem;">Guardar</button>
        </form>

        <div class="split-container">
            <div class="split-pane">
                <h3>Asignados</h3>
                <div class="draggable-list" id="list-assigned" ondrop="drop(event, 'assigned')" ondragover="allowDrop(event)"></div>
            </div>
            <div class="split-pane">
                <h3>Sin Asignar</h3>
                <div class="draggable-list" id="list-unassigned" ondrop="drop(event, 'unassigned')" ondragover="allowDrop(event)"></div>
            </div>
        </div>
        <input type="hidden" id="manage-enlace-id">
        <input type="hidden" id="manage-enlace-stage">
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-enlace-manage')">Cerrar</button>
            <button type="button" class="btn btn-primary" onclick="saveEnlaceObreros()">Actualizar</button>
        </div>
    </div>
</div>

<!-- MODAL: GESTIÓN OBRERO (DRAG & DROP) -->
<div id="modal-obrero-manage" class="modal-overlay">
    <div class="modal-content" style="max-width: 900px;">
        <div class="modal-header">
            <div style="display:flex; align-items:center; gap:15px;">
                <h2 id="obrero-manage-title">Gestionar Obrero</h2>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal-obrero-manage')">&times;</button>
        </div>
        <div class="modal-body">
        
        <!-- Formulario de Información (Read Only) -->
        <div class="modal-horizontal-form">
            <div class="form-group" style="flex: 2; margin-bottom: 0;">
                <label style="font-size: 0.8rem;">Coordinador Territorial</label>
                <input type="text" class="form-control" id="manage-obrero-mayordomo" readonly style="padding: 8px; font-size: 0.9rem; background-color: #e9ecef;">
            </div>
            <div class="form-group" style="flex: 1.5; margin-bottom: 0;">
                <label style="font-size: 0.8rem;">Rol</label>
                <input type="text" class="form-control" value="Mayordomo" readonly style="padding: 8px; font-size: 0.9rem; background-color: #e9ecef;">
            </div>
            <div class="form-group" style="flex: 1.5; margin-bottom: 0;">
                <label style="font-size: 0.8rem;">Territorio</label>
                <input type="text" class="form-control" id="manage-obrero-territorio" readonly style="padding: 8px; font-size: 0.9rem; background-color: #e9ecef;">
            </div>
        </div>

        <div class="split-container">
            <div class="split-pane">
                <h3>Asignados</h3>
                <div class="draggable-list" id="list-obrero-assigned" ondrop="dropObrero(event, 'assigned')" ondragover="allowDrop(event)"></div>
            </div>
            <div class="split-pane">
                <h3>Sin Asignar</h3>
                <div class="draggable-list" id="list-obrero-unassigned" ondrop="dropObrero(event, 'unassigned')" ondragover="allowDrop(event)"></div>
            </div>
        </div>
        <input type="hidden" id="manage-obrero-territorio-id">
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-obrero-manage')">Cerrar</button>
            <button type="button" class="btn btn-primary" onclick="saveTerritoryObreros()">Actualizar</button>
        </div>
    </div>
</div>

<!-- MODAL: EDICIÓN COMPLETA OBRERO (SPLIT) -->
<div id="modal-edit-obrero-full" class="modal-overlay">
    <div class="modal-content" style="max-width: 900px;">
        <div class="modal-header">
            <h2 id="obrero-full-title">Editar Obrero</h2>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal-edit-obrero-full')">&times;</button>
        </div>
        <div class="modal-body">
            <div class="modal-split-body">
                <!-- IZQUIERDA: DATOS OBRERO -->
                <div class="modal-split-left">
                    <form id="form-edit-obrero-data">
                        <input type="hidden" id="edit-obrero-cedula-full" name="cedula">
                        
                        <div class="info-row"><span class="info-label">Nombre Completo</span><span class="info-value" id="info-obrero-nombre"></span></div>
                        <div class="info-row"><span class="info-label">Sexo</span><span class="info-value" id="info-obrero-sexo"></span></div>
                        <div class="info-row"><span class="info-label">Teléfono</span><span class="info-value" id="info-obrero-telefono"></span></div>
                        <div class="info-row"><span class="info-label">Sector</span><span class="info-value" id="info-obrero-sector"></span></div>
                        <div class="form-group">
                            <label>PIN</label>
                            <input type="text" class="form-control" name="pin" id="edit-obrero-pin">
                        </div>
                        <div class="form-group">
                            <label>Territorio</label>
                            <select class="form-control" name="territorio_id" id="edit-obrero-territorio"></select>
                        </div>
                        <div style="text-align: center; margin-top: 20px;"><button type="submit" class="btn btn-primary">Guardar Cambios</button></div>
                    </form>
                </div>
                
                <!-- DERECHA: LISTAS DE ALMAS -->
                <div class="modal-split-right">
                    <div class="obrero-tabs">
                        <div class="obrero-tab active" id="tab-btn-alcance" onclick="switchObreroTab('alcance')">Alcance</div>
                        <div class="obrero-tab" id="tab-btn-acompanamiento" onclick="switchObreroTab('acompanamiento')">Acompañamiento</div>
                        <div class="obrero-tab" id="tab-btn-formacion" onclick="switchObreroTab('formacion')">Formación</div>
                    </div>
                    <div id="obrero-tab-alcance" class="obrero-list-container active"></div>
                    <div id="obrero-tab-acompanamiento" class="obrero-list-container" style="display:none;"></div>
                    <div id="obrero-tab-formacion" class="obrero-list-container" style="display:none;"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: CREAR/EDITAR USUARIO -->
<div id="modal-create-user" class="modal-overlay" style="z-index: 1100;">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="user-modal-title">Crear Usuario</h2>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal-create-user')">&times;</button>
        </div>
        <form id="form-create-user" style="display: flex; flex-direction: column; height: 100%;">
            <div class="modal-body">
            <p style="margin-bottom: 15px; color: #666;" id="user-modal-desc">Cree o edite el usuario asociado a una persona.</p>
            <input type="hidden" id="editing-obrero-cedula" name="editing_obrero_cedula">
            <input type="hidden" name="cedula" id="new-user-cedula">
            <div class="form-group">
                <label>Persona (Buscar)</label>
                <input type="text" class="form-control search-input" id="search-user-person" placeholder="Buscar persona..." autocomplete="off">
                <div class="autocomplete-results" id="res-user-person"></div>
            </div>
            
            <div class="form-row" id="user-fields-row">
                <div class="form-group">
                    <label>Nombre de Usuario</label>
                    <input type="text" class="form-control" name="nombre_usuario" id="input-username-search" autocomplete="off" required>
                    <div class="autocomplete-results" id="res-username-search"></div>
                    <small id="recycle-warning" style="color: #d9534f; display: none; font-weight: bold; margin-top: 5px;"></small>
                </div>
                <div class="form-group">
                    <label>PIN (Clave)</label>
                    <input type="text" class="form-control" name="pin" value="123456" required>
                </div>
            </div>
            <div class="form-group" id="role-field-group">
                <label>Rol (Solo lectura en creación automática)</label>
                <input type="text" class="form-control" name="rol" id="new-user-role" readonly>
                <!-- Optional: Allow changing role if editing generic user -->
                <select class="form-control" id="edit-user-role-select" style="display:none; margin-top:5px;">
                    <option value="Admin">Admin</option>
                    <option value="Pastor">Pastor</option>
                    <option value="Coordinador de Auditoría">Coordinador de Auditoría</option>
                    <option value="Toma de Datos">Toma de Datos</option>
                    <option value="Usuario">Usuario</option>
                </select>
                <select class="form-control" id="edit-enlace-role-select" style="display:none; margin-top:5px;">
                    <option value="Enlace Alcance">Enlace Alcance</option>
                    <option value="Enlace Acompañamiento">Enlace Acompañamiento</option>
                    <option value="Enlace Formación">Enlace Formación</option>
                </select>
            </div>
            
            <!-- (NUEVO) Selector de Territorio -->
            <div class="form-group">
                <label>Territorio (Opcional)</label>
                <select class="form-control" name="territorio_id" id="new-user-territory">
                    <option value="">Sin Territorio</option>
                    <!-- Se llenará dinámicamente -->
                </select>
            </div>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-create-user')">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="btn-save-user">Crear Usuario</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: COORDINADOR -->
<div id="modal-coordinator" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Coordinador</h2>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal-coordinator')">&times;</button>
        </div>
        <div class="modal-body">
        <form id="form-coordinator" style="display: flex; flex-direction: column; height: 100%;">
            <div class="form-group">
                <label>Buscar Persona</label>
                <input type="text" class="form-control search-input" id="search-coord" placeholder="Buscar..." autocomplete="off">
                <input type="hidden" id="val-coord-cedula">
                <div class="autocomplete-results" id="res-coord"></div>
            </div>
            <div class="form-group">
                <label>Rol de Coordinación</label>
                <select class="form-control" id="coord-role">
                    <option value="Coordinador de Alcance">Coordinación Alcance</option>
                    <option value="Coordinador de Acompañamiento">Coordinación Acompañamiento</option>
                    <option value="Coordinador de Formación">Coordinación Formación</option>
                    <option value="Coordinador de Evangelismo">Coordinación Evangelismo</option>
                    <option value="Coordinador Toma de Datos">Coordinación Toma de Datos</option>
                    <option value="Coordinador de Encuentro">Coordinación Encuentro</option>
                    <option value="Coordinador de Enlace">Coordinación Enlace</option>
                    <option value="Coordinador Reforma">Coordinación de Reforma</option>
                    <option value="Coordinador Reforma Kids">Coordinación Reforma Kids</option>
                </select>
            </div>
        </form>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-coordinator')">Cancelar</button>
            <button type="button" class="btn btn-primary" onclick="processCoordinator()">Asignar</button>
        </div>
    </div>
</div>

<!-- MODAL: PASTOR -->
<div id="modal-pastor" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Pastor</h2>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal-pastor')">&times;</button>
        </div>
        <div class="modal-body">
        <form id="form-pastor" style="display: flex; flex-direction: column; height: 100%;">
            <div class="form-group">
                <label>Buscar Persona</label>
                <input type="text" class="form-control search-input" id="search-pastor" placeholder="Buscar..." autocomplete="off">
                <input type="hidden" id="val-pastor-cedula">
                <div class="autocomplete-results" id="res-pastor"></div>
            </div>
            <div class="form-group">
                <label>Rol</label>
                <select class="form-control" id="pastor-role">
                    <option value="Pastor">Pastor</option>
                    <option value="Pastora">Pastora</option>
                </select>
            </div>
        </form>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-pastor')">Cancelar</button>
            <button type="button" class="btn btn-primary" onclick="processPastor()">Asignar</button>
        </div>
    </div>
</div>

<!-- MODAL: CREATE OBRERO -->
<div id="modal-create-obrero" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="create-obrero-modal-title">Crear Obrero desde Alma</h2>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal-create-obrero')">&times;</button>
        </div>
        <form id="form-create-obrero" style="display: flex; flex-direction: column; height: 100%;">
            <div class="modal-body">
                <div class="form-group">
                    <label>Buscar Persona</label>
                    <input type="text" class="form-control search-input" id="search-obrero-alma" placeholder="Buscar por nombre, apellido o cédula..." autocomplete="off">
                    <input type="hidden" id="val-obrero-cedula" name="cedula">
                    <div class="autocomplete-results" id="res-obrero-alma"></div>
                </div>
                <div class="form-group">
                    <label>PIN (Clave)</label>
                    <input type="text" class="form-control" name="pin" id="new-obrero-pin" value="123456" required>
                </div>
                <div class="form-group">
                    <label>Roles Iniciales</label>
                    <div class="form-check-group">
                        <label><input type="checkbox" name="hacedor" value="1" checked> Hacedor</label>
                        <label><input type="checkbox" name="acompanante" value="1" checked> Acompañante</label>
                        <label><input type="checkbox" name="mentor" value="1" checked> Mentor</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-create-obrero')">Cancelar</button>
                <button type="submit" class="btn btn-primary">Crear Obrero</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: MIGRAR ALMAS POR CAMBIO DE TERRITORIO -->
<div id="modal-migrate-almas-on-territory-change" class="modal-overlay" style="z-index: 1200;">
    <div class="modal-content" style="max-width: 600px; font-size: 13px;">
        <div class="modal-header">
            <h2 style="font-size: 1.25rem;">Reubicación de Almas</h2>
            <button type="button" class="modal-close-btn" onclick="closeModal('modal-migrate-almas-on-territory-change')">&times;</button>
        </div>
        <div class="modal-body">
            <p style="margin-bottom: 15px; color: #555; font-size: 12.5px; line-height: 1.4;">El obrero tiene discípulos asignados en este territorio. Selecciona cuáles se mudarán con él al nuevo territorio y cuáles se quedarán en el territorio anterior bajo la tutela de su Mayordomo.</p>
            
            <div class="obrero-tabs" style="margin-bottom: 10px; font-size: 12px;">
                <div class="obrero-tab active" id="mig-tab-btn-alcance" onclick="switchMigrateTab('alcance')">Alcance (0)</div>
                <div class="obrero-tab" id="mig-tab-btn-acompanamiento" onclick="switchMigrateTab('acompanamiento')">Acompañamiento (0)</div>
                <div class="obrero-tab" id="mig-tab-btn-formacion" onclick="switchMigrateTab('formacion')">Formación (0)</div>
            </div>
            
            <div id="mig-tab-alcance" class="obrero-list-container active" style="max-height: 250px; overflow-y: auto;"></div>
            <div id="mig-tab-acompanamiento" class="obrero-list-container" style="display:none; max-height: 250px; overflow-y: auto;"></div>
            <div id="mig-tab-formacion" class="obrero-list-container" style="display:none; max-height: 250px; overflow-y: auto;"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('modal-migrate-almas-on-territory-change')">Cancelar</button>
            <button type="button" class="btn btn-primary" onclick="confirmObreroTerritoryChange()">Confirmar Cambio</button>
        </div>
    </div>
</div>

<div id="confirmModal" class="modal-overlay">
    <div class="modal-content-confirm">
        <h3>Confirmación</h3>
        <p id="confirmMessage"></p>
        <div class="modal-buttons-confirm">
            <button class="btn-modal btn-modal-cancel" onclick="closeConfirmModal()">Cancelar</button>
            <button class="btn-modal btn-modal-confirm" id="confirmActionBtn">Confirmar</button>
        </div>
    </div>
</div>

<!-- MODAL: INTEGRITY CHECK (NUEVO) -->
<div id="modal-integrity" class="modal-overlay">
    <div class="modal-content-confirm">
        <h3>⚠️ Incoherencias Detectadas</h3>
        <p>El sistema ha detectado <span id="integrity-count" style="font-weight:bold; color:#dc3545;">0</span> registros desincronizados entre Territorios, Enlaces y Obreros.</p>
        <p>¿Deseas ejecutar una sincronización automática para corregirlo?</p>
        <div class="modal-buttons-confirm">
            <button class="btn-modal btn-modal-cancel" onclick="closeModal('modal-integrity')">Ignorar</button>
            <button class="btn-modal btn-modal-confirm" id="btn-fix-integrity">Sincronizar Ahora</button>
        </div>
    </div>
</div>

<div id="toast-container" class="toast-container"></div>
<script src="assets/scripts/gestion.js?v=<?php echo time(); ?>"></script>