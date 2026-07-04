<?php
/**
 * Script de prueba de conexión a la base de datos
 */
header('Content-Type: text/plain');

$configs = [
    [
        'label' => 'Configuración Actual (db_connection.php)',
        'host' => 'localhost',
        'user' => 'xmylirlopk_sv',
        'pass' => 'Jesucristo8812$$$',
        'db'   => 'xmylirlopk_sv'
    ],
    [
        'label' => 'Configuración Estándar MAMP (root)',
        'host' => 'localhost',
        'user' => 'root',
        'pass' => 'root',
        'db'   => null
    ]
];

foreach ($configs as $cfg) {
    echo "--- Probando: {$cfg['label']} ---\n";
    $start = microtime(true);
    try {
        $conn = @new mysqli($cfg['host'], $cfg['user'], $cfg['pass'], $cfg['db']);
        if ($conn->connect_error) {
            echo "FALLÓ: " . $conn->connect_error . "\n";
        } else {
            echo "¡CONEXIÓN EXITOSA!\n";
            echo "Versión del servidor: " . $conn->server_info . "\n";
            
            echo "Bases de datos disponibles:\n";
            $res = $conn->query("SHOW DATABASES");
            while ($row = $res->fetch_row()) {
                echo "  - " . $row[0] . "\n";
            }
        }
    } catch (Exception $e) {
        echo "ERROR: " . $e->getMessage() . "\n";
    }
    $end = microtime(true);
    echo "Tiempo de intento: " . round($end - $start, 4) . " segundos\n\n";
}
