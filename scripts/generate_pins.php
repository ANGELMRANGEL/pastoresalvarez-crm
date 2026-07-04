<?php
require_once '../includes/auth_check.php'; // Proteger el script con la sesión de admin
if ($_SESSION['role'] !== 'Admin') {
    die('Acceso denegado.');
}

require_once '../includes/db_connection.php';

$execute = isset($_GET['execute']) && $_GET['execute'] === 'true';
$output = [];

function generate_and_update_pins($conn, $table_name, $execute) {
    $local_output = ['table' => $table_name, 'updated' => [], 'skipped' => []];
    
    // Seleccionar solo los que no tienen PIN
    $stmt_select = $conn->prepare("SELECT id, nombre_completo, cedula FROM {$table_name} WHERE pin IS NULL OR pin = ''");
    $stmt_select->execute();
    $result = $stmt_select->get_result();

    if ($result->num_rows > 0) {
        $stmt_update = $conn->prepare("UPDATE {$table_name} SET pin = ? WHERE id = ?");

        while ($row = $result->fetch_assoc()) {
            // Generar un PIN aleatorio de 6 dígitos
            $plain_pin = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            
            // Hashear el PIN para guardarlo de forma segura
            $hashed_pin = password_hash($plain_pin, PASSWORD_DEFAULT);

            $local_output['updated'][] = [
                'nombre' => $row['nombre_completo'],
                'cedula' => $row['cedula'],
                'pin' => $plain_pin
            ];

            if ($execute) {
                $stmt_update->bind_param("si", $hashed_pin, $row['id']);
                $stmt_update->execute();
            }
        }
        $stmt_update->close();
    }
    
    // Contar los que ya tenían PIN
    $result_skipped = $conn->query("SELECT COUNT(*) as count FROM {$table_name} WHERE pin IS NOT NULL AND pin != ''");
    $local_output['skipped_count'] = $result_skipped->fetch_assoc()['count'];

    $stmt_select->close();
    return $local_output;
}

$conn->begin_transaction();
try {
    $output[] = generate_and_update_pins($conn, 'hacedores', $execute);
    $output[] = generate_and_update_pins($conn, 'mentores', $execute);
    
    if ($execute) {
        $conn->commit();
    } else {
        $conn->rollback(); // Si es dry-run, deshacer cualquier cambio (aunque no debería haber)
    }
} catch (Exception $e) {
    $conn->rollback();
    die("Error en la transacción: " . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Generador de PINs Temporales</title>
    <style>
        body { font-family: sans-serif; line-height: 1.6; padding: 20px; background-color: #f4f7f6; }
        .container { max-width: 800px; margin: auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h1, h2 { color: #0a2540; }
        .alert { padding: 15px; margin-bottom: 20px; border-radius: 5px; }
        .alert-warning { background-color: #fff3cd; color: #664d03; border: 1px solid #ffecb5; }
        .alert-success { background-color: #d1e7dd; color: #0f5132; border: 1px solid #badbcc; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { padding: 10px; border: 1px solid #dee2e6; text-align: left; }
        th { background-color: #e9ecef; }
        .pin { font-weight: bold; color: #dc3545; font-family: monospace; font-size: 1.2em; }
        .button-container { text-align: center; margin: 30px 0; }
        .btn { padding: 12px 25px; font-size: 1.1em; cursor: pointer; border-radius: 5px; text-decoration: none; }
        .btn-execute { background-color: #dc3545; color: white; border: 1px solid #dc3545; }
        .btn-dry-run { background-color: #0d6efd; color: white; border: 1px solid #0d6efd; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Generador de PINs Temporales</h1>
        <div class="alert alert-warning">
            <strong>¡ATENCIÓN!</strong> Este script asignará nuevos PINs a los usuarios que no tengan uno. 
            <?php if (!$execute): ?>
                Actualmente estás en <strong>MODO SIMULACIÓN</strong>. No se realizarán cambios en la base de datos.
            <?php else: ?>
                <strong style="color: red;">MODO EJECUCIÓN:</strong> Se han realizado los cambios en la base de datos.
            <?php endif; ?>
            <br><strong>IMPORTANTE:</strong> Después de usar este script, elimínelo del servidor por seguridad.
        </div>

        <?php foreach ($output as $section): ?>
            <h2><?php echo ucfirst($section['table']); ?></h2>
            <?php if (empty($section['updated'])): ?>
                <p>No se encontraron <?php echo $section['table']; ?> sin PIN para actualizar. (<?php echo $section['skipped_count']; ?> ya tienen PIN).</p>
            <?php else: ?>
                <p>Se generaron PINs para <strong><?php echo count($section['updated']); ?></strong> <?php echo $section['table']; ?>. (<?php echo $section['skipped_count']; ?> ya tenían PIN).</p>
                <table>
                    <thead><tr><th>Nombre Completo</th><th>Cédula</th><th>PIN Temporal</th></tr></thead>
                    <tbody>
                        <?php foreach ($section['updated'] as $user): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($user['nombre']); ?></td>
                            <td><?php echo htmlspecialchars($user['cedula']); ?></td>
                            <td class="pin"><?php echo htmlspecialchars($user['pin']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endforeach; ?>

        <div class="button-container">
            <?php if (!$execute): ?>
                <a href="?execute=true" class="btn btn-execute" onclick="return confirm('¿Estás seguro de que quieres generar y guardar estos PINs en la base de datos? Esta acción no se puede deshacer.');">EJECUTAR Y GUARDAR EN LA BASE DE DATOS</a>
            <?php else: ?>
                <div class="alert alert-success"><strong>¡Proceso completado!</strong> Copia los PINs de arriba y distribúyelos. Luego, elimina este archivo.</div>
                <a href="generate_pins.php" class="btn btn-dry-run">Volver al modo simulación</a>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>