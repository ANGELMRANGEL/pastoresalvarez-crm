<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/db_connection.php';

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

echo "--- PROBANDO getAlmasForObrero --- \n\n";

try {
    $obrero_cedula = '20911339'; // Cédula de prueba
    echo "Etapa: alcance\n";
    $data_alcance = getAlmasForObrero($conn, $obrero_cedula, 'alcance');
    echo "Resultados alcance: " . count($data_alcance) . "\n";
    
    echo "Etapa: acompanamiento\n";
    $data_acomp = getAlmasForObrero($conn, $obrero_cedula, 'acompanamiento');
    echo "Resultados acompañamiento: " . count($data_acomp) . "\n";
    
    echo "Etapa: formacion\n";
    $data_form = getAlmasForObrero($conn, $obrero_cedula, 'formacion');
    echo "Resultados formación: " . count($data_form) . "\n";

    echo "\n✔ PRUEBAS FINALIZADAS SIN EXCEPCIÓN DIRECTA.\n";
} catch (Exception $e) {
    echo "\n❌ ERROR DURANTE LA VERIFICACIÓN: " . $e->getMessage() . "\n";
}
$conn->close();
