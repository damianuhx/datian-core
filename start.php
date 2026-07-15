<?php

ob_start();
include_once __DIR__ . '/context.php';
$datian =& datian_bootstrap();
$projectRoot = $datian['config']['paths']['project'] ?? getcwd();
datian_configure_paths((string) $projectRoot);
chdir(datian_path('project'));

$datian['runtime']['microtime'] = microtime(true);
error_reporting(E_ALL);

$envPath = datian_path('env');
if ($envPath !== '' && is_readable($envPath)) {
    include_once $envPath;
}

date_default_timezone_set('UTC');
ini_set('display_errors', defined('DEBUG') && DEBUG ? '1' : '0');

foreach (datian_path_roots('settings') as $settingsRoot) {
    foreach (glob($settingsRoot . '/*.php') ?: [] as $filename) {
        include_once $filename;
    }
}
datian_configure_paths((string) $projectRoot);

include_once __DIR__ . '/helper.php';
include_once __DIR__ . '/crud.php';

$bootstrapPath = datian_path('bootstrap');
if ($bootstrapPath !== '' && is_readable($bootstrapPath)) {
    include_once $bootstrapPath;
}
datian_configure_paths((string) $projectRoot);

$cors = is_array($datian['config']['cors'] ?? null) ? $datian['config']['cors'] : [];
header('Access-Control-Allow-Origin: ' . ($cors['origin'] ?? '*'));
header('Access-Control-Allow-Methods: ' . ($cors['methods'] ?? '*'));
header('Access-Control-Allow-Headers: ' . ($cors['headers'] ?? '*'));

$datian['response'] = datian_default_response();
$datian['request']['path'] = $_SERVER['REQUEST_URI'] ?? '/';
$requestPath = $datian['request']['path'];

$beforeRequest = datian_callback('before_request');
if ($beforeRequest) {
    $beforeRequest($datian);
}

$pathParts = explode('?', $requestPath, 2)[0];
$pathParts = explode('//', $pathParts, 2);
$datian['request']['paras'] = isset($pathParts[1]) && $pathParts[1] !== ''
    ? array_map('rawurldecode', explode('/', $pathParts[1]))
    : [];

$routePath = $pathParts[0];
$basePath = defined('PATH') ? (string) PATH : '';
$routePath = substr($routePath, strlen($basePath) + 1);
$routePath = trim((string) $routePath, '/');
$datian['request']['method'] = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (defined('DEBUG') && DEBUG) {
    $datian['response']['log']['method'] = $datian['request']['method'];
    $datian['response']['log']['input'] = file_get_contents('php://input');
}

if ($datian['request']['method'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$datian['request']['user'] = get_user();
$authorizeRequest = datian_callback('authorize_request');
if ($authorizeRequest && $authorizeRequest($routePath, $datian['request']['user'], $datian) === false) {
    terminate();
}

$input = file_get_contents('php://input');
$datian['request']['data'] = json_decode($input, true);
$datian['route'] = [];

$routeFile = datian_resolve_file('routes', ($routePath !== '' ? $routePath : 'index') . '.php');
if ($routeFile === null) {
    $datian['response']['status'] = 404;
    warning('Route nicht gefunden.');
} else {
    include_once $routeFile;
}

terminate();

?>
