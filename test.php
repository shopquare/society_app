<?php
// /society_app/test.php — CLI diagnostic only
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}
require_once 'vendor/autoload.php';

if (class_exists('Minishlink\WebPush\WebPush')) {
    echo "Success: minishlink/web-push is installed and loaded properly!";
} else {
    echo "Error: The library classes were not found.";
}
?>