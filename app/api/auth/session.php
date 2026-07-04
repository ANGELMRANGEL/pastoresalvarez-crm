<?php
/**
 * /app/api/auth/session.php
 * Endpoint para verificar el estado de la sesión PWA.
 */
require_once __DIR__ . '/../../../includes/session_config.php';
header('Content-Type: application/json');

require_once '../../../includes/db_connection.php';

$response = [
    'loggedIn' => isset($_SESSION['user_rol']),
    'user' => null
];

if ($response['loggedIn']) {
    $territorio_id = null;
    $territorio_nombre = null;
    $uid = $_SESSION['user_id'] ?? null;
    $cedula = $_SESSION['user_cedula'] ?? null;

    // 1. Buscar si es Líder de Territorio (Mayordomo)
    if ($cedula) {
        $stmt = execute_query($conn, "SELECT id_territorio, territorio FROM TERRITORIOS WHERE mayordomo_id = ?", [$cedula]);
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            $territorio_id = (int)$row['id_territorio'];
            $territorio_nombre = $row['territorio'];
        }
    }

    // 2. Buscar si es Enlace
    if (!$territorio_id && $uid) {
        $stmt = execute_query($conn, "SELECT id_territorio, territorio FROM TERRITORIOS WHERE enlace_alcance_id = ? OR enlace_acompanamiento_id = ? OR enlace_formacion_id = ?", [$uid, $uid, $uid]);
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            $territorio_id = (int)$row['id_territorio'];
            $territorio_nombre = $row['territorio'];
        }
    }

    // 3. Buscar si es Obrero asignado a un territorio
    if (!$territorio_id && $cedula) {
        $stmt = execute_query($conn, "SELECT t.id_territorio, t.territorio FROM TERRITORIOS t JOIN OBREROS o ON o.territorio_id = t.id_territorio WHERE o.cedula = ?", [$cedula]);
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            $territorio_id = (int)$row['id_territorio'];
            $territorio_nombre = $row['territorio'];
        }
    }

    $response['user'] = [
        'id' => $uid,
        'nombre' => $_SESSION['user_nombre'] ?? 'Usuario',
        'rol' => $_SESSION['user_rol'] ?? 'Invitado',
        'cedula' => $cedula,
        'roles_raw' => $_SESSION['user_roles_raw'] ?? [],
        'es_reforma' => $_SESSION['es_reforma'] ?? 0,
        'es_kids' => $_SESSION['es_kids'] ?? 0,
        'territorio_id' => $territorio_id,
        'territorio_nombre' => $territorio_nombre
    ];
}

echo json_encode($response);
