<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/db_connection.php';

// Validar roles admin/pastor
$allowed_roles = ['Admin', 'Pastor'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
    die("Acceso no autorizado.");
}

echo "=== SINCRONIZACIÓN DE TERRITORIOS ===<br><br>";

// 1. Sincronizar ETAPA_ACOMPANAMIENTO con OBREROS (Acompañante)
$sql_acomp = "
    UPDATE ETAPA_ACOMPANAMIENTO ea
    JOIN OBREROS o ON ea.cedula_acompanante = o.cedula
    SET ea.territorio_id = o.territorio_id
    WHERE ea.territorio_id IS NULL AND o.territorio_id IS NOT NULL
";
if ($conn->query($sql_acomp)) {
    echo "Sincronizados territorios en ETAPA_ACOMPANAMIENTO: " . $conn->affected_rows . " registros actualizados.<br>";
} else {
    echo "Error en ETAPA_ACOMPANAMIENTO: " . $conn->error . "<br>";
}

// 2. Sincronizar ETAPA_FORMACION con OBREROS (Mentor)
$sql_form = "
    UPDATE ETAPA_FORMACION ef
    JOIN OBREROS o ON ef.cedula_mentor = o.cedula
    SET ef.territorio_id = o.territorio_id
    WHERE ef.territorio_id IS NULL AND o.territorio_id IS NOT NULL
";
if ($conn->query($sql_form)) {
    echo "Sincronizados territorios en ETAPA_FORMACION: " . $conn->affected_rows . " registros actualizados.<br>";
} else {
    echo "Error en ETAPA_FORMACION: " . $conn->error . "<br>";
}

echo "<br>Sincronización completada con éxito.";
$conn->close();
?>
