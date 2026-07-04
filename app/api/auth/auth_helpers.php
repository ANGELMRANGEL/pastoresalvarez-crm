<?php
/**
 * /app/api/auth_helpers.php
 * Helpers para la lógica de autenticación e Identidad (Impersonation).
 */

/**
 * Determina si un usuario debe "usurpar" (impersonate) la vista de otro rol.
 * Ej: Un Enlace Reforma ve la interfaz como un Coordinador para su zona.
 */
function getImpersonationData($conn, $user_id, $user_roles) {
    if (!function_exists('execute_query')) {
        require_once __DIR__ . '/../../../includes/db_connection.php';
    }

    $impersonation_data = [
        'impersonate_view' => null,
        'impersonate_coord_id' => null,
        'impersonate_etapa' => null,
        'impersonate_filter' => null,
    ];

    if (!$user_id || empty($user_roles)) {
        return $impersonation_data;
    }

    // --- 1. Check for Coordinador Reforma (Prioridad Alta) ---
    foreach($user_roles as $role) {
        if ($role && strpos($role, 'Coordinador Reforma') !== false) {
            $impersonation_data['impersonate_view'] = 'reforma_root';
            $impersonation_data['impersonate_coord_id'] = (int)$user_id;
            $impersonation_data['impersonate_filter'] = (strpos($role, 'Kids') !== false) ? 'Reforma Kids' : 'Reforma';
            return $impersonation_data;
        }
    }

    $is_enlace = false;
    $etapa = null;
    foreach($user_roles as $role) {
        if ($role && strpos($role, 'Enlace') === 0) {
            $is_enlace = true;
            if (strpos($role, 'Alcance') !== false) $etapa = 'alcance';
            elseif (strpos($role, 'Acompañamiento') !== false) $etapa = 'acompanamiento';
            elseif (strpos($role, 'Formación') !== false) $etapa = 'formacion';
            break;
        }
    }

    if ($is_enlace && $etapa) {
        $enlace_col = "enlace_{$etapa}_id";
        $stmt_terr = execute_query($conn, "SELECT id_territorio FROM TERRITORIOS WHERE {$enlace_col} = ?", [$user_id]);
        $res_terr = $stmt_terr->get_result();
        $row_terr = $res_terr->fetch_row();
        $territorio_id = $row_terr ? $row_terr[0] : null;

        if ($territorio_id == 1 || $territorio_id == 8) {
            $coord_col = "coordinador_{$etapa}_id";
            
            // Buscar coordinador vía obreros asignados
            $stmt_coord = execute_query($conn, "SELECT {$coord_col} FROM OBREROS WHERE enlace_{$etapa}_id = ? AND {$coord_col} IS NOT NULL AND {$coord_col} != 0 LIMIT 1", [$user_id]);
            $res_coord = $stmt_coord->get_result();
            $row_coord = $res_coord->fetch_row();
            $coord_id = $row_coord ? $row_coord[0] : null;

            // Fallback: Coordinador global de esa etapa
            if (!$coord_id) {
                $coord_role_name = 'Coordinador de ' . ucfirst($etapa);
                if ($etapa === 'acompanamiento') {
                    $coord_role_name = 'Coordinador de Acompañamiento';
                }
                
                $stmt_global_coord = execute_query($conn, "SELECT id FROM USUARIOS WHERE rol = ? OR rol_secundario = ? OR rol_terciario = ? LIMIT 1", [$coord_role_name, $coord_role_name, $coord_role_name]);
                $res_global = $stmt_global_coord->get_result();
                $row_global = $res_global->fetch_row();
                $coord_id = $row_global ? $row_global[0] : null;
            }

            if ($coord_id) {
                $impersonation_data['impersonate_view'] = 'coordinador';
                $impersonation_data['impersonate_coord_id'] = (int)$coord_id;
                $impersonation_data['impersonate_etapa'] = $etapa;
                $impersonation_data['impersonate_filter'] = ($territorio_id == 8) ? 'Reforma Kids' : 'Reforma';
            }
        }
    }
    return $impersonation_data;
}
