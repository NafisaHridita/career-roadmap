<?php
// Browsers can preload a visited URL while you type in the address bar (Sec-Purpose: prefetch).
// That preload must not end the session, so only a real visit logs out.
$purpose = strtolower(($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ' ' . ($_SERVER['HTTP_PURPOSE'] ?? '') . ' ' . ($_SERVER['HTTP_X_MOZ'] ?? ''));
if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) {
    http_response_code(204);
    header('Cache-Control: no-store');
    exit();
}
session_start();
session_unset();
session_destroy();

header("Location: login.php");
exit();
?>
