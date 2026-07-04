<?php
/**
 * Archivo de conexión a la base de datos.
 */

$servername = getenv('DB_HOST') ?: "localhost";
$username = getenv('DB_USER') ?: "xmylirlopk_sv";
$password = getenv('DB_PASS') ?: "Jesucristo8812$$$";
$dbname = getenv('DB_NAME') ?: "xmylirlopk_sv";

// Determinar si es un entorno local (Desarrollo)
$is_local = (
    strpos($_SERVER['HTTP_HOST'] ?? '', '.test') !== false ||
    $servername === 'localhost' ||
    $servername === '127.0.0.1' ||
    php_sapi_name() === 'cli'
);

// --- SELECCIÓN INTELIGENTE DE HOST ---
// En producción usamos 'p:' (Persistencia) para que la App vuele.
// En local usamos conexión estándar para evitar el error 'Packets out of order' de MySQL 8.
$prefix = $is_local ? "" : "p:";
$final_host = $prefix . $servername;

// Ajuste para CLI
if (php_sapi_name() === 'cli' && $servername === 'localhost')
    $final_host = "127.0.0.1";

// Inicializar MySQLi con opciones de compatibilidad para MySQL 8
$conn = mysqli_init();
if (!$conn) {
    die('Falló mysqli_init');
}

// Opción para mitigar el error "Error while receiving public key" en MySQL 8
// Intentamos forzar la conexión sin SSL si hay problemas con la llave pública en local
if ($is_local) {
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 2);
}

// Realizar la conexión
if (!$conn->real_connect($final_host, $username, $password, $dbname)) {
    die("Falló la conexión: " . $conn->connect_error);
}

// Establecer el charset a utf8mb4 para soportar caracteres especiales
$conn->set_charset("utf8mb4");

// Suavizar el modo estricto para permitir fechas '0000-00-00' comunes en la BD legada
// Esto evita el error "Incorrect DATE value" en entornos locales modernos
$conn->query("SET SESSION sql_mode = (SELECT REPLACE(REPLACE(REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''), 'NO_ZERO_IN_DATE', ''), 'NO_ZERO_DATE', ''))");

// Habilitar excepciones para los errores de MySQLi. Esta es la forma moderna y robusta de manejar errores.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/**
 * Función auxiliar para emular la facilidad de PDO con MySQLi usando sentencias preparadas.
 */
if (!function_exists('execute_query')) {
    function execute_query($conn, $sql, $params = [])
    {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Error al preparar la consulta: " . $conn->error);
        }
        if (!empty($params)) {
            $types = '';
            foreach ($params as $param) {
                if (is_int($param))
                    $types .= 'i';
                elseif (is_float($param))
                    $types .= 'd';
                else
                    $types .= 's';
            }
            $stmt->bind_param($types, ...$params);
        }
        if (!$stmt->execute()) {
            throw new Exception("Error al ejecutar la consulta: " . $stmt->error);
        }
        return $stmt;
    }
}

/**
 * Sincroniza el territorio_id de una etapa específica basado en el obrero asignado
 * o en el territorio propio si el alma es un obrero.
 */
if (!function_exists('sync_stage_territorio')) {
    function sync_stage_territorio($conn, $table, $id_or_alma_id, $is_alma_id = false) {
        $table = strtoupper(trim($table));
        $allowed_tables = ['ETAPA_ALCANCE', 'ETAPA_ACOMPANAMIENTO', 'ETAPA_FORMACION'];
        if (!in_array($table, $allowed_tables)) {
            error_log("sync_stage_territorio: Tabla no permitida '{$table}'");
            return false;
        }

        $obrero_cols = [
            'ETAPA_ALCANCE'        => 'cedula_hacedor',
            'ETAPA_ACOMPANAMIENTO' => 'cedula_acompanante',
            'ETAPA_FORMACION'      => 'cedula_mentor'
        ];
        $obrero_col = $obrero_cols[$table];

        $where_clause = $is_alma_id ? "t.alma_id = ?" : "t.id = ?";

        // PRIORIDAD: 1) territorio del obrero ASIGNADO (hacedor/acompañante/mentor)
        //            2) fallback: territorio propio del alma (si ella misma es obrera)
        $sql = "
            UPDATE `$table` t
            JOIN ALMAS a ON t.alma_id = a.alma_id
            LEFT JOIN OBREROS assigned_o ON t.`$obrero_col` = assigned_o.cedula
            LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
            SET t.territorio_id = COALESCE(assigned_o.territorio_id, self_o.territorio_id, 18)
            WHERE $where_clause
        ";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log("sync_stage_territorio: Error preparando SQL para {$table}: " . $conn->error);
            return false;
        }
        $id_val = (int)$id_or_alma_id;
        $stmt->bind_param("i", $id_val);
        $success = $stmt->execute();
        if (!$success) {
            error_log("sync_stage_territorio: Error ejecutando UPDATE en {$table} (id={$id_val}): " . $stmt->error);
        }
        $stmt->close();
        return $success;
    }
}

