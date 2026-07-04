package com.pastoresalvarez.twa;

import android.content.Context;
import android.graphics.Bitmap;
import android.os.Bundle;
import android.view.KeyEvent;
import android.view.View;
import android.webkit.CookieManager;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.ProgressBar;
import androidx.appcompat.app.AppCompatActivity;
import androidx.biometric.BiometricPrompt;
import androidx.core.content.ContextCompat;
import java.util.concurrent.Executor;

public class MainActivity extends AppCompatActivity {

    private WebView webView;
    private ProgressBar progressBar;
    private static final String BASE_URL = "https://pastoresalvarez.com";
    private BiometricPrompt biometricPrompt;
    private BiometricPrompt.PromptInfo promptInfo;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        
        // --- PERSONALIZACIÓN DE BARRAS DE SISTEMA (Compatibilidad Android 15 Edge-to-Edge) ---
        androidx.activity.EdgeToEdge.enable(this);

        setContentView(R.layout.activity_main);

        webView = findViewById(R.id.webview);
        
        // --- EVITAR FLASH BLANCO: Fondo azul inmediato ---
        webView.setBackgroundColor(android.graphics.Color.parseColor("#003764"));

        setupWebView();
        setupBiometrics();
        checkPermissions();
        
        if (savedInstanceState == null) {
            webView.loadUrl(BASE_URL);
        }
    }

    private void setupBiometrics() {
        Executor executor = ContextCompat.getMainExecutor(this);
        biometricPrompt = new BiometricPrompt(MainActivity.this,
                executor, new BiometricPrompt.AuthenticationCallback() {
            @Override
            public void onAuthenticationError(int errorCode, CharSequence errString) {
                super.onAuthenticationError(errorCode, errString);
                webView.post(() -> webView.evaluateJavascript("if(window.onBiometricError) onBiometricError('" + errString + "')", null));
            }

            @Override
            public void onAuthenticationSucceeded(BiometricPrompt.AuthenticationResult result) {
                super.onAuthenticationSucceeded(result);
                webView.post(() -> webView.evaluateJavascript("if(window.onBiometricSuccess) onBiometricSuccess()", null));
            }

            @Override
            public void onAuthenticationFailed() {
                super.onAuthenticationFailed();
            }
        });

        promptInfo = new BiometricPrompt.PromptInfo.Builder()
                .setTitle("Ingreso Biométrico")
                .setSubtitle("Usa tu huella para entrar a Red Álvarez")
                .setNegativeButtonText("Usar PIN")
                .build();
    }

    public void launchBiometricPrompt() {
        runOnUiThread(() -> biometricPrompt.authenticate(promptInfo));
    }

    @Override
    protected void onResume() {
        super.onResume();
        // Avisar a la web que la App volvió al frente para evitar que se quede "congelada"
        if (webView != null) {
            webView.post(() -> webView.evaluateJavascript("if(window.onAppResume) onAppResume()", null));
        }
    }

    private void checkPermissions() {
        if (android.os.Build.VERSION.SDK_INT >= android.os.Build.VERSION_CODES.TIRAMISU) {
            String[] permissions = {
                android.Manifest.permission.POST_NOTIFICATIONS,
                android.Manifest.permission.ACCESS_FINE_LOCATION,
                android.Manifest.permission.ACCESS_COARSE_LOCATION
            };
            
            boolean needRequest = false;
            for (String perm : permissions) {
                if (androidx.core.content.ContextCompat.checkSelfPermission(this, perm) 
                        != android.content.pm.PackageManager.PERMISSION_GRANTED) {
                    needRequest = true;
                    break;
                }
            }

            if (needRequest) {
                androidx.core.app.ActivityCompat.requestPermissions(this, permissions, 101);
            }
        } else {
            // Para versiones anteriores, solo pedimos ubicación
            String[] permissions = {
                android.Manifest.permission.ACCESS_FINE_LOCATION,
                android.Manifest.permission.ACCESS_COARSE_LOCATION
            };
            if (androidx.core.content.ContextCompat.checkSelfPermission(this, android.Manifest.permission.ACCESS_FINE_LOCATION) 
                    != android.content.pm.PackageManager.PERMISSION_GRANTED) {
                androidx.core.app.ActivityCompat.requestPermissions(this, permissions, 101);
            }
        }
    }

    private void setupWebView() {
        WebSettings settings = webView.getSettings();
        
        // --- MOTOR DE RENDIMIENTO (OPTIMIZADO) ---
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setDatabaseEnabled(true);
        settings.setGeolocationEnabled(true);
        settings.setCacheMode(WebSettings.LOAD_DEFAULT);
        
        // Aceleración y Renderizado
        settings.setRenderPriority(WebSettings.RenderPriority.HIGH);
        settings.setEnableSmoothTransition(true);
        settings.setMediaPlaybackRequiresUserGesture(false);
        
        // Gestión de Memoria (Automática en Android moderno)
        
        // --- ESTABILIZAR FUENTES Y ESCALA (Como un TWA) ---
        settings.setSupportZoom(false);
        settings.setBuiltInZoomControls(false);
        settings.setDisplayZoomControls(false);
        settings.setLoadWithOverviewMode(true);
        settings.setUseWideViewPort(true);
        settings.setTextZoom(100); // Forzar escala de texto al 100%
        
        // --- ACCESOS ---
        settings.setAllowFileAccess(true);
        settings.setAllowContentAccess(true);
        
        // Bases de datos locales (IndexedDB / WebSQL)
        String databasePath = getApplicationContext().getDir("databases", Context.MODE_PRIVATE).getPath();
        settings.setDatabasePath(databasePath);
        settings.setAllowFileAccessFromFileURLs(true);
        settings.setAllowUniversalAccessFromFileURLs(true);
        
        // Identificador Personalizado
        String originalUA = settings.getUserAgentString();
        settings.setUserAgentString(originalUA + " (RedAlvarez-Native)");

        webView.addJavascriptInterface(new WebAppInterface(this), "Android");

        // Cookies y Persistencia
        CookieManager cookieManager = CookieManager.getInstance();
        cookieManager.setAcceptCookie(true);
        cookieManager.setAcceptThirdPartyCookies(webView, true);

        webView.setWebViewClient(new WebViewClient() {
            @Override
            public void onPageFinished(WebView view, String url) {
                CookieManager.getInstance().flush();
            }

            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                String url = request.getUrl().toString();
                
                // --- MANEJO DE ENLACES EXTERNOS ---
                // Si es escuela, plataforma sion, youtube o cualquier otro dominio externo, abrir en navegador
                if (!url.contains("pastoresalvarez.com")) {
                    android.content.Intent intent = new android.content.Intent(android.content.Intent.ACTION_VIEW, android.webkit.WebResourceRequest.class.cast(request).getUrl());
                    startActivity(intent);
                    return true;
                }
                
                // Navegación interna
                return false;
            }
        });

        webView.setWebChromeClient(new WebChromeClient() {
            @Override
            public void onGeolocationPermissionsShowPrompt(String origin, android.webkit.GeolocationPermissions.Callback callback) {
                // El permiso ya fue pedido en onCreate, así que lo concedemos a la web
                callback.invoke(origin, true, false);
            }
        });
    }

    @Override
    public boolean onKeyDown(int keyCode, KeyEvent event) {
        // Control total del botón Atrás: si la WebView puede volver, vuelve.
        if (event.getAction() == KeyEvent.ACTION_DOWN) {
            switch (keyCode) {
                case KeyEvent.KEYCODE_BACK:
                    if (webView.canGoBack()) {
                        webView.goBack();
                    } else {
                        finish();
                    }
                    return true;
            }
        }
        return super.onKeyDown(keyCode, event);
    }
}
