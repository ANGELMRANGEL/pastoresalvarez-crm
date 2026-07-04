<?php
/**
 * Script de prueba de sesiones
 */
header('Content-Type: text/plain');

echo "Probando inicio de sesión...\n";
$start = microtime(true);

session_start();

$end = microtime(true);
echo "Sesión iniciada correctamente.\n";
echo "ID de Sesión: " . session_id() . "\n";
echo "Tiempo: " . round($end - $start, 4) . " segundos\n";

$_SESSION['test_val'] = time();
echo "Valor guardado en sesión: " . $_SESSION['test_val'] . "\n";

echo "\nCerrando sesión para liberar el bloqueo...\n";
session_write_close();
echo "Listo.\n";
