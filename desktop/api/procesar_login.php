<?php
// Configure session cookie parameters before starting the session
$cookie_params = session_get_cookie_params();
session_set_cookie_params([
    'lifetime' => 0, // Sesión no persistente (expira al cerrar el navegador)
    'path' => '/', // Available for the entire domain
    'domain' => $cookie_params['domain'],
    'secure' => isset($_SERVER['HTTPS']), // Only send over HTTPS
    'httponly' => true, // Prevent JavaScript access
    'samesite' => 'Lax' // CSRF protection
]);

session_start();

require_once '../../includes/db_connection.php';

header('Content-Type: application/json'); // Set content type to JSON

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'];
    $pin = $_POST['pin'];

    // Usar sentencias preparadas para prevenir inyecci��n SQL
    $stmt = $conn->prepare("SELECT id, nombre_usuario, rol FROM USUARIOS WHERE nombre_usuario = ? AND pin = ?");
    $stmt->bind_param("ss", $username, $pin);
    $stmt->execute();
    $result = $stmt->get_result();

    sleep(1.5); // Add a 1.5 second delay for splash screen visibility

    if ($result->num_rows == 1) {
        // Usuario autenticado
        $user = $result->fetch_assoc();
        $_SESSION['loggedin'] = true;
        $_SESSION['userid'] = $user['id'];
        $_SESSION['username'] = $user['nombre_usuario'];
        $_SESSION['role'] = $user['rol'];

        // Return JSON success response
        echo json_encode(["success" => true, "redirect_url" => "../desktop/dashboard.php"]);
        exit;
    } else {
        // Usuario o PIN incorrecto
        echo json_encode(["success" => false, "message" => "Usuario o PIN incorrecto."]);
        exit;
    }

    $stmt->close();
    $conn->close();
} else {
    // If not a POST request, return JSON error
    echo json_encode(["success" => false, "message" => "Método de solicitud no permitido."]);
    exit;
}
?>