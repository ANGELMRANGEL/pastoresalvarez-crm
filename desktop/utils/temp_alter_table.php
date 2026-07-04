<?php
require_once '/Volumes/MacMini Dock/Webs/sv/includes/db_connection.php';

$sql = "ALTER TABLE OBREROS ADD COLUMN acompanante TINYINT(1) DEFAULT 0";

if ($conn->query($sql) === TRUE) {
  echo "Table OBREROS altered successfully";
} else {
  echo "Error altering table: " . $conn->error;
}

$conn->close();
?>