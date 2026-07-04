<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

$conn = new mysqli('localhost', 'xmylirlopk_sv', 'Jesucristo8812$$$', 'xmylirlopk_sv', 8889, '/Applications/MAMP/tmp/mysql/mysql.sock');
if ($conn->connect_error) {
    die("Conexión fallida: " . $conn->connect_error);
}

// Emular execute_query para helpers.php si no está definida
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

require_once __DIR__ . '/../app/api/tree/helpers.php';

echo "--- INICIANDO VERIFICACIÓN DE CONSULTAS --- \n\n";

try {
    // 1. Probar obtener todos los enlaces
    $res = $conn->query("SELECT id, nombre_usuario, cedula FROM USUARIOS LIMIT 5");
    $enlace_ids = [];
    while ($row = $res->fetch_assoc()) {
        $enlace_ids[] = $row['id'];
        echo "Usuario Enlace Encontrado: ID={$row['id']}, Nombre={$row['nombre_usuario']}, Cédula={$row['cedula']}\n";
    }

    if (!empty($enlace_ids)) {
        // 2. Probar getBatchCountsForEnlaces
        echo "\nProbando getBatchCountsForEnlaces para alcance...\n";
        $counts = getBatchCountsForEnlaces($conn, $enlace_ids, 'alcance');
        print_r($counts);

        // 3. Probar getCountsForEnlace individual
        $test_id = $enlace_ids[0];
        echo "\nProbando getCountsForEnlace individual para ID: $test_id en alcance...\n";
        $ind_counts = getCountsForEnlace($conn, $test_id, 'alcance');
        print_r($ind_counts);
    }

    // 4. Probar obtener obreros y sus conteos
    $res_obreros = $conn->query("SELECT cedula FROM OBREROS LIMIT 5");
    $obrero_cedulas = [];
    while ($row = $res_obreros->fetch_assoc()) {
        $obrero_cedulas[] = $row['cedula'];
    }
    
    if (!empty($obrero_cedulas)) {
        echo "\nProbando getBatchCountsForObreros para alcance...\n";
        $obreros_counts = getBatchCountsForObreros($conn, $obrero_cedulas, 'alcance');
        print_r($obreros_counts);
    }

    echo "\n✔ TODAS LAS PRUEBAS DE CONSULTAS COMPLETADAS CON ÉXITO.\n";

} catch (Exception $e) {
    echo "\n❌ ERROR DURANTE LA VERIFICACIÓN: " . $e->getMessage() . "\n";
}
$conn->close();
