<?php
header('Content-Type: application/json');
session_start();
require_once '../../../includes/db_connection.php';

// Verificación de la sesión
if (!isset($_SESSION['user_rol'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Acceso no autorizado.']);
    exit;
}

$user_role = $_SESSION['user_rol'] ?? '';

// Función auxiliar para verificar si el usuario tiene alguno de los roles requeridos (soporta multi-rol)
function hasRequiredRole($userRoleStr, $requiredRoles) {
    if (empty($userRoleStr)) return false;
    // Si 'Admin' está en los roles del usuario, siempre tiene acceso
    if (stripos($userRoleStr, 'Admin') !== false) return true;
    
    foreach ($requiredRoles as $role) {
        if (stripos($userRoleStr, $role) !== false) {
            return true;
        }
    }
    return false;
}

$response = [
    'status' => 'success',
    'data' => [
        'alcance' => [],
        'acompanamiento' => [],
        'formacion' => []
    ]
];

$all_roles = ['Admin', 'Pastor', 'Pastora', 'Mayordomo', 'Coordinador', 'Enlace', 'Obrero'];

// Reglas de visibilidad de estatus por rol
$alcance_rules = [
    'por contactar' => ['Pastor', 'Pastora', 'Mayordomo', 'Admin'],
    'contactándolo' => $all_roles,
    'contactado' => $all_roles,
    'atendiéndolo' => $all_roles,
    'alcanzado' => $all_roles,
    'no alcanzado' => ['Pastor', 'Pastora', 'Mayordomo', 'Admin']
];

$acompanamiento_rules = [
    'en acompañamiento' => $all_roles,
    'pre-encuentro' => $all_roles,
    'encuentrista' => ['Coordinador', 'Pastor', 'Pastora', 'Mayordomo', 'Admin', 'Encuentro'],
    'bautizado' => ['Coordinador', 'Pastor', 'Pastora', 'Mayordomo', 'Admin', 'Encuentro'],
    'ganado' => ['Pastor', 'Pastora', 'Admin'],
    'desistió' => ['Pastor', 'Pastora', 'Mayordomo', 'Admin'],
    'otra red' => ['Pastor', 'Pastora', 'Mayordomo', 'Admin'],
    'otra iglesia' => ['Pastor', 'Pastora', 'Mayordomo', 'Admin'],
    'repite encuentro' => $all_roles
];

$formacion_rules = [
    'en formación' => $all_roles,
    'repite encuentro' => $all_roles,
    'rescate' => ['Admin', 'Pastor', 'Pastora', 'Mayordomo', 'Coordinador', 'Enlace'], // Excluye Obrero
    'desistió' => ['Pastor', 'Pastora', 'Admin'],
    'otra red' => ['Pastor', 'Pastora', 'Admin'],
    'otra iglesia' => ['Pastor', 'Pastora', 'Admin']
];

try {
    // --- Obtener estatus de Alcance ---
    $result_alcance = $conn->query("SELECT DISTINCT estatus FROM ESTATUS_DE_ALCANCE");
    while ($row = $result_alcance->fetch_assoc()) {
        $status_db = $row['estatus'];
        $status_key = mb_strtolower($status_db, 'UTF-8');
        if (isset($alcance_rules[$status_key])) {
            if (hasRequiredRole($user_role, $alcance_rules[$status_key])) {
                $response['data']['alcance'][] = $status_db;
            }
        } else {
            // Si no hay regla específica, permitir para todos por defecto para evitar selects vacíos
            $response['data']['alcance'][] = $status_db;
        }
    }

    // --- Obtener estatus de Acompañamiento ---
    $result_acompanamiento = $conn->query("SELECT DISTINCT estatus FROM ESTATUS_DE_ACOMPANAMIENTO");
    while ($row = $result_acompanamiento->fetch_assoc()) {
        $status_db = $row['estatus'];
        $status_key = mb_strtolower($status_db, 'UTF-8');
        if (isset($acompanamiento_rules[$status_key])) {
            if (hasRequiredRole($user_role, $acompanamiento_rules[$status_key])) {
                $response['data']['acompanamiento'][] = $status_db;
            }
        } else {
            $response['data']['acompanamiento'][] = $status_db;
        }
    }

    // --- Obtener estatus de Formación ---
    $result_formacion = $conn->query("SELECT DISTINCT estatus FROM ESTATUS_DE_FORMACION");
    if ($result_formacion) {
        while ($row = $result_formacion->fetch_assoc()) {
            $status_db = $row['estatus'];
            $status_key = mb_strtolower($status_db, 'UTF-8');
            if (isset($formacion_rules[$status_key])) {
                if (hasRequiredRole($user_role, $formacion_rules[$status_key])) {
                    $response['data']['formacion'][] = $status_db;
                }
            } else {
                $response['data']['formacion'][] = $status_db;
            }
        }
    }

    // --- Ordenar Estatus según requerimiento ---
    $acompanamiento_order = [
        'en acompañamiento',
        'pre-encuentro',
        'encuentrista',
        'repite encuentro',
        'bautizado',
        'ganado',
        'otra red',
        'otra iglesia',
        'desistió'
    ];

    $formacion_order = [
        'en formación',
        'repite encuentro',
        'rescate',
        'otra red',
        'otra iglesia',
        'desistió'
    ];

    usort($response['data']['acompanamiento'], function($a, $b) use ($acompanamiento_order) {
        $keyA = mb_strtolower(trim($a), 'UTF-8');
        $keyB = mb_strtolower(trim($b), 'UTF-8');
        $idxA = array_search($keyA, $acompanamiento_order);
        $idxB = array_search($keyB, $acompanamiento_order);
        $idxA = ($idxA === false) ? 999 : $idxA;
        $idxB = ($idxB === false) ? 999 : $idxB;
        return $idxA - $idxB;
    });

    usort($response['data']['formacion'], function($a, $b) use ($formacion_order) {
        $keyA = mb_strtolower(trim($a), 'UTF-8');
        $keyB = mb_strtolower(trim($b), 'UTF-8');
        $idxA = array_search($keyA, $formacion_order);
        $idxB = array_search($keyB, $formacion_order);
        $idxA = ($idxA === false) ? 999 : $idxA;
        $idxB = ($idxB === false) ? 999 : $idxB;
        return $idxA - $idxB;
    });

} catch (Exception $e) {
    http_response_code(500);
    $response['status'] = 'error';
    $response['message'] = 'Error en el servidor: ' . $e->getMessage();
}

echo json_encode($response);

$conn->close();
?>