<?php
require_once 'includes/db_connection.php';
$res = $conn->query("SELECT sexo, COUNT(*) as total FROM ALMAS GROUP BY sexo");
while($row = $res->fetch_assoc()) {
    echo "Sexo: [" . $row['sexo'] . "] - Total: " . $row['total'] . "\n";
}
