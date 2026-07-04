<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

$conn = new mysqli('localhost', 'xmylirlopk_sv', 'Jesucristo8812$$$', 'xmylirlopk_sv', null, '/Applications/MAMP/tmp/mysql/mysql.sock');
if ($conn->connect_error) {
    die("Error de conexión: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

echo "--- INICIANDO MIGRACIÓN DE FORMACIÓN CON TABLA VALORACION ---\n\n";

try {
    // Desactivar llaves foráneas temporalmente por si acaso
    $conn->query("SET FOREIGN_KEY_CHECKS = 0");

    // 1. Eliminar la antigua columna 'valoracion' de ETAPA_FORMACION si existiera
    $check_old_col = $conn->query("SHOW COLUMNS FROM ETAPA_FORMACION LIKE 'valoracion'");
    if ($check_old_col->num_rows > 0) {
        echo "Eliminando antigua columna 'valoracion'...\n";
        $conn->query("ALTER TABLE ETAPA_FORMACION DROP COLUMN valoracion");
    }

    // 2. Crear la columna 'valoracion_id' en 'ETAPA_FORMACION' si no existe
    $check_column = $conn->query("SHOW COLUMNS FROM ETAPA_FORMACION LIKE 'valoracion_id'");
    if ($check_column->num_rows == 0) {
        echo "[1/5] Creando columna 'valoracion_id' en ETAPA_FORMACION...\n";
        $conn->query("ALTER TABLE ETAPA_FORMACION ADD COLUMN valoracion_id INT DEFAULT NULL");
        echo "Columna 'valoracion_id' creada con éxito.\n\n";
    } else {
        echo "[1/5] La columna 'valoracion_id' ya existe. Omitiendo creación.\n\n";
    }

    // 3. Crear la tabla de catálogo 'VALORACION'
    echo "[2/5] Creando y poblando catálogo 'VALORACION'...\n";
    $conn->query("CREATE TABLE IF NOT EXISTS VALORACION (
        id INT PRIMARY KEY,
        valoracion VARCHAR(45) NOT NULL
    )");
    $conn->query("TRUNCATE TABLE VALORACION");
    $conn->query("INSERT INTO VALORACION (id, valoracion) VALUES 
        (1, 'Oveja'),
        (2, 'Buey'),
        (3, 'Águila'),
        (4, 'León')");
    echo "Tabla 'VALORACION' creada y catalogada con éxito.\n\n";

    // 4. Guardar los IDs de valoración en 'ETAPA_FORMACION' según el 'estatus_formacion_id' actual
    echo "[3/5] Respaldando valoraciones históricas en 'valoracion_id'...\n";
    $conn->query("UPDATE ETAPA_FORMACION SET valoracion_id = 1 WHERE estatus_formacion_id = 1"); // Oveja -> 1
    $conn->query("UPDATE ETAPA_FORMACION SET valoracion_id = 2 WHERE estatus_formacion_id = 2"); // Buey -> 2
    $conn->query("UPDATE ETAPA_FORMACION SET valoracion_id = 3 WHERE estatus_formacion_id = 3"); // Águila -> 3
    $conn->query("UPDATE ETAPA_FORMACION SET valoracion_id = 1 WHERE estatus_formacion_id = 4"); // Ovejas en R -> 1
    $conn->query("UPDATE ETAPA_FORMACION SET valoracion_id = 4 WHERE estatus_formacion_id = 5"); // León -> 4
    $conn->query("UPDATE ETAPA_FORMACION SET valoracion_id = 1 WHERE estatus_formacion_id IN (6, 7, 8)"); // Desistió, Otra red, Otra Iglesia -> 1
    echo "Valoraciones mapeadas correctamente.\n\n";

    // 5. Actualizar la tabla de consulta (lookup) 'ESTATUS_DE_FORMACION' con la nueva estructura
    echo "[4/5] Reestructurando catálogo 'ESTATUS_DE_FORMACION'...\n";
    $conn->query("TRUNCATE TABLE ESTATUS_DE_FORMACION");
    $conn->query("INSERT INTO ESTATUS_DE_FORMACION (id, estatus) VALUES 
        (1, 'En Formación'),
        (2, 'Rescate'),
        (3, 'Desistió'),
        (4, 'Otra Red'),
        (5, 'Otra Iglesia')");
    echo "Catálogo de Estatus actualizado a la nueva estructura de 5 niveles.\n\n";

    // 6. Migrar los registros de 'ETAPA_FORMACION' a los nuevos IDs de estatus correspondientes
    echo "[5/5] Remapeando registros de alumnos a los nuevos IDs de estatus...\n";
    $conn->query("UPDATE ETAPA_FORMACION SET estatus_formacion_id = 1 WHERE estatus_formacion_id IN (1, 2, 3, 5)"); // Oveja, Buey, Águila, León -> 1
    $conn->query("UPDATE ETAPA_FORMACION SET estatus_formacion_id = 2 WHERE estatus_formacion_id = 4"); // Ovejas en R -> 2
    $conn->query("UPDATE ETAPA_FORMACION SET estatus_formacion_id = 3 WHERE estatus_formacion_id = 6"); // Desistió -> 3
    $conn->query("UPDATE ETAPA_FORMACION SET estatus_formacion_id = 4 WHERE estatus_formacion_id = 7"); // Otra red -> 4
    $conn->query("UPDATE ETAPA_FORMACION SET estatus_formacion_id = 5 WHERE estatus_formacion_id = 8"); // Otra Iglesia -> 5

    $conn->query("SET FOREIGN_KEY_CHECKS = 1");
    echo "Registros migrados exitosamente.\n\n";
    echo "--- MIGRACIÓN COMPLETADA CON ÉXITO --- \n";

} catch (Exception $e) {
    $conn->query("SET FOREIGN_KEY_CHECKS = 1");
    echo "\n[ERROR EN LA MIGRACIÓN]: " . $e->getMessage() . "\n";
}
