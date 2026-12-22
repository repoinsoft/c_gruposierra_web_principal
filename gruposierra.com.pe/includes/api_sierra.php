<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!in_array($method, ['GET', 'POST', 'DELETE'], true)) {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

$rawInput = '';
if ($method === 'POST' && empty($_FILES)) {
    $rawInput = (string)file_get_contents('php://input');
}

$jsonBody = null;
$contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
if ($rawInput !== '' && stripos($contentType, 'application/json') !== false) {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $jsonBody = $decoded;
    }
}

$action = (string)($_GET['action'] ?? $_POST['action'] ?? ($jsonBody['action'] ?? ''));
$action = trim($action);

$allowedWebActions = [
    'sliders',
    'testimonios',
    'projects',
    'project_detail',
    'events',
    'submit_contact',
    'client_login',
    'admin_login',
    'list_all_content',
    'upload_testimonio',
    'delete_testimonio',
    'upload_slider',
    'delete_slider',
    'upload_portada',
    'upload_plano',
    'upload_sesenta',
    'delete_sesenta',
    'upload_modelo',
    'delete_modelo',
    'list_consultas',
    'delete_consulta',
];

$isEventosRegistro = ($action === 'inscribir');
if (!$isEventosRegistro && !in_array($action, $allowedWebActions, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Acción no válida']);
    exit;
}

$upstreamBase = $isEventosRegistro
    ? 'https://api.insoft.com.pe/sierra/b_sierra_eventos.php'
    : 'https://api.insoft.com.pe/sierra/web/api_web.php';

$query = $_GET;
if (!$isEventosRegistro && !isset($query['action']) && $action !== '') {
    $query['action'] = $action;
}
$qs = http_build_query($query);
$upstreamUrl = $qs !== '' ? ($upstreamBase . '?' . $qs) : $upstreamBase;

$headers = ['Accept: application/json'];
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if ($authHeader === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $k => $v) {
        if (strcasecmp((string)$k, 'Authorization') === 0) {
            $authHeader = (string)$v;
            break;
        }
    }
}
if ($authHeader !== '') {
    $headers[] = 'Authorization: ' . $authHeader;
}
if ($isEventosRegistro) {
    $headers[] = 'X-API-SECRET: sierra_insoft_key_access';
}

$ch = curl_init($upstreamUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 45,
    CURLOPT_CUSTOMREQUEST => $method,
]);

if ($method === 'POST') {
    if (!empty($_FILES)) {
        $postFields = $_POST;
        foreach ($_FILES as $field => $fileInfo) {
            if (is_array($fileInfo['tmp_name'])) {
                foreach ($fileInfo['tmp_name'] as $idx => $tmpPath) {
                    if (($fileInfo['error'][$idx] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file($tmpPath)) {
                        $postFields[$field . '[' . $idx . ']'] = new CURLFile(
                            $tmpPath,
                            $fileInfo['type'][$idx] ?: 'application/octet-stream',
                            $fileInfo['name'][$idx] ?: 'archivo'
                        );
                    }
                }
            } elseif (($fileInfo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file($fileInfo['tmp_name'])) {
                $postFields[$field] = new CURLFile(
                    $fileInfo['tmp_name'],
                    $fileInfo['type'] ?: 'application/octet-stream',
                    $fileInfo['name'] ?: 'archivo'
                );
            }
        }
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
    } elseif ($jsonBody !== null) {
        $headers[] = 'Content-Type: application/json; charset=utf-8';
        curl_setopt($ch, CURLOPT_POSTFIELDS, $rawInput);
    } elseif (!empty($_POST)) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($_POST));
    } elseif ($rawInput !== '') {
        if ($contentType !== '') {
            $headers[] = 'Content-Type: ' . $contentType;
        }
        curl_setopt($ch, CURLOPT_POSTFIELDS, $rawInput);
    }
}

curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

$response = curl_exec($ch);
$curlErr = curl_errno($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($curlErr !== 0 || $response === false) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'No se pudo conectar con el servicio.']);
    exit;
}

$rewritten = str_replace(
    [
        'https://api.insoft.com.pe/sierra/web/',
        'https:\/\/api.insoft.com.pe\/sierra\/web\/',
    ],
    [
        '/media/',
        '\/media\/',
    ],
    (string)$response
);

http_response_code($httpCode >= 200 && $httpCode < 600 ? $httpCode : 200);
echo $rewritten;
