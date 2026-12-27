<?php
function current_user(bool $refresh = false): ?array
{
    static $user = false;
    if ($refresh) $user = false;
    if ($user !== false) return $user;
    if (empty($_SESSION['uid'])) try_remember_login();
    if (empty($_SESSION['uid'])) return $user = null;
    $user = qone("SELECT u.*, r.code AS role_code, r.name AS role_name, d.name AS department
                  FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN departments d ON d.id=u.department_id WHERE u.id=?", [$_SESSION['uid']]);
    if (!$user || $user['status'] !== 'active') { logout_user(); return $user = null; }
    $user['permissions'] = array_column(qall('SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=?', [$user['role_id']]), 'code');
    $user['blacklist'] = active_blacklist((int)$user['id']);
    return $user;
}
function uid(): int { return (int)($_SESSION['uid'] ?? 0); }
function can(string $perm): bool
{
    $u = current_user();
    return $u && in_array($perm, $u['permissions'], true);
}
function can_any(array $perms): bool { foreach ($perms as $p) if (can($p)) return true; return false; }
function require_login(): array
{
    $u = current_user();
    if (!$u) { flash('info', 'Please sign in to continue.'); redirect('login.php'); }
    return $u;
}
function require_perm(string ...$perms): array
{
    $u = require_login();
    if (!can_any($perms)) {
        http_response_code(403);
        $page_title = 'Access denied';
        include __DIR__ . '/header.php';
        echo '<div class="card empty"><h2>Access denied</h2><p>Your role does not have permission to open this page.</p><a class="btn" href="' . e(url('index.php')) . '">Go to my home page</a></div>';
        include __DIR__ . '/footer.php';
        exit;
    }
    return $u;
}
function active_blacklist(int $uid): ?array
{
    return qone('SELECT * FROM blacklist WHERE user_id=? AND removed_at IS NULL AND (until_date IS NULL OR until_date >= CURDATE()) ORDER BY id DESC LIMIT 1', [$uid]);
}
function attempt_login(string $login, string $password, bool $remember): ?string
{
    $u = qone('SELECT * FROM users WHERE email=? OR staff_no=?', [trim($login), strtoupper(trim($login))]);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        audit('login.failed', 'User', trim($login), 'Invalid credentials', $u['id'] ?? null);
        return 'Incorrect staff ID / email or password.';
    }
    if ($u['status'] !== 'active') return 'This account has been deactivated. Please contact the super admin.';
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    q('UPDATE users SET last_login_at=NOW() WHERE id=?', [$u['id']]);
    if ($remember) {
        $token = bin2hex(random_bytes(24));
        q('UPDATE users SET remember_token=? WHERE id=?', [hash('sha256', $token), $u['id']]);
        setcookie('bookinn_remember', $u['id'] . ':' . $token, ['expires' => time() + 60 * 60 * 24 * 30, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    }
    audit('login', 'User', $u['staff_no'], 'Signed in', (int)$u['id']);
    current_user(true); // reload so the landing page is chosen with this user's permissions
    return null;
}
function try_remember_login(): void
{
    $c = $_COOKIE['bookinn_remember'] ?? '';
    if (!$c || strpos($c, ':') === false) return;
    [$id, $token] = explode(':', $c, 2);
    $u = qone("SELECT id, remember_token FROM users WHERE id=? AND status='active'", [(int)$id]);
    if ($u && $u['remember_token'] && hash_equals($u['remember_token'], hash('sha256', $token))) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        q('UPDATE users SET last_login_at=NOW() WHERE id=?', [$u['id']]);
    }
}
function logout_user(): void
{
    if (!empty($_SESSION['uid'])) q('UPDATE users SET remember_token=NULL WHERE id=?', [$_SESSION['uid']]);
    setcookie('bookinn_remember', '', ['expires' => time() - 3600, 'path' => '/']);
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
}
/** Landing page for the signed-in user, based on permissions. */
function home_path(): string
{
    if (can('calendar.view')) return 'staff/home.php';
    if (can('dashboard.view')) return 'admin/dashboard.php';
    if (can('user.manage')) return 'super/users.php';
    if (can('report.view')) return 'reports/summary.php';
    return 'profile.php';
}
