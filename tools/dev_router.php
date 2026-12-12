<?php
// Sessions last 8 hours of inactivity and use their own folder, so another app's
// 24-minute session cleanup in the shared temp folder cannot log users out.
$sessionDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'career_roadmap_sessions';
if (!is_dir($sessionDir)) @mkdir($sessionDir, 0700, true);
if (is_dir($sessionDir) && is_writable($sessionDir)) ini_set('session.save_path', $sessionDir);
ini_set('session.gc_maxlifetime', '28800');

$requestPath = rawurldecode((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
if (preg_match('~(?:^|/)\.(?:env(?:\..*)?|git)(?:/|$)~i', $requestPath)) {
    http_response_code(404);
    exit;
}

$requestedFile = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . ltrim($requestPath, '/\\');
if ($requestPath !== '/' && is_file($requestedFile)) return false;

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'index.php';
?>
