<?php
require_once __DIR__ . '/../includes/db_connection.php';

try {
    $sync = isset($_GET['sync']) && $_GET['sync'] == '1';

    if ($sync) {
        // Ejecutar la actualización/sincronización
        $update_sql = "UPDATE ALMAS a
                       INNER JOIN TOMADEDATOS td ON td.nombre = a.nombre AND td.apellido = a.apellido AND td.telefono = a.telefono
                       SET a.whatsapp = td.whatsapp, a.propio = td.propio
                       WHERE td.pasa_alcance = 1 
                         AND (td.whatsapp != COALESCE(a.whatsapp, 0) OR td.propio != COALESCE(a.propio, 0))";
        
        if ($conn->query($update_sql)) {
            echo "<strong>Sincronización completada con éxito.</strong> (Se actualizaron " . $conn->affected_rows . " registros).<br><br>";
        } else {
            throw new Exception("Error al actualizar: " . $conn->error);
        }
    }

    // Buscar registros que siguen sin sincronizar
    $sql = "SELECT td.id AS td_id, td.nombre, td.apellido, td.telefono, td.whatsapp AS td_wa, td.propio AS td_pr, 
                   a.alma_id, a.whatsapp AS a_wa, a.propio AS a_pr
            FROM TOMADEDATOS td
            INNER JOIN ALMAS a ON td.nombre = a.nombre AND td.apellido = a.apellido AND td.telefono = a.telefono
            WHERE td.pasa_alcance = 1 
              AND (td.whatsapp != COALESCE(a.whatsapp, 0) OR td.propio != COALESCE(a.propio, 0))";

    $result = $conn->query($sql);
    
    if (!$result) {
        throw new Exception($conn->error);
    }

    echo "<h3>Registros sin sincronizar (TOMADEDATOS -> ALMAS):</h3>";
    echo "Total encontrados: " . $result->num_rows . "<br><br>";

    if ($result->num_rows > 0) {
        echo "<a href='?sync=1' style='padding: 10px 15px; background: #007bff; color: white; text-decoration: none; border-radius: 5px; font-weight: bold;'>Sincronizar estos registros en la BD</a><br><br>";
        
        while ($row = $result->fetch_assoc()) {
            echo "ID TD: {$row['td_id']} | {$row['nombre']} {$row['apellido']} (Tlf: {$row['telefono']})<br>";
            echo "- En TomadeDatos: WA={$row['td_wa']}, Propio={$row['td_pr']}<br>";
            echo "- En Almas: WA=" . ($row['a_wa'] ?? '0') . ", Propio=" . ($row['a_pr'] ?? '0') . "<br><br>";
        }
    } else {
        echo "¡Todos los registros están perfectamente sincronizados!";
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
