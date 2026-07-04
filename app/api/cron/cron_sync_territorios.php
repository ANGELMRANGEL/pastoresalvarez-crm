<?php
// app/api/cron/cron_sync_territorios.php
// Cron para sincronizar territorios de almas en las etapas alcance, acompañamiento y formación a las 12 PM.

require_once __DIR__ . '/../../../includes/db_connection.php';

// 1. Sincronizar ETAPA_ALCANCE
$conn->query("
    UPDATE ETAPA_ALCANCE t
    JOIN ALMAS a ON t.alma_id = a.alma_id
    LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
    LEFT JOIN OBREROS assigned_o ON t.cedula_hacedor = assigned_o.cedula
    SET t.territorio_id = COALESCE(assigned_o.territorio_id, self_o.territorio_id)
    WHERE COALESCE(assigned_o.territorio_id, self_o.territorio_id) IS NOT NULL
      AND (t.territorio_id IS NULL OR t.territorio_id != COALESCE(assigned_o.territorio_id, self_o.territorio_id))
");

// 2. Sincronizar ETAPA_ACOMPANAMIENTO
$conn->query("
    UPDATE ETAPA_ACOMPANAMIENTO t
    JOIN ALMAS a ON t.alma_id = a.alma_id
    LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
    LEFT JOIN OBREROS assigned_o ON t.cedula_acompanante = assigned_o.cedula
    SET t.territorio_id = COALESCE(assigned_o.territorio_id, self_o.territorio_id)
    WHERE COALESCE(assigned_o.territorio_id, self_o.territorio_id) IS NOT NULL
      AND (t.territorio_id IS NULL OR t.territorio_id != COALESCE(assigned_o.territorio_id, self_o.territorio_id))
");

// 3. Sincronizar ETAPA_FORMACION
$conn->query("
    UPDATE ETAPA_FORMACION t
    JOIN ALMAS a ON t.alma_id = a.alma_id
    LEFT JOIN OBREROS self_o ON a.cedula = self_o.cedula
    LEFT JOIN OBREROS assigned_o ON t.cedula_mentor = assigned_o.cedula
    SET t.territorio_id = COALESCE(assigned_o.territorio_id, self_o.territorio_id)
    WHERE COALESCE(assigned_o.territorio_id, self_o.territorio_id) IS NOT NULL
      AND (t.territorio_id IS NULL OR t.territorio_id != COALESCE(assigned_o.territorio_id, self_o.territorio_id))
");

echo "Sincronización de territorios completada.";
?>
