<?php
declare(strict_types=1);

$rawPath = (string)($_GET['p'] ?? '');
$rawPath = ltrim(str_replace('\\', '/', $rawPath), '/');

if (
    $rawPath === '' ||
    strpos($rawPath, "\0") !== false ||
    strpos($rawPath, '..') !== false ||
    preg_match('/[\x00-\x1f]/', $rawPath) ||
    preg_match('#(^|/)\.#', $rawPath) ||
    !preg_match('#^(inicio|testimonios|proyectos|planos|eventos)/.+\.(jpe?g|png|webp|gif|svg|avif)$#i', $rawPath, $extMatch)
) {
    http_response_code(404);
    exit;
}

$segments = array_map('rawurlencode', explode('/', $rawPath));
$upstreamUrl = 'https://api.insoft.com.pe/sierra/web/' . implode('/', $segments);

$ch = curl_init($upstreamUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_TIMEOUT => 25,
]);

$body = curl_exec($ch);
$curlErr = curl_errno($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$upstreamType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
curl_close($ch);

if ($curlErr !== 0 || $httpCode !== 200 || $body === false || $body === '') {
    http_response_code(404);
    exit;
}

$ext = strtolower($extMatch[2]);
$mimeMap = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
    'gif'  => 'image/gif',
    'svg'  => 'image/svg+xml',
    'avif' => 'image/avif',
];
$mime = $mimeMap[$ext] ?? 'application/octet-stream';
if (stripos($upstreamType, 'image/') === 0) {
    $mime = trim(explode(';', $upstreamType)[0]);
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($body));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
echo $body;
