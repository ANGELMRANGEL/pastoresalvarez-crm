<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/db_connection.php';

echo "<h1>Depuración Detallada: Ríos de Agua Viva (ID: 6)</h1>";
echo "<pre>";

// --- 1. ALCANCE ---
echo "<h2>1. ALCANCE: ¿Por qué el Mayordomo ve 28 activos y el Enlace Alcance ve 20?</h2>";
$res_alc = $conn->query("
    SELECT et.alma_id, a.nombre, a.apellido, et.cedula_hacedor, o.activo as obrero_activo, o.territorio_id as obrero_tid, t.enlace_alcance_id
    FROM ETAPA_ALCANCE et
    JOIN ALMAS a ON et.alma_id = a.alma_id
    LEFT JOIN OBREROS o ON et.cedula_hacedor = o.cedula
    LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio
    WHERE et.territorio_id = 6 AND (et.estatus_alcance_id NOT IN (4,5) OR et.estatus_alcance_id IS NULL)
");

echo "Lista de las 28 almas activas en ETAPA_ALCANCE para el territorio 6:\n";
echo "------------------------------------------------------------------------\n";
echo sprintf("%-8s | %-30s | %-12s | %-13s | %-10s | %-10s\n", "Alma ID", "Nombre", "Ced Hacedor", "Obrero Activo", "Obrero TID", "Enlace Alc");
echo "------------------------------------------------------------------------\n";
while ($row = $res_alc->fetch_assoc()) {
    echo sprintf("%-8d | %-30s | %-12s | %-13s | %-10s | %-10s\n", 
        $row['alma_id'], 
        $row['nombre'] . ' ' . $row['apellido'], 
        $row['cedula_hacedor'] ?: 'Ninguno', 
        $row['obrero_activo'] !== null ? $row['obrero_activo'] : 'Inexistente',
        $row['obrero_tid'] ?: 'Ninguno',
        $row['enlace_alcance_id'] ?: 'Ninguno'
    );
}

// --- 2. FORMACIÓN ---
echo "<h2>2. FORMACIÓN: ¿Por qué el Enlace Formación (Milagro) ve 0 cuando debería ver 16?</h2>";
$res_for = $conn->query("
    SELECT et.alma_id, a.nombre, a.apellido, et.cedula_mentor, o.activo as obrero_activo, o.territorio_id as obrero_tid, t.enlace_formacion_id
    FROM ETAPA_FORMACION et
    JOIN ALMAS a ON et.alma_id = a.alma_id
    LEFT JOIN OBREROS o ON et.cedula_mentor = o.cedula
    LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio
    WHERE et.territorio_id = 6 AND (et.estatus_formacion_id NOT IN (3,4,5) OR et.estatus_formacion_id IS NULL)
");

echo "Lista de las 25 almas activas en ETAPA_FORMACION para el territorio 6:\n";
echo "------------------------------------------------------------------------\n";
echo sprintf("%-8s | %-30s | %-12s | %-13s | %-10s | %-10s\n", "Alma ID", "Nombre", "Ced Mentor", "Obrero Activo", "Obrero TID", "Enlace Form");
echo "------------------------------------------------------------------------\n";
while ($row = $res_for->fetch_assoc()) {
    echo sprintf("%-8d | %-30s | %-12s | %-13s | %-10s | %-10s\n", 
        $row['alma_id'], 
        $row['nombre'] . ' ' . $row['apellido'], 
        $row['cedula_mentor'] ?: 'Ninguno', 
        $row['obrero_activo'] !== null ? $row['obrero_activo'] : 'Inexistente',
        $row['obrero_tid'] ?: 'Ninguno',
        $row['enlace_formacion_id'] ?: 'Ninguno'
    );
}

$conn->close();
echo "</pre>";
