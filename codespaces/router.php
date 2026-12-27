<?php
// Router for PHP's built-in server in Codespaces (it ignores .htaccess files).
// Blocks private folders, then lets the server handle everything else normally.
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
if (preg_match('#^/(config|includes|database|codespaces|\.devcontainer|\.git)(/|$)#', $path) || preg_match('#^/uploads/.*\.(php|phtml|phar)$#i', $path)) {
    http_response_code(403);
    exit('Forbidden');
}
return false;
