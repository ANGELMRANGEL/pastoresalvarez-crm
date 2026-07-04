<?php
// Simular variables de sesión
session_start();
$_SESSION['loggedin'] = true;
$_SESSION['role'] = 'Pastor';
$_SESSION['userid'] = 1;

// Simular variables GET
$_GET['start'] = '2026-01-01';
$_GET['end'] = '2026-12-31';
$_GET['status'] = 'all';

// Capturar la salida usando ob_start
ob_start();

// Cambiar el directorio de trabajo para que las rutas relativas funcionen
chdir(__DIR__ . '/../desktop');

// Incluir el archivo
try {
    include 'generar_ofrendas_excel.php';
} catch (Exception $e) {
    echo "\nEXCEPTION: " . $e->getMessage() . "\n" . $e->getTraceAsString();
}

$output = ob_get_clean();

// Escribir a un archivo de debug
file_put_contents(__DIR__ . '/debug_output.txt', $output);
echo "Terminado. Salida escrita en debug_output.txt. Tamaño: " . strlen($output) . " bytes\n";
