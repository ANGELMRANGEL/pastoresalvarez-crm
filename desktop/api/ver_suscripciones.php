<?php
require_once '../../includes/db_connection.php';

echo "<h2>🔍 Diagnóstico de Notificaciones Push</h2>";

// 1. Verificar si la tabla existe
$checkTable = $conn->query("SHOW TABLES LIKE 'push_subscriptions'");
if ($checkTable->num_rows == 0) {
    die("<h3 style='color:red'>❌ La tabla 'push_subscriptions' NO EXISTE.</h3><p>Debes crearla en tu base de datos.</p>");
}

// 2. Listar contenido
$sql = "SELECT * FROM push_subscriptions";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    echo "<p>✅ Hay <strong>" . $result->num_rows . "</strong> dispositivos listos para recibir notificaciones.</p>";
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%; max-width: 800px;'>";
    echo "<tr style='background:#003764; color: white;'><th>ID</th><th>Cédula (Identificador)</th><th>Fecha Registro</th><th>Endpoint (Resumen)</th></tr>";
    while($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row["id"] . "</td>";
        echo "<td style='font-size: 1.2em; font-weight: bold; color: #003764;'>" . htmlspecialchars($row["cedula"]) . "</td>";
        echo "<td>" . $row["created_at"] . "</td>";
        echo "<td style='font-size: 0.8em; color: #666;'>" . substr(htmlspecialchars($row["endpoint"]), 0, 60) . "...</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<h3 style='color:orange'>⚠️ La tabla existe pero está VACÍA.</h3>";
    echo "<p>Nadie se ha guardado en la base de datos todavía. Revisa la consola del navegador en el móvil.</p>";
}
?>