/**
 * Registra un manejador de apagado de PHP para sincronizar automáticamente 
 * el territorio_id en peticiones de escritura (POST) o ejecuciones en CLI (Crons).
 */
register_shutdown_function(function() {
    if ((($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' || php_sapi_name() === 'cli')) {
        $servername = getenv('DB_HOST') ?: "localhost";
        $username = getenv('DB_USER') ?: "xmylirlopk_sv";
        $password = getenv('DB_PASS') ?: "Jesucristo8812$$$";
        $dbname = getenv('DB_NAME') ?: "xmylirlopk_sv";
        
        $is_local = (
            strpos($_SERVER['HTTP_HOST'] ?? '', '.test') !== false ||
            $servername === 'localhost' ||
            $servername === '127.0.0.1' ||
            php_sapi_name() === 'cli'
        );
        
        $socket = ($is_local && $servername === 'localhost') ? '/Applications/MAMP/tmp/mysql/mysql.sock' : null;
        $host = ($is_local && php_sapi_name() === 'cli' && $servername === 'localhost') ? '127.0.0.1' : $servername;
        
        try {
            $c = new mysqli($host, $username, $password, $dbname, null, $socket);
            if (!$c->connect_error) {
                $c->set_charset("utf8mb4");
                $c->query("SET SESSION sql_mode = (SELECT REPLACE(REPLACE(REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''), 'NO_ZERO_IN_DATE', ''), 'NO_ZERO_DATE', ''))");
                
                // Sincronizar ETAPA_ALCANCE
                // PRIORIDAD: obrero asignado (hacedor) > territorio propio del alma
                $c->query("
                    UPDATE ETAPA_ALCANCE t
                    JOIN ALMAS a ON t.alma_id = a.alma_id
                    LEFT JOIN OBREROS assigned_o ON t.cedula_hacedor = assigned_o.cedula
                    LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
                    SET t.territorio_id = COALESCE(assigned_o.territorio_id, self_o.territorio_id, 18)
                    WHERE t.territorio_id IS NULL OR t.territorio_id != COALESCE(assigned_o.territorio_id, self_o.territorio_id, 18)
                ");
                
                // Sincronizar ETAPA_ACOMPANAMIENTO
                // PRIORIDAD: obrero asignado (acompañante) > territorio propio del alma
                $c->query("
                    UPDATE ETAPA_ACOMPANAMIENTO t
                    JOIN ALMAS a ON t.alma_id = a.alma_id
                    LEFT JOIN OBREROS assigned_o ON t.cedula_acompanante = assigned_o.cedula
                    LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
                    SET t.territorio_id = COALESCE(assigned_o.territorio_id, self_o.territorio_id, 18)
                    WHERE t.territorio_id IS NULL OR t.territorio_id != COALESCE(assigned_o.territorio_id, self_o.territorio_id, 18)
                ");
                
                // Sincronizar ETAPA_FORMACION
                // PRIORIDAD: obrero asignado (mentor) > territorio propio del alma
                $c->query("
                    UPDATE ETAPA_FORMACION t
                    JOIN ALMAS a ON t.alma_id = a.alma_id
                    LEFT JOIN OBREROS assigned_o ON t.cedula_mentor = assigned_o.cedula
                    LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
                    SET t.territorio_id = COALESCE(assigned_o.territorio_id, self_o.territorio_id, 18)
                    WHERE t.territorio_id IS NULL OR t.territorio_id != COALESCE(assigned_o.territorio_id, self_o.territorio_id, 18)
                ");
                
                $c->close();
            }
        } catch (Exception $e) {
            // Ignorar errores en fase de apagado para no romper respuestas JSON o vistas
        }
    }
});

if (!function_exists('filter_statuses_by_role')) {
    function filter_statuses_by_role($statuses, $rules, $user_role) {
        $filtered = [];
        foreach ($statuses as $st) {
            $st_key = mb_strtolower(trim($st), 'UTF-8');
            if (isset($rules[$st_key])) {
                $allowed = false;
                if (stripos($user_role, 'Admin') !== false) {
                    $allowed = true;
                } else {
                    foreach ($rules[$st_key] as $r) {
                        if (stripos($user_role, $r) !== false) {
                            $allowed = true;
                            break;
                        }
                    }
                }
                if ($allowed) {
                    $filtered[] = $st;
                }
            } else {
                $filtered[] = $st;
            }
        }
        return $filtered;
    }
}



