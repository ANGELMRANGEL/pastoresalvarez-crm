<?php
// app/api/cron/cron_automatic_alerts.php
// Este es el único script que debe estar en el Cron del servidor.
// Se encarga de procesar la cola de WhatsApp y disparar alertas programadas.

require_once __DIR__ . '/cron_dispatcher.php';
