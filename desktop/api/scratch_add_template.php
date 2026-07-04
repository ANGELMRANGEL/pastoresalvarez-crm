<?php
require_once __DIR__ . '/../../includes/db_connection.php';

$slug = 'sin_gps';
$res = $conn->query("SELECT id FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = '$slug'");
if ($res->num_rows == 0) {
    $conn->query("INSERT INTO WHATSAPP_TEMPLATES_CONFIG (slug, name, content) VALUES ('$slug', 'Aviso Sin GPS (Link Registro)', 'Hola {nombre}, notamos que aún no has registrado tu ubicación en Sion. Por favor hazlo aquí: [LINK]')");
    echo "Template 'sin_gps' created.\n";
} else {
    echo "Template 'sin_gps' already exists.\n";
}
?>
