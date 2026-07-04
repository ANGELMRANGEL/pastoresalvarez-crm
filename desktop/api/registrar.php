<?php
// --- Bloque de código de depuración ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// 1. Incluir la conexión a la base de datos
require_once '../../includes/db_connection.php';
require_once '../../includes/header.php';

$hacedores = [];
$rangos_edades = [];
$vias_llegada = [];
$mensaje = '';
$page_title = 'Registro de Alcance';

try {
    // 2. Obtener la lista de hacedores desde la tabla 'almas'
    $sql_hacedores = "SELECT id, nombre, apellido FROM almas WHERE hacedor = 'si' ORDER BY nombre, apellido";
    $result_hacedores = $conn->query($sql_hacedores);
    while($row = $result_hacedores->fetch_assoc()) {
        $hacedores[] = $row;
    }

    // 3. Obtener los rangos de edades
    $sql_edades = "SELECT nombre_rango FROM rango_edades ORDER BY id";
    $result_edades = $conn->query($sql_edades);
    while($row = $result_edades->fetch_assoc()) {
        $rangos_edades[] = $row['nombre_rango'];
    }

    // 4. Obtener las vías de llegada
    $sql_vias = "SELECT nombre FROM via_llegada ORDER BY nombre";
    $result_vias = $conn->query($sql_vias);
    while($row = $result_vias->fetch_assoc()) {
        $vias_llegada[] = $row['nombre'];
    }

} catch (Exception $e) {
    // Si hay un error al cargar los datos iniciales, lo mostramos.
    $mensaje = "Error al cargar datos para el formulario: " . $e->getMessage();
}

// 5. Procesar el formulario cuando se envía
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // --- Recoger datos de la tabla ALMAS ---
    $nombre = $_POST['nombre'] ?? '';
    $apellido = $_POST['apellido'] ?? '';
    $sexo = $_POST['sexo'] ?? '';
    $telefono = $_POST['telefono'] ?? '';
    $sector = $_POST['sector'] ?? '';

    // --- Recoger datos de la tabla ALCANCE ---
    $hacedor_id = !empty($_POST['hacedor_id']) ? (int)$_POST['hacedor_id'] : null;
    $rango_edad = $_POST['rango_edad'] ?? '';
    $necesidad_inmediata = $_POST['necesidad_inmediata'] ?? '';
    $via_de_llegada = $_POST['via_de_llegada'] ?? '';

    // --- Validación del servidor ---
    if (empty($hacedor_id)) {
        $mensaje = "Error: Debes seleccionar un hacedor a cargo.";
    } else {
        // Iniciar una transacción para asegurar que ambas inserciones ocurran o ninguna
        $conn->begin_transaction();

        try {
            // 6. Insertar en la tabla `almas`
            $stmt_alma = $conn->prepare(
                "INSERT INTO almas (nombre, apellido, sexo, telefono, sector) 
                 VALUES (?, ?, ?, ?, ?)"
            );
            $stmt_alma->bind_param("sssss", $nombre, $apellido, $sexo, $telefono, $sector);
            $stmt_alma->execute();

            // 7. Obtener el ID del 'alma' recién creada
            $alma_id = $conn->insert_id;

            // 8. Insertar en la tabla `alcance`
            $estatus_inicial = 'Contactándolo';
            $stmt_alcance = $conn->prepare(
                "INSERT INTO alcance (alma_id, hacedor_id, rango_edad, fecha_ingreso, necesidad_inmediata, via_de_llegada, estatus, fecha_ultimo_estatus) 
                 VALUES (?, ?, ?, CURDATE(), ?, ?, ?, CURDATE())"
            );
            $stmt_alcance->bind_param("iissss", $alma_id, $hacedor_id, $rango_edad, $necesidad_inmediata, $via_de_llegada, $estatus_inicial);
            $stmt_alcance->execute();

            // 9. Si todo fue bien, confirmar la transacción
            $conn->commit();
            $mensaje = "¡Pez registrado y proceso de alcance iniciado exitosamente!";

        } catch (Exception $e) {
            // 10. Si algo falló, revertir la transacción
            $conn->rollback();
            $mensaje = "Error al registrar: " . $e->getMessage();
        }
    }
}

require_once 'includes/header.php';
?>

<div class="container">
    <h1>Sistema Vida</h1>
    <h2>Registro de Alcance</h2>

    <?php if (!empty($mensaje)): ?>
        <div class="mensaje <?php echo (strpos($mensaje, 'Error') === false) ? 'exito' : 'error'; ?>">
            <?php echo htmlspecialchars($mensaje); ?>
        </div>
    <?php endif; ?>

    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
        
        <h3>Datos Personales (Tabla Almas)</h3>
        <div class="form-group"><label for="nombre">Nombre:</label><input type="text" id="nombre" name="nombre" required></div>
        <div class="form-group"><label for="apellido">Apellido:</label><input type="text" id="apellido" name="apellido" required></div>
        <div class="form-group">
            <label>Sexo:</label>
            <div class="radio-group">
                <label><input type="radio" name="sexo" value="M" required> Masculino</label>
                <label><input type="radio" name="sexo" value="F"> Femenino</label>
            </div>
        </div>
        <div class="form-group"><label for="telefono">Teléfono:</label><input type="text" id="telefono" name="telefono"></div>
        
        <div class="form-group"><label for="sector">Direccion Referencial:</label><input type="text" id="sector" name="sector"></div>

        <div class="form-group">
            <label for="necesidad_inmediata">Necesidad Inmediata / Motivo de Oración:</label>
            <textarea id="necesidad_inmediata" name="necesidad_inmediata"></textarea>
        </div>

        <hr style="margin: 40px 0; border: 1px solid #eee;">

        <h3>Datos del Proceso (Tabla Alcance)</h3>
        <div class="form-group">
            <label for="hacedor_id">Hacedor a cargo:</label>
            <select id="hacedor_id" name="hacedor_id" required>
                <option value="">-- Seleccione un Hacedor --</option>
                <?php foreach ($hacedores as $hacedor): ?>
                    <option value="<?php echo htmlspecialchars($hacedor['id']); ?>">
                        <?php echo htmlspecialchars($hacedor['nombre'] . ' ' . $hacedor['apellido']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="rango_edad">Rango de Edad:</label>
            <select id="rango_edad" name="rango_edad" required>
                <option value="">-- Seleccione un rango --</option>
                <?php foreach ($rangos_edades as $rango): ?>
                    <option value="<?php echo htmlspecialchars($rango); ?>">
                        <?php echo htmlspecialchars($rango); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="via_de_llegada">Vía de Llegada:</label>
            <select id="via_de_llegada" name="via_de_llegada" required>
                <option value="">-- Seleccione una Vía --</option>
                <?php foreach ($vias_llegada as $via): ?>
                    <option value="<?php echo htmlspecialchars($via); ?>">
                        <?php echo htmlspecialchars($via); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit">Registrar e Iniciar Proceso</button>
    </form>
</div>

<?php
require_once '../../includes/footer.php';
$conn->close();
?>