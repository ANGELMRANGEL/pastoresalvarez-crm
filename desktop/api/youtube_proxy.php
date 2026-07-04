<?php
header('Content-Type: application/json');

// --- CONFIGURACIÓN ---
$apiKey = 'AIzaSyCHZbZVppp8_sGOcDcx0Syjjafi0HpY6cY';
// ID de la lista de reproducción "Uploads" (Subidas) del canal.
// Se obtiene reemplazando la segunda letra del Channel ID ('C') por 'U'.
// Channel ID: UCCEJ9yk2fmibSG5wZPMaRrtA -> Playlist ID: UUCEJ9yk2fmibSG5wZPMaRrtA
$playlistId = 'UUCEJ9yk2fmibSG5wZPMaRrtA'; 

$cacheFile = 'youtube_cache_v2.json'; // Cambiamos nombre para forzar actualización
$cacheTime = 3600; // 1 hora

// --- LÓGICA DE CACHÉ ---
if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < $cacheTime)) {
    // Si el caché es reciente, úsalo
    echo file_get_contents($cacheFile);
    exit;
}

// --- CONSULTA A YOUTUBE (Usando playlistItems es más preciso) ---
$url = "https://www.googleapis.com/youtube/v3/playlistItems?part=snippet&playlistId={$playlistId}&maxResults=1&key={$apiKey}";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
$response = curl_exec($ch);
curl_close($ch);

$data = json_decode($response, true);

if (isset($data['items'][0])) {
    $video = $data['items'][0];
    // En playlistItems, el ID está en snippet.resourceId.videoId
    $videoId = $video['snippet']['resourceId']['videoId'];
    
    // Obtener la miniatura de mayor resolución disponible
    $thumbnails = $video['snippet']['thumbnails'];
    $thumbnailUrl = $thumbnails['maxres']['url'] 
                 ?? $thumbnails['high']['url'] 
                 ?? $thumbnails['medium']['url'] 
                 ?? $thumbnails['default']['url'];

    $output = [
        'success' => true,
        'videoId' => $videoId,
        'title' => $video['snippet']['title'],
        'thumbnail' => $thumbnailUrl,
        'link' => "https://www.youtube.com/watch?v={$videoId}"
    ];

    // Guardar en caché
    file_put_contents($cacheFile, json_encode($output));
    echo json_encode($output);
} else {
    // Si falla (ej. cuota excedida), intenta devolver el caché viejo si existe
    if (file_exists($cacheFile)) {
        echo file_get_contents($cacheFile);
    } else {
        // Log para depuración si falla
        error_log("YouTube API Error: " . print_r($data, true));
        echo json_encode(['success' => false, 'message' => 'No se pudo obtener el video', 'debug' => $data]);
    }
}
?>