<?php
// Establecer la zona horaria y la configuración regional para nombres de meses en español
date_default_timezone_set('America/Caracas');
setlocale(LC_TIME, 'es_ES.utf8', 'es_ES', 'es');

// Incluir conexión a la base de datos centralizada
require_once '../includes/db_connection.php';

// Función para limpiar y estandarizar números de teléfono
function format_phone_for_whatsapp($phone) {
    // 1. Limpiar: remover espacios, guiones, paréntesis, puntos y el signo '+'
    $clean_phone = preg_replace('/[^0-9]/', '', $phone);
    
    // 2. Manejar números que están en notación científica (ej. '5,73E+11')
    if (strpos($phone, 'E') !== false) {
        $clean_phone = number_format((float)$phone, 0, '', '');
    }

    // 3. Ajuste de prefijo para números venezolanos comunes (414xxxxxxx, 212xxxxxxx)
    if (preg_match('/^(412|414|416|424|426|212|243)[0-9]{7}$/', $clean_phone) && strlen($clean_phone) == 10) {
        return '58' . $clean_phone; // Añadir código de país (58)
    }
    
    // 4. Si comienza con '0', quitarlo
    if (substr($clean_phone, 0, 1) === '0' && strlen($clean_phone) > 10) {
        $clean_phone = substr($clean_phone, 1);
    }
    
    // 5. Devolver el número limpio si parece un formato internacional con código de país
    if (preg_match('/^\d{10,15}$/', $clean_phone)) {
        return $clean_phone; 
    }

    return '';
}

// Función para calcular la edad (años cumplidos)
function calculate_age($birthdate, $current_year, $current_month, $current_day) {
    if (empty($birthdate) || $birthdate === '0000-00-00') {
        return 'N/D';
    }
    
    $birth_ts = strtotime($birthdate);
    $birth_year = date('Y', $birth_ts);
    $birth_month = date('m', $birth_ts);
    $birth_day = date('d', $birth_ts);
    
    $age = $current_year - $birth_year;
    
    // Ajustar si aún no ha cumplido años este mes/día
    if ($current_month < $birth_month || ($current_month == $birth_month && $current_day < $birth_day)) {
        $age--;
    }
    
    // La edad debe ser al menos 0 si la fecha de nacimiento es en el futuro (que no debería ocurrir)
    return max(0, $age);
}

// --- Lógica del Calendario PHP ---
$current_day = (int)date('d');
$current_month_num = (int)date('m');
$current_year_num = (int)date('Y');

// 1. Determinar el mes y año a mostrar (navegación o actual por defecto)
$month = isset($_GET['month']) ? (int)$_GET['month'] : $current_month_num;
$year = isset($_GET['year']) ? (int)$_GET['year'] : $current_year_num;

// 2. Ajustar mes y año para la navegación
if ($month < 1) { $month = 12; $year--; } elseif ($month > 12) { $month = 1; $year++; }
$prev_month = $month - 1; $prev_year = $year;
$next_month = $month + 1; $next_year = $year;
if ($prev_month < 1) { $prev_month = 12; $prev_year--; }
if ($next_month > 12) { $next_month = 1; $next_year++; }

// 3. Obtener datos del mes
$firstDayOfMonth = date('w', mktime(0, 0, 0, $month, 1, $year)); // 0 (Dom) a 6 (Sáb)
$numDays = date('t', mktime(0, 0, 0, $month, 1, $year));
$monthName = ucfirst(strftime('%B', mktime(0, 0, 0, $month, 1, $year))); 

