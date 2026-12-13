<?php
declare(strict_types=1);

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// =========================================================================
// CSRF
// =========================================================================

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function csrf_is_valid(): bool
{
    $token = (string) ($_POST['_csrf'] ?? '');
    return $token !== ''
        && isset($_SESSION['csrf_token'])
        && hash_equals((string) $_SESSION['csrf_token'], $token);
}

function require_csrf(): void
{
    if (!csrf_is_valid()) {
        http_response_code(403);
        exit('Форма устарела. Обновите страницу и попробуйте ещё раз.');
    }
}

// =========================================================================
// АДМИН
// =========================================================================

function login_rate_key(): string
{
    return hash_hmac('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), (string) app_config()['setup_key']);
}

function is_admin(): bool
{
    if (($_SESSION['admin_id'] ?? null) !== 1) {
        return false;
    }

    $now = time();
    $authenticatedAt = (int) ($_SESSION['admin_authenticated_at'] ?? 0);
    $lastActivity    = (int) ($_SESSION['admin_last_activity'] ?? 0);
    if ($authenticatedAt < 1 || $lastActivity < 1 || $now < $lastActivity
        || $now - $authenticatedAt > 86400 * 30 || $now - $lastActivity > 86400 * 7) {
        unset(
            $_SESSION['admin_id'],
            $_SESSION['admin_email'],
            $_SESSION['admin_authenticated_at'],
            $_SESSION['admin_last_activity']
        );
        return false;
    }

    $_SESSION['admin_last_activity'] = $now;
    return true;
}

function require_admin(): void
{
    if (!is_admin()) {
        header('Location: /admin/login.php', true, 303);
        exit;
    }

    $statement = app_db()->prepare('SELECT email FROM admins WHERE id = ? LIMIT 1');
    $statement->execute([(int) $_SESSION['admin_id']]);
    $email = $statement->fetchColumn();
    if (!is_string($email)) {
        unset(
            $_SESSION['admin_id'],
            $_SESSION['admin_email'],
            $_SESSION['admin_authenticated_at'],
            $_SESSION['admin_last_activity']
        );
        session_regenerate_id(true);
        header('Location: /admin/login.php', true, 303);
        exit;
    }
    $_SESSION['admin_email'] = $email;
}

function admin_page_header(string $title): void
{
    header('Cache-Control: no-store, private');
    echo '<!doctype html><html lang="ru"><head>'
       . '<meta charset="utf-8">'
       . '<link rel="icon" type="image/png" href="/uploads/free-icon-font-spotify.png">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<meta name="robots" content="noindex, nofollow">'
       . '<meta name="theme-color" content="#111312">'
       . '<title>' . h($title) . ' — Классная частота</title>'
       . '<link rel="stylesheet" href="/assets/style.css">'
       . '<link rel="stylesheet" href="/assets/admin.css">'
       . '<script src="/assets/admin.js" defer></script>'
       . '</head><body class="admin-page">';
}

function admin_page_footer(): void
{
    echo '</body></html>';
}

// =========================================================================
// УЧАСТНИКИ
// =========================================================================

function member_login_rate_key(): string
{
    return hash_hmac('sha256', 'member:' . (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), (string) app_config()['setup_key']);
}

function current_member(): ?array
{
    $memberId        = filter_var($_SESSION['member_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $authenticatedAt = (int) ($_SESSION['member_authenticated_at'] ?? 0);
    $lastActivity    = (int) ($_SESSION['member_last_activity'] ?? 0);
    $now             = time();

    if ($memberId === false || $authenticatedAt < 1 || $lastActivity < 1
        || $now < $lastActivity || $now - $authenticatedAt > 43200 || $now - $lastActivity > 1800) {
        unset($_SESSION['member_id'], $_SESSION['member_authenticated_at'], $_SESSION['member_last_activity']);
        return null;
    }

    $stmt = app_db()->prepare('SELECT id, first_name, last_name, is_active FROM members WHERE id = ? LIMIT 1');
    $stmt->execute([$memberId]);
    $member = $stmt->fetch();
    if (!$member || (int) $member['is_active'] !== 1) {
        unset($_SESSION['member_id'], $_SESSION['member_authenticated_at'], $_SESSION['member_last_activity']);
        session_regenerate_id(true);
        return null;
    }
    $_SESSION['member_last_activity'] = $now;
    return $member;
}

function find_member_by_code(string $code): ?array
{
    $code = strtoupper(trim($code));
    if (preg_match('/^K26-[A-Z0-9]{4}$/D', $code) !== 1) {
        return null;
    }
    $stmt = app_db()->prepare(
        'SELECT id, first_name, last_name, access_code, is_active
         FROM members WHERE access_code = ? LIMIT 1'
    );
    $stmt->execute([$code]);
    $member = $stmt->fetch();
    if (!$member || (int) $member['is_active'] !== 1) {
        return null;
    }
    return $member;
}

function member_full_name(array $member): string
{
    return trim((string) ($member['first_name'] ?? '') . ' ' . (string) ($member['last_name'] ?? ''));
}

function generate_access_code(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    for ($attempt = 0; $attempt < 20; $attempt++) {
        $suffix = '';
        for ($index = 0; $index < 4; $index++) {
            $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $code = 'K26-' . $suffix;
        $stmt = app_db()->prepare('SELECT 1 FROM members WHERE access_code = ? LIMIT 1');
        $stmt->execute([$code]);
        if (!$stmt->fetchColumn()) {
            return $code;
        }
    }
    throw new RuntimeException('Не удалось создать уникальный код участника.');
}

// =========================================================================
// ЛЮДИ
// =========================================================================

function remember_person(string $name): void
{
    $name = trim($name);
    $length = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
    if ($name === '' || $length > 100) {
        return;
    }
    $stmt = app_db()->prepare('INSERT OR IGNORE INTO people (name) VALUES (?)');
    $stmt->execute([$name]);
}