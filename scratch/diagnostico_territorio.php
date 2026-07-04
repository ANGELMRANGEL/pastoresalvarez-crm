<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../includes/db_connection.php';

header('Content-Type: text/plain; charset=utf-8');

$nombres = [
    ['nombre' => 'Jessica', 'apellido' => 'Sanchez%'],
    ['nombre' => 'Stefany', 'apellido' => 'Briceño%'],
    ['nombre' => 'Jessica', 'apellido' => 'Cala%'],
    ['nombre' => 'Kaira', 'apellido' => 'Ozuna%'],
    ['nombre' => 'Yair', 'apellido' => 'Mora%']
];

echo "=== DIAGNÓSTICO DE DETALLES DE TERRITORIO ===\n\n";

foreach ($nombres as $n) {
    $nombre_like = $n['nombre'];
    $apellido_like = $n['apellido'];
    
    echo "Buscando: $nombre_like $apellido_like\n";
    echo str_repeat("-", 50) . "\n";
    
    $sql = "SELECT a.alma_id, a.cedula, a.nombre, a.apellido, a.sector,
                   ea.id AS id_acompanamiento, ea.territorio_id AS ea_territorio_id, ea.cedula_acompanante,
                   ef.id AS ef_id, ef.territorio_id AS ef_territorio_id, ef.cedula_mentor,
                   o_acomp.territorio_id AS obrero_acomp_territorio_id,
                   o_form.territorio_id AS obrero_form_territorio_id
            FROM ALMAS a
            LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
            LEFT JOIN OBREROS o_acomp ON ea.cedula_acompanante = o_acomp.cedula
            LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
            LEFT JOIN OBREROS o_form ON ef.cedula_mentor = o_form.cedula
            WHERE a.nombre LIKE ? AND a.apellido LIKE ?";
            
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("ss", $nombre_like, $apellido_like);
        $stmt->execute();
        $res = $stmt->get_result();
        
        if ($res->num_rows === 0) {
            echo "No se encontró ningún registro en ALMAS.\n";
        } else {
            while ($row = $res->fetch_assoc()) {
                echo "ALMA_ID: " . $row['alma_id'] . "\n";
                echo "Cédula: " . ($row['cedula'] ? $row['cedula'] : 'N/A') . "\n";
                echo "Nombre Completo: " . $row['nombre'] . " " . $row['apellido'] . "\n";
                echo "Sector: " . ($row['sector'] ? $row['sector'] : 'N/A') . "\n";
                echo "Etapa Acompañamiento:\n";
                echo "  - Registro existe: " . ($row['id_acompanamiento'] ? 'Sí' : 'No') . "\n";
                echo "  - ea.territorio_id: " . ($row['ea_territorio_id'] !== null ? $row['ea_territorio_id'] : 'NULL') . "\n";
                echo "  - Acompañante Cédula: " . ($row['cedula_acompanante'] ? $row['cedula_acompanante'] : 'N/A') . "\n";
                echo "  - Obrero Acompañante territorio_id: " . ($row['obrero_acomp_territorio_id'] !== null ? $row['obrero_acomp_territorio_id'] : 'NULL') . "\n";
                echo "Etapa Formación:\n";
                echo "  - Registro existe: " . ($row['ef_id'] ? 'Sí' : 'No') . "\n";
                echo "  - ef.territorio_id: " . ($row['ef_territorio_id'] !== null ? $row['ef_territorio_id'] : 'NULL') . "\n";
                echo "  - Mentor Cédula: " . ($row['cedula_mentor'] ? $row['cedula_mentor'] : 'N/A') . "\n";
                echo "  - Obrero Mentor territorio_id: " . ($row['obrero_form_territorio_id'] !== null ? $row['obrero_form_territorio_id'] : 'NULL') . "\n";
            }
        }
        $stmt->close();
    } else {
        echo "Error al preparar la consulta: " . $conn->error . "\n";
    }
    echo "\n\n";
}

$conn->close();
?>
