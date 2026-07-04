<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title ?? 'Sistema Vida'; ?></title>
    <link rel="stylesheet" href="/assets/css/styles.css">
    <link href="https://fonts.googleapis.com/css2?family=Jersey+10&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans:wght@400;700&display=swap" rel="stylesheet">
    <link rel="apple-touch-icon" href="/assets/images/apple-touch-icon.png">
    <link rel="manifest" href="/assets/icons/manifest.json">
    <style>
        body {
            opacity: 0;
            transition: opacity 0.1s ease-in-out;
        }
        body.fade-in {
            opacity: 1;
        }
    </style>
</head>
<body>
<script>
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(function() {
    document.body.classList.add('fade-in');
}, 10);

    const links = document.querySelectorAll('a:not([href^="#"]):not([href^="javascript:"]):not([target="_blank"])');
    links.forEach(link => {
        link.addEventListener('click', e => {
            const href = link.getAttribute('href');
            if (href && !href.startsWith('mailto:')) {
                e.preventDefault();
                document.body.classList.remove('fade-in');
                setTimeout(() => {
                    window.location.href = href;
                }, 100);
            }
        });
    });
});
</script>