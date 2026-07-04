<?php
// api/whatsapp/get_chats.php
require_once '../../../includes/db_connection.php';
header('Content-Type: application/json');

try {
    // --- AUTO-MIGRACIÓN: Asegurar que existe la columna 'leido' ---
    $check_leido = $conn->query("SHOW COLUMNS FROM mensajes_whatsapp LIKE 'leido'");
    if ($check_leido->num_rows == 0) {
        $conn->query("ALTER TABLE mensajes_whatsapp ADD COLUMN leido TINYINT(1) DEFAULT 0 AFTER status");
    }

    // Obtener los contactos únicos con su último mensaje y conteo de no leídos
    $sql = "SELECT m1.phone, m1.body as last_message, m1.created_at, m1.direction, m1.status, 
                   COALESCE((SELECT TRIM(CONCAT(TRIM(A.nombre), ' ', TRIM(A.apellido))) 
                    FROM ALMAS A 
                    WHERE (REPLACE(REPLACE(TRIM(m1.phone), '+', ''), ' ', '') COLLATE utf8mb4_unicode_ci = TRIM(A.telefono) COLLATE utf8mb4_unicode_ci)
                       OR (REPLACE(REPLACE(TRIM(m1.phone), '+', ''), ' ', '') COLLATE utf8mb4_unicode_ci = CONCAT('58', TRIM(A.telefono)) COLLATE utf8mb4_unicode_ci)
                       OR (TRIM(A.telefono) COLLATE utf8mb4_unicode_ci = REPLACE(REPLACE(REPLACE(TRIM(m1.phone), '+', ''), ' ', ''), '58', '') COLLATE utf8mb4_unicode_ci)
                       OR (REPLACE(TRIM(m1.phone), '+', '') COLLATE utf8mb4_unicode_ci LIKE CONCAT('%', TRIM(A.telefono)) AND LENGTH(TRIM(A.telefono)) >= 10)
                    LIMIT 1), m1.phone) as contact_name,
                   (SELECT COUNT(*) FROM mensajes_whatsapp WHERE phone = m1.phone AND direction = 'IN' AND leido = 0) as unread_count
            FROM mensajes_whatsapp m1
            INNER JOIN (
                SELECT phone, MAX(created_at) as max_date
                FROM mensajes_whatsapp
                GROUP BY phone
            ) m2 ON m1.phone = m2.phone AND m1.created_at = m2.max_date
            ORDER BY m1.created_at DESC";
            
    $res = $conn->query($sql);
    $chats = [];
    while ($row = $res->fetch_assoc()) {
        $chats[] = $row;
    }
    
    echo json_encode(['success' => true, 'chats' => $chats]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
