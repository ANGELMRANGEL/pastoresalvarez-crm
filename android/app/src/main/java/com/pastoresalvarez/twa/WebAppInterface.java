package com.pastoresalvarez.twa;

import android.content.Context;
import android.webkit.JavascriptInterface;
import android.widget.Toast;
import com.google.firebase.messaging.FirebaseMessaging;

public class WebAppInterface {
    Context mContext;
    String fcmToken = "";

    WebAppInterface(Context c) {
        mContext = c;
        // Obtener el token de forma asíncrona al iniciar
        FirebaseMessaging.getInstance().getToken().addOnCompleteListener(task -> {
            if (task.isSuccessful()) {
                fcmToken = task.getResult();
            }
        });
    }

    /** Obtiene el token de Firebase desde el lado Web */
    @JavascriptInterface
    public String getFcmToken() {
        return fcmToken;
    }

    /** Permite a la web mostrar un toast nativo (opcional) */
    @JavascriptInterface
    public void showToast(String toast) {
        Toast.makeText(mContext, toast, Toast.LENGTH_SHORT).show();
    }

    /** Inicia la autenticación por huella/rostro nativa */
    @JavascriptInterface
    public void authenticateBiometric() {
        if (mContext instanceof MainActivity) {
            ((MainActivity) mContext).launchBiometricPrompt();
        }
    }
}
