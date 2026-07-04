<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

// Roles permitidos
$allowed_roles = ['Admin', 'Pastor'];
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("location: dashboard.php");
    exit;
}

require_once '../includes/sidebar.php';
?>
    <style>
        .container--compact {
            width: 95%;
            max-width: 1000px;
            margin: 20px auto;
            padding: 30px;
            background-color: var(--color-blanco);
            border-radius: 12px;
            box-shadow: var(--sombra-contenedor);
            min-height: 85vh;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            position: relative;
        }

        .page-title-container {
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
        }

        .page-title-container h1 {
            font-size: 2rem;
            color: var(--color-primario);
            margin: 0;
            font-weight: 300;
        }

        /* Estilos del Formulario */
        .report-form {
            display: flex;
            flex-direction: column;
            gap: 25px;
        }

        .form-section-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--color-primario);
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-row {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }

        .form-group {
            flex: 1;
            min-width: 200px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group label {
            font-weight: 600;
            font-size: 0.9rem;
            color: var(--color-texto);
        }

        .form-control {
            padding: 12px;
            border: 1px solid var(--color-borde);
            border-radius: 6px;
            font-size: 1rem;
            transition: border-color 0.2s, box-shadow 0.2s;
            width: 100%;
            box-sizing: border-box;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--color-primario);
            box-shadow: 0 0 0 3px rgba(38, 101, 174, 0.1);
        }

        .btn-generate {
            background-color: var(--color-primario);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 8px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s, transform 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-top: 10px;
        }

        .btn-generate:hover {
            background-color: var(--color-primario-hover);
            transform: translateY(-2px);
        }

        /* Estilos específicos de sección */
        .period-container {
            display: flex;
            gap: 20px;
        }
        
        .period-box {
            flex: 1;
            background: linear-gradient(122deg, #d6efff 0%, #c8e7faff 100%);
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
            border: 1px solid #b7e2ff;
        }
        
        .period-box.current {
            background: linear-gradient(122deg, #c2e0eb 0%, #b7e2ff 100%);
            border: 1px solid #0056b3;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
        }

        @media (max-width: 768px) {
            .period-container {
                flex-direction: column;
            }
        }
        /* Toast Styles */
        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 1055; display: flex; flex-direction: column; gap: 10px; }
        .toast { background-color: #333; color: #fff; padding: 15px 20px; border-radius: 5px; box-shadow: 0 2px 10px rgba(0,0,0,0.2); opacity: 0; transition: opacity 0.3s, transform 0.3s; transform: translateY(-20px); }
        .toast.show { opacity: 1; transform: translateY(0); }
        .toast.exito { background-color: #28a745; }
        .toast.error { background-color: #dc3545; }
        .toast.info { background-color: #17a2b8; }
    </style>

<div class="container container--compact">
    <div class="page-header">
        <a href="dashboard.php" class="btn-back">⬅</a>
        <div class="page-title-container">
            <h1>GENERADOR DE REPORTES</h1>
        </div>
    </div>

    <form id="reportForm" action="" method="GET" target="_blank" class="report-form">
        <input type="hidden" name="ant_inicio" id="hidden_ant_inicio">
        <input type="hidden" name="ant_fin" id="hidden_ant_fin">
        <input type="hidden" name="act_inicio" id="hidden_act_inicio">
        <input type="hidden" name="act_fin" id="hidden_act_fin">

        <div class="form-row">
            <div class="form-group">
                <label for="tipo_reporte">1. Tipo de Reporte</label>
                <select class="form-control" id="tipo_reporte" required>
                    <option value="" selected disabled>-- Seleccione una opción --</option>
                    <option value="alcance">🐠 Reporte de Alcance</option>
                    <option value="acompanamiento">🐑 Reporte de Acompañamiento</option>
                    <option value="formacion">🦅 Reporte de Formación</option>
                </select>
            </div>

            <div class="form-group">
                <label for="filtro_edad">2. Filtro de Población</label>
                <select class="form-control" name="filtro_edad" id="filtro_edad" required>
                    <option value="red">Toda la Red (General)</option>
                    <option value="reforma">Reforma (Jóvenes)</option>
                    <option value="kids">Reforma Kids (Niños)</option>
                </select>
            </div>
        </div>

        <div class="period-container">
            <div class="period-box">
                <div class="form-section-title" style="color: #003764;">3. Periodo Anterior</div>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Desde el Mes:</label>
                    <input type="month" id="input_ant_inicio" class="form-control" max="<?php echo date('Y-m'); ?>" required>
                </div>
                <div class="form-group">
                    <label>Hasta el Mes:</label>
                    <input type="month" id="input_ant_fin" class="form-control" max="<?php echo date('Y-m'); ?>" required>
                </div>
            </div>

            <div class="period-box current">
                <div class="form-section-title" style="color: #003764;">4. Periodo Actual</div>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Desde el Mes:</label>
                    <input type="month" id="input_act_inicio" class="form-control" max="<?php echo date('Y-m'); ?>" required>
                </div>
                <div class="form-group">
                    <label>Hasta el Mes:</label>
                    <input type="month" id="input_act_fin" class="form-control" max="<?php echo date('Y-m'); ?>" required>
                </div>
            </div>
        </div>

        <button type="button" onclick="generarReporte()" class="btn-generate">
            Generar y Descargar Excel
        </button>
    </form>
    <div id="toast-container"></div>
</div>

<script>
    // Función auxiliar para obtener el último día del mes
    function getUltimoDiaDelMes(anio, mes) {
        // En JS, el día 0 del siguiente mes es el último día del actual
        return new Date(anio, mes, 0).getDate();
    }

    function showToast(message, type = 'info') {
        let container = document.getElementById('toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toast-container';
            container.className = 'toast-container';
            document.body.appendChild(container);
        }
        const toast = document.createElement('div');
        toast.className = `toast ${type} show`;
        toast.textContent = message;
        container.appendChild(toast);
        setTimeout(() => { toast.classList.remove('show'); toast.addEventListener('transitionend', () => toast.remove()); }, 3000);
    }

    function generarReporte() {
        const tipoSelect = document.getElementById('tipo_reporte');
        const tipo = tipoSelect.value;
        const form = document.getElementById('reportForm');

        // 1. Validar Reporte
        if (!tipo) {
            showToast("⚠️ Por favor, seleccione el TIPO DE REPORTE.", 'error');
            tipoSelect.focus();
            return;
        }

        // 2. Obtener valores de los inputs visuales (YYYY-MM)
        const antIniVal = document.getElementById('input_ant_inicio').value;
        const antFinVal = document.getElementById('input_ant_fin').value;
        const actIniVal = document.getElementById('input_act_inicio').value;
        const actFinVal = document.getElementById('input_act_fin').value;

        // Validar que se seleccionaron los meses
        if (!antIniVal || !antFinVal || !actIniVal || !actFinVal) {
            showToast("⚠️ Por favor complete todos los campos de Mes y Año.", 'error');
            return;
        }

        // 3. Convertir Meses a Fechas Completas para la BD
        // Inicio: Siempre día 01.
        // Fin: Calcular último día.

        // -- Periodo Anterior --
        document.getElementById('hidden_ant_inicio').value = antIniVal + "-01";
        
        let partsAntFin = antFinVal.split('-'); // [2025, 04]
        let ultimoDiaAnt = getUltimoDiaDelMes(partsAntFin[0], partsAntFin[1]);
        document.getElementById('hidden_ant_fin').value = antFinVal + "-" + ultimoDiaAnt;

        // -- Periodo Actual --
        document.getElementById('hidden_act_inicio').value = actIniVal + "-01";

        let partsActFin = actFinVal.split('-');
        let ultimoDiaAct = getUltimoDiaDelMes(partsActFin[0], partsActFin[1]);
        document.getElementById('hidden_act_fin').value = actFinVal + "-" + ultimoDiaAct;

        // 4. Definir URL API
        let actionUrl = "";
        switch (tipo) {
            case 'alcance': actionUrl = "../api/reporte_alcance.php"; break;
            case 'acompanamiento': actionUrl = "../api/reporte_acompanamiento.php"; break;
            case 'formacion': actionUrl = "../api/reporte_formacion.php"; break;
        }

        form.action = actionUrl;
        form.submit();
    }
</script>

<?php require_once '../includes/footer.php'; ?>