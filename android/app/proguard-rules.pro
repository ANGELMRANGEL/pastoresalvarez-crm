# Reglas de ProGuard para proteger el código de la App Nativa
# Mantenemos las clases de la WebView e interfaces de JS por seguridad

-keepattributes EnclosingMethod
-keepattributes InnerClasses
-keepattributes Signature
-keepattributes *Annotation*

-keepclassmembers class com.pastoresalvarez.twa.WebAppInterface {
    <methods>;
}

-keepclassmembers class * extends android.webkit.WebViewClient {
    <methods>;
}

-keepclassmembers class * extends android.webkit.WebChromeClient {
    <methods>;
}
