<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

$conn = new mysqli('localhost', 'xmylirlopk_sv', 'Jesucristo8812$$$', 'xmylirlopk_sv', null, '/Applications/MAMP/tmp/mysql/mysql.sock');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$res = $conn->query("SELECT * FROM ESTATUS_DE_FORMACION");
echo "ESTATUS_DE_FORMACION:\n";
while ($row = $res->fetch_assoc()) {
    print_r($row);
}

$res2 = $conn->query("SELECT * FROM VALORACION");
echo "\nVALORACION:\n";
while ($row = $res2->fetch_assoc()) {
    print_r($row);
}
