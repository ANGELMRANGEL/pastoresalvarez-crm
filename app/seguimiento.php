<?php
// Cache optimizado vía .htaccess
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>Sistema Vida - Coordinaciones</title>
      <link rel="stylesheet" href="css/styles.css">
      <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <link rel="manifest" href="../manifest.json">
    <meta name="theme-color" content="#003764"/>
    <link rel="apple-touch-icon" href="../assets/images/logo192.png">
    <meta http-equiv="Cache-Control" content="public, max-age=604800">
</head>
<?php require_once 'views/inline_styles.php'; ?>

<body>

    <!-- Pull to Refresh Loader -->
    <?php require_once 'views/ptr_loader.php'; ?>

    <?php require_once 'views/login.php'; ?>

    

    <?php require_once 'views/home.php'; ?>


    <?php require_once 'views/data.php'; ?>


    <?php require_once 'views/notifications.php'; ?>


    <!-- Side Menu -->
    <?php require_once 'views/side_menu_overlay.php'; ?>

    <?php require_once 'views/side_menu.php'; ?>

    <?php require_once 'views/calendario.php'; ?>

    <?php require_once 'views/footer.php'; ?>
    <?php require_once 'views/toast_container.php'; ?>
    <?php require_once 'views/modals.php'; ?>
    <?php require_once 'views/scripts.php'; ?>
</body>
</html>