// 4. Consultar los cumpleaños para el mes actual, incluyendo el rango_edad_id
$sql = "SELECT DATE_FORMAT(fecha_nacimiento, '%d') AS dia_cumple, nombre, apellido, telefono, fecha_nacimiento, rango_edad_id,
        CONCAT(SUBSTRING_INDEX(nombre, ' ', 1), IF(LOCATE(' ', nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(nombre, LOCATE(' ', nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(apellido, ' ', 2), SUBSTRING_INDEX(apellido, ' ', 1))) AS nombre_completo 
        FROM ALMAS 
        WHERE DATE_FORMAT(fecha_nacimiento, '%m') = ? 
        AND fecha_nacimiento IS NOT NULL 
        ORDER BY dia_cumple ASC";
        
$stmt = $conn->prepare($sql);
$month_padded = str_pad($month, 2, '0', STR_PAD_LEFT);
$stmt->bind_param("s", $month_padded);
$stmt->execute();
$result = $stmt->get_result();

$birthdays = [];
while ($row = $result->fetch_assoc()) {
    $day = (int)$row['dia_cumple'];
    $rango_id = (int)$row['rango_edad_id']; // Capturamos el rango ID

    // Extraer solo el primer nombre y el primer apellido
    $first_name = explode(' ', trim($row['nombre']))[0];
    $first_apellido_parts = explode(' ', trim($row['apellido']));
    $first_apellido = $first_apellido_parts[0];
    $full_name_short = htmlspecialchars($row['nombre_completo']);

    // Calcular edad
    $age = calculate_age($row['fecha_nacimiento'], $year, $month, $day);

    // Generar link de WhatsApp
    $whatsapp_link = '';
    $phone = trim($row['telefono']);
    if (!empty($phone) && strtolower($phone) != 'no tiene' && !preg_match('/^(\-|\s*)$/', $phone)) {
        $clean_phone = format_phone_for_whatsapp($phone);
        if (!empty($clean_phone)) {
            $message = urlencode("¡Feliz cumpleaños, $first_name! Que Dios te bendiga grandemente en este nuevo año de vida. 🎂");
            $whatsapp_link = "https://wa.me/{$clean_phone}?text={$message}";
        }
    }

    if (!isset($birthdays[$day])) {
        $birthdays[$day] = ['people' => [], 'rango_ids' => []]; // Inicializar para personas y rangos
    }
    
    // Almacenar el rango_id para aplicar la clase de color
    $birthdays[$day]['rango_ids'][] = $rango_id;
    
    // Almacenar todos los datos necesarios para la modal
    $birthdays[$day]['people'][] = [
        'name' => $full_name_short,
        'first_name' => htmlspecialchars($first_name),
        'apellido' => htmlspecialchars($first_apellido),
        'age' => $age,
        'whatsapp_link' => $whatsapp_link
    ];
}
$stmt->close();
$conn->close();

// Definición de las rutas de las imágenes para usar en CSS
$whatsapp_icon_svg_path = '../assets/images/wicon.svg';
$banner_image_path = '../assets/images/cumples.png';

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🎉 Calendario de Cumpleaños: <?php echo $monthName . ' ' . $year; ?></title>
    
    <style>
        /* --- Estilos CSS --- */
        :root {
            --primary-color: #0d47a1; 
            --secondary-color: #1565c0; 
            --accent-color: #64b5f6; 
            --gradient-main: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            --shadow-deep: 0 10px 20px rgba(0, 0, 0, 0.25);
            
            --birthday-color-adult: #ffb74d; /* Naranja base */
            --birthday-cell-gradient-adult: linear-gradient(145deg, #ffd180 0%, #ff9800 100%);
            --birthday-cell-shadow: inset 0 0 10px rgba(0, 0, 0, 0.2), 0 5px 10px rgba(0, 0, 0, 0.1);

            /* NUEVO: Colores Juveniles (Azul Juvenil) */
            --birthday-color-youth: #2196f3;
            --birthday-cell-gradient-youth: linear-gradient(145deg, #90caf9 0%, #2196f3 100%);
            --birthday-cell-shadow-youth: inset 0 0 10px rgba(0, 0, 0, 0.2), 0 5px 10px rgba(0, 0, 0, 0.1);

            --whatsapp-color: #25d366; 
            --whatsapp-icon-url: url('<?php echo $whatsapp_icon_svg_path; ?>'); 
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(45deg, #e3f2fd, #bbdefb);
            display: flex;
            justify-content: center;
            align-items: center;
            flex-direction: column; 
            min-height: 100vh;
            margin: 0;
            padding: 10px; 
            color: #333;
            box-sizing: border-box; 
            transform: translateY(-5%);
        }

        /* Clase para bloquear el scroll del body */
        body.modal-open {
            overflow: hidden;
            position: fixed;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0; 
        }

        /* --- Estilos del Banner --- */
        .banner-container {
            width: 100%;
            max-width: 900px; 
            text-align: center;
            margin-bottom: 10px; 
        }
        
        .banner-container img {
            width: 88%;
            height: auto;
            max-width: 350px; 
            border-radius: 10px;
        }
        
        .calendar-container {
            width: 100%;
            max-width: 900px;
            background: #ffffff;
            border-radius: 20px;
            box-shadow: var(--shadow-deep);
            overflow: hidden;
            max-height: calc(100vh - 20px); 
            display: flex;
            flex-direction: column;
        }
        
        /* Header y Navegación (sin cambios) */
        .header {
            background: var(--gradient-main);
            color: white;
            padding: 15px 20px; 
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .header h2 {
            margin: 0;
            font-weight: 600;
            font-size: 1.5em; 
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.2);
        }

        .nav-link {
            color: white;
            text-decoration: none;
            font-size: 20px; 
            width: 35px;
            height: 35px;
            display: flex;
            justify-content: center;
            align-items: center;
            border-radius: 50%;
            background-color: rgba(255, 255, 255, 0.1);
            box-shadow: inset 0 0 5px rgba(0, 0, 0, 0.3), 0 2px 5px rgba(0, 0, 0, 0.2);
        }
        
        /* Grid y Celdas */
        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 1px;
            background-color: #e0e0e0; 
            flex-grow: 1; 
        }

        .day-header {
            background-color: var(--accent-color);
            color: white;
            text-align: center;
            padding: 8px 3px; 
            font-weight: 700;
            font-size: 11px; 
            text-transform: uppercase;
        }
        
        .calendar-cell {
            min-height: 70px; 
            background-color: #f5f5f5;
            padding: 3px; 
            position: relative;
            box-shadow: inset 0 0 5px rgba(0, 0, 0, 0.05); 
            display: flex;
            flex-direction: column;
            cursor: pointer; 
            transition: all 0.2s; 
        }
        
        /* Estilo de cumpleaños Adulto (Naranja 3D) */
        .has-birthday-adult {
            background: var(--birthday-cell-gradient-adult) !important;
            box-shadow: var(--birthday-cell-shadow);
        }

        /* NUEVO: Estilo de cumpleaños JUVENIL (Azul 3D) */
        .has-birthday-youth {
            background: var(--birthday-cell-gradient-youth) !important;
            box-shadow: var(--birthday-cell-shadow-youth);
        }

        /* Marcador de Hoy */
        .today {
            border: 2px solid var(--whatsapp-color); 
            box-shadow: 0 0 8px rgba(37, 211, 102, 0.5);
        }
        
        .day-number {
            font-size: 1.2em; 
            font-weight: 700;
            color: #757575;
            text-align: right;
            margin-bottom: 2px;
        }
        
        /* Contador de Cumpleaños integrado (sin cambios) */
        .integrated-counter {
            position: absolute;
            bottom: 3px;
            right: 3px;
            color: white;
            padding: 3px 6px;
            border-radius: 4px;
            font-size: 16px;
            font-weight: 700;
            line-height: 1;
            z-index: 5;
        }

        /* --- MODAL Y OTROS ESTILOS MODAL (sin cambios) --- */
        .modal {
            display: none; 
            position: fixed;
            z-index: 100;
            left: 0;
            top: 0; 
            width: 100%;
            height: 100vh; 
            overflow: hidden; 
            background-color: rgba(0, 0, 0, 0.7); 
            backdrop-filter: blur(5px);
            align-items: center; 
            justify-content: center;
        }

        .modal-content {
            background: #ffffff;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 15px 25px rgba(0, 0, 0, 0.5);
            width: 85%;
            max-width: 400px;
            position: relative;
            transform: scale(0.9);
            animation: modal-open 0.3s forwards;
            max-height: 90vh; 
            overflow-y: auto; 
        }
        
        @keyframes modal-open {
            to { transform: scale(1); opacity: 1; }
        }

        .modal-header {
            background: var(--gradient-main);
            color: white;
            padding: 10px 15px;
            margin: -20px -20px 20px -20px;
            border-top-left-radius: 12px;
            border-top-right-radius: 12px;
            font-size: 1.2em;
            font-weight: 600;
        }

        .close-btn {
            color: white;
            float: right;
            font-size: 28px;
            font-weight: bold;
            transition: color 0.2s;
            text-shadow: none;
        }

        .close-btn:hover,
        .close-btn:focus {
            color: var(--birthday-color-adult);
            text-decoration: none;
            cursor: pointer;
        }

        .modal-list-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #eee;
            font-size: 15px;
        }
        
        .modal-name-age {
            font-weight: 600;
            color: var(--primary-color);
        }

        .modal-age {
            font-weight: 400;
            color: #666;
            margin-left: 10px;
            font-size: 0.9em;
        }

        /* Botón WhatsApp en Modal (sin cambios) */
        .whatsapp-modal-btn {
            background-color: var(--whatsapp-color);
            color: white;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            display: flex;
            justify-content: center;
            align-items: center;
            text-decoration: none;
            margin-left: 10px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.3);
            flex-shrink: 0;
            
            background-image: var(--whatsapp-icon-url);
            background-size: 60%;
            background-repeat: no-repeat;
            background-position: center;
        }

        /* --- Media Query para Escritorio (sin cambios) --- */
        @media (min-width: 769px) {
            .header h2 { font-size: 1.8em; }
            .nav-link { width: 40px; height: 40px; font-size: 24px; }
            .calendar-cell { min-height: 100px; padding: 5px; }
            .day-number { font-size: 1.5em; margin-bottom: 5px; }
            .day-header { font-size: 14px; padding: 10px 5px; }
            .modal-content { max-width: 500px; }
        }
    </style>
</head>
<body>

<div class="banner-container">
    <img src="<?php echo $banner_image_path; ?>" alt="Banner de Cumpleaños">
</div>

<div class="calendar-container">
    <div class="header">
        <a href="?month=<?php echo $prev_month; ?>&year=<?php echo $prev_year; ?>" class="nav-link" aria-label="Mes Anterior">
            &#10094;
        </a>
        
        <h2><?php echo $monthName . ' ' . $year; ?></h2>
        
        <a href="?month=<?php echo $next_month; ?>&year=<?php echo $next_year; ?>" class="nav-link" aria-label="Mes Siguiente">
            &#10095;
        </a>
    </div>

    <div class="calendar-grid">
        <?php
        // 5. Generar encabezados de días de la semana (Domingo primero)
        $dayNames = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
        foreach ($dayNames as $day) {
            echo '<div class="day-header">' . $day . '</div>';
        }

        // 6. Días vacíos al principio del mes
        for ($i = 0; $i < $firstDayOfMonth; $i++) {
            echo '<div class="calendar-cell empty-cell"></div>';
        }

        // 7. Días del mes con contador de cumpleaños y estilo por rango
        for ($day = 1; $day <= $numDays; $day++) {
            
            $isToday = ($day == $current_day && $month == $current_month_num && $year == $current_year_num) ? ' today' : '';
            $hasBirthday = isset($birthdays[$day]);
            
            $birthdayClass = '';
            $rango_data = $hasBirthday ? $birthdays[$day]['rango_ids'] : [];

            // Determinar la clase de estilo (Adulto por defecto o Juvenil)
            if ($hasBirthday) {
                // Verificar si al menos una persona en este día es Rango 2, 3 o 4 (Juvenil)
                $is_youth = false;
                foreach ($rango_data as $rango_id) {
                    if (in_array($rango_id, [2, 3, 4])) {
                        $is_youth = true;
                        break;
                    }
                }
                $birthdayClass = $is_youth ? ' has-birthday-youth' : ' has-birthday-adult';
            }
            
            $cellClass = 'calendar-cell' . $isToday . $birthdayClass;
            
            // Atributo data- para pasar los datos de cumpleaños al JavaScript
            $data_birthdays = $hasBirthday ? htmlspecialchars(json_encode($birthdays[$day]['people'])) : '';
            
            echo '<div class="' . $cellClass . '" data-day="' . $day . '" data-monthname="' . $monthName . '" data-birthdays="' . $data_birthdays . '">';
            echo '<span class="day-number">' . $day . '</span>';
            
            // Integrar el contador en la esquina inferior derecha
            if ($hasBirthday) {
                $count = count($birthdays[$day]['people']);
                echo '<div class="integrated-counter">🎂 ' . $count . '</div>';
            }

            echo '</div>'; // Cierra .calendar-cell
        }

        // 8. Días vacíos al final del mes
        $totalCells = $firstDayOfMonth + $numDays;
        $remainingCells = (ceil($totalCells / 7) * 7) - $totalCells;
        
        for ($i = 0; $i < $remainingCells; $i++) {
             echo '<div class="calendar-cell empty-cell"></div>';
        }
        ?>
    </div>
</div>

<div id="birthday-modal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="close-btn" onclick="closeModal()">&times;</span>
            <span id="modal-title">Cumpleañeros</span>
        </div>
        <div id="modal-body">
            </div>
    </div>
</div>

<script>
    // --- Lógica JavaScript para la Modal y Control de Scroll ---

    const modal = document.getElementById('birthday-modal');
    const modalBody = document.getElementById('modal-body');
    const modalTitle = document.getElementById('modal-title');
    const body = document.body;
    
    // Función para abrir la modal
    function openModal(day, monthName, birthdaysData) {
        modalTitle.innerHTML = `🎂 Cumpleañeros del ${day} de ${monthName}`;
        modalBody.innerHTML = ''; 
        
        let listHTML = '';

        if (birthdaysData.length === 0) {
            listHTML = '<p style="text-align: center; color: #999;">No hay cumpleañeros para este día.</p>';
        } else {
            birthdaysData.forEach(person => {
                const ageText = person.age !== 'N/D' ? `(${person.age} años)` : '';
                const whatsappButton = person.whatsapp_link 
                    ? `<a href="${person.whatsapp_link}" class="whatsapp-modal-btn" target="_blank" title="Felicitar a ${person.first_name}"></a>`
                    : '<span class="modal-age"></span>'; 

                listHTML += `
                    <div class="modal-list-item">
                        <div>
                            <span class="modal-name-age">${person.first_name} ${person.apellido}</span>
                            <span class="modal-age">${ageText}</span>
                        </div>
                        ${whatsappButton}
                    </div>
                `;
            });
        }
        
        modalBody.innerHTML = listHTML;
        
        // Aplica display: flex para centrar y mostrar
        modal.style.display = 'flex'; 
        // Bloquear scroll del body
        body.classList.add('modal-open'); 
    }

    // Función para cerrar la modal
    function closeModal() {
        modal.style.display = 'none';
        // Restaurar scroll del body
        body.classList.remove('modal-open'); 
    }

    // Manejar clics en las celdas del calendario
    document.querySelectorAll('.calendar-cell').forEach(cell => {
        cell.addEventListener('click', function() {
            const birthdaysJson = this.getAttribute('data-birthdays');
            const day = this.getAttribute('data-day');
            const monthName = this.getAttribute('data-monthname');
            
            if (birthdaysJson && birthdaysJson !== '') {
                try {
                    const birthdaysData = JSON.parse(birthdaysJson);
                    // Solo abrir si hay personas en la lista
                    if (birthdaysData.length > 0) {
                        openModal(day, monthName, birthdaysData);
                    }
                } catch (e) {
                    console.error("Error al analizar datos de cumpleaños:", e);
                }
            }
        });
    });

    // Cerrar la modal si se hace clic fuera de ella o con la tecla ESC
    window.onclick = function(event) {
        if (event.target == modal) {
            closeModal();
        }
    }
    
    document.addEventListener('keydown', function(event) {
        if (event.key === "Escape" && modal.style.display === 'flex') {
            closeModal();
        }
    });
</script>

</body>
</html>