</div> <!-- Cierre de .content-area -->
</div> <!-- Cierre de .main-layout-container -->
<footer>
    <p>REDALVAREZ APP BY AMWEB &copy;2025</p>
</footer>
<!-- Sincronización de Notificaciones Push (Android Nativo) -->
<script>
document.addEventListener("DOMContentLoaded", function() {
    // Verificar si estamos dentro del WebView de la App Android
    if (window.Android && typeof window.Android.getFcmToken === 'function') {
        setTimeout(function() {
            const token = window.Android.getFcmToken();
            const lastToken = localStorage.getItem('last_fcm_token_v2');
            
            // Si hay un token válido y es diferente al último sincronizado
            if (token && token !== "" && token !== lastToken) {
                fetch('api/api_token.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ fcm_token: token })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        localStorage.setItem('last_fcm_token_v2', token);
                        console.log("FCM: Sincronización exitosa.");
                    }
                })
                .catch(err => console.error("FCM Error:", err));
            }
        }, 2000); // Pequeña demora para asegurar que Firebase ya obtuvo el token en la App
    }
});
</script>

</body>
</html>