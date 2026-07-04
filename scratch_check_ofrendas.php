<?php
$servername = "localhost";
$username = "xmylirlopk_sv";
$password = "Jesucristo8812$$$";
$dbname = "xmylirlopk_sv";
$socket = "/Applications/MAMP/tmp/mysql/mysql.sock";

$conn = new mysqli($servername, $username, $password, $dbname, null, $socket);

if ($conn->connect_error) {
    die("Falló la conexión: " . $conn->connect_error);
}

$sql = "SELECT nombre_y_apellido, forma_de_pago, monto, fecha_de_la_transaccion, pendiente 
        FROM OFRENDAS 
        WHERE pendiente = 1 
        ORDER BY marca_temporal DESC 
        LIMIT 20";
$result = $conn->query($sql);
$data = [];
if ($result) {
    while($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
}
echo json_encode($data, JSON_PRETTY_PRINT);
?>
