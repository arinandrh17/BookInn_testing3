<?php
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET time_zone = '+08:00'");
        } catch (PDOException $e) {
            http_response_code(500);
            echo '<div style="font-family:sans-serif;max-width:640px;margin:60px auto;padding:24px;border:2px solid #FFC82A;border-radius:12px">'
               . '<h2>Cannot connect to the database</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>'
               . '<p>Make sure MySQL is running in Laragon and that you imported <code>database/bookinn.sql</code> in phpMyAdmin. '
               . 'Connection settings are in <code>config/config.php</code>.</p></div>';
            exit;
        }
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function qall(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function qone(string $sql, array $params = []) { $r = q($sql, $params)->fetch(); return $r === false ? null : $r; }
function qval(string $sql, array $params = []) { $r = q($sql, $params)->fetchColumn(); return $r === false ? null : $r; }
