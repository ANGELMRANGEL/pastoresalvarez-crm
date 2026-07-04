<?php
require_once '/Volumes/MacMiniDock/Webs/pastoresalvarez.com/includes/db_connection.php';

echo "Iniciando actualización de Base de Datos...\n";

// 1. Añadir columna martes_week a ALMAS
$q1 = $conn->query("ALTER TABLE ALMAS ADD COLUMN IF NOT EXISTS martes_week INT DEFAULT 1");
if ($q1) echo "[OK] Columna martes_week añadida a ALMAS.\n";
else echo "[ERROR] " . $conn->error . "\n";

// 2. Crear tabla WHATSAPP_TEMPLATES_CONFIG
$sql_table = "CREATE TABLE IF NOT EXISTS WHATSAPP_TEMPLATES_CONFIG (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(50) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    content TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";
$q2 = $conn->query($sql_table);
if ($q2) echo "[OK] Tabla WHATSAPP_TEMPLATES_CONFIG creada.\n";
else echo "[ERROR] " . $conn->error . "\n";

// 3. Insertar plantillas base (si no existen)
$seeds = [
    ['slug' => 'notify_worker_blue', 'name' => 'Notificación a Obrero (Punto Azul)', 'content' => 'Hola {obrero}, tienes un alma nueva conectada: {nombre}. ¡Inicia la gestión ahora!'],
    ['slug' => 'welcome_alma', 'name' => 'Bienvenida a Nueva Alma', 'content' => '¡Hola {nombre}! Bienvenido a la Red Álvarez. Estamos felices de tenerte con nosotros.'],
    ['slug' => 'mayordomo_critical', 'name' => 'Alerta Mayordomo Crítico', 'content' => '🚨 Atención {coordinador}: En tu territorio los puntos rojos ({rojos}) han superado a los verdes ({verdes}).'],
    ['slug' => 'martes_1', 'name' => 'Invitación Martes (Semana 1)', 'content' => 'Hola {nombre}, te invitamos a nuestra reunión de mañana martes...'],
    ['slug' => 'martes_2', 'name' => 'Invitación Martes (Semana 2)', 'content' => 'Hola {nombre}, hoy queremos recordarte...'],
    ['slug' => 'martes_3', 'name' => 'Invitación Martes (Semana 3)', 'content' => '¡Llegó el martes! {nombre}, te esperamos...'],
    ['slug' => 'martes_4', 'name' => 'Invitación Martes (Semana 4)', 'content' => '¿Cómo vas {nombre}? No te pierdas la reunión hoy...'],
    ['slug' => 'martes_5', 'name' => 'Invitación Martes (Semana 5)', 'content' => 'Seguimos avanzando {nombre}. Nos vemos mañana...'],
    ['slug' => 'martes_6', 'name' => 'Invitación Martes (Semana 6)', 'content' => 'Cerramos este ciclo con gozo {nombre}. Te esperamos mañana martes...']
];

foreach ($seeds as $s) {
    $stmt = $conn->prepare("INSERT IGNORE INTO WHATSAPP_TEMPLATES_CONFIG (slug, name, content) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $s['slug'], $s['name'], $s['content']);
    $stmt->execute();
    $stmt->close();
}
echo "[OK] Plantillas iniciales insertadas.\n";

$conn->close();
?>
