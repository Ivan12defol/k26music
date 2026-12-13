<?php
declare(strict_types=1);

require_once __DIR__ . '/uploads.php';

$configPath = dirname(__DIR__) . '/config.php';
if (!is_file($configPath)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Сервер не настроен: создайте config.php рядом с папкой public.');
}

$appConfig = require $configPath;
if (!is_array($appConfig) || !isset($appConfig['db']['path']) || !is_string($appConfig['db']['path']) || $appConfig['db']['path'] === '') {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Конфигурация SQLite заполнена не полностью: задайте db.path в config.php.');
}
$setupKey = trim((string) ($appConfig['setup_key'] ?? ''));
if (strlen($setupKey) < 32) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('В config.php задайте setup_key — случайную строку не короче 32 символов.');
}
$appConfig['setup_key'] = $setupKey;
$GLOBALS['classPlaylistConfig'] = $appConfig;

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/media.php';

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off';
session_name('class_playlist_admin');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 30,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'self' 'unsafe-inline' https://w.soundcloud.com https://www.youtube.com https://s.ytimg.com; style-src 'self' 'unsafe-inline'; img-src 'self' data: https://i.ytimg.com https://i.scdn.co https://*.sndcdn.com; connect-src 'self' https://w.soundcloud.com https://api-widget.soundcloud.com https://www.youtube.com; frame-src https://open.spotify.com https://w.soundcloud.com https://www.youtube.com https://www.youtube-nocookie.com https://music.youtube.com");
if ($isHttps) {
    header('Strict-Transport-Security: max-age=63072000');
}

// =========================================================================
// БАЗА ДАННЫХ
// =========================================================================

function app_config(): array
{
    return $GLOBALS['classPlaylistConfig'] ?? [];
}

function app_db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!extension_loaded('pdo_sqlite')) {
        http_response_code(503);
        exit('На PHP-хостинге должно быть включено расширение PDO SQLite.');
    }

    $dbPath = (string) (app_config()['db']['path'] ?? '');
    if ($dbPath === '') {
        http_response_code(503);
        exit('В config.php задайте db.path — путь к файлу SQLite.');
    }

    $dbDir = dirname($dbPath);
    if (!is_dir($dbDir) && !mkdir($dbDir, 0775, true) && !is_dir($dbDir)) {
        http_response_code(503);
        exit('Не удалось создать папку для базы данных.');
    }

    try {
        $pdo = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    } catch (PDOException $error) {
        error_log('Class playlist SQLite connect failed: ' . $error->getMessage());
        http_response_code(503);
        exit('Не удалось открыть базу данных SQLite.');
    }

    try {
        _db_run_migrations($pdo);
        _db_seed_members($pdo);
    } catch (PDOException $error) {
        error_log('Class playlist SQLite migration failed: ' . $error->getMessage());
        http_response_code(503);
        exit('Не удалось инициализировать базу данных SQLite.');
    }

    return $pdo;
}

function _db_run_migrations(PDO $pdo): void
{
    $statements = [
        "CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS admin_login_attempts (
            ip_hash TEXT PRIMARY KEY,
            attempt_count INTEGER NOT NULL DEFAULT 0,
            window_started_at INTEGER NOT NULL DEFAULT 0,
            locked_until INTEGER NOT NULL DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS members (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            first_name TEXT NOT NULL,
            last_name TEXT NOT NULL DEFAULT '',
            access_code TEXT NOT NULL UNIQUE,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS playlists (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            author TEXT NOT NULL DEFAULT '',
            author_id INTEGER NULL,
            url TEXT NOT NULL DEFAULT '',
            note TEXT NULL,
            cover_url TEXT NOT NULL DEFAULT '',
            is_hidden INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            FOREIGN KEY (author_id) REFERENCES members(id) ON DELETE SET NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_playlists_author ON playlists(author_id)",
        "CREATE INDEX IF NOT EXISTS idx_playlists_hidden ON playlists(is_hidden)",
        "CREATE TABLE IF NOT EXISTS tracks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            playlist_id INTEGER NULL,
            title TEXT NOT NULL,
            artist TEXT NOT NULL DEFAULT '',
            added_by TEXT NOT NULL DEFAULT '',
            author_id INTEGER NULL,
            url TEXT NOT NULL DEFAULT '',
            note TEXT NULL,
            duration_seconds INTEGER NULL,
            position INTEGER NOT NULL DEFAULT 1,
            is_hidden INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            FOREIGN KEY (playlist_id) REFERENCES playlists(id) ON DELETE SET NULL,
            FOREIGN KEY (author_id) REFERENCES members(id) ON DELETE SET NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_tracks_playlist ON tracks(playlist_id)",
        "CREATE INDEX IF NOT EXISTS idx_tracks_author ON tracks(author_id)",
        "CREATE INDEX IF NOT EXISTS idx_tracks_hidden ON tracks(is_hidden)",
        "CREATE TABLE IF NOT EXISTS people (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "INSERT OR IGNORE INTO people (name)
            SELECT author FROM playlists WHERE TRIM(author) <> ''
            UNION SELECT added_by FROM tracks WHERE TRIM(added_by) <> ''",
            "CREATE TABLE IF NOT EXISTS playlists (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    author TEXT NOT NULL DEFAULT '',
    author_id INTEGER NULL,
    url TEXT NOT NULL DEFAULT '',
    note TEXT NULL,
    cover_url TEXT NOT NULL DEFAULT '',
    is_hidden INTEGER NOT NULL DEFAULT 0,
    views INTEGER NOT NULL DEFAULT 0,     /* ← новая колонка */
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (author_id) REFERENCES members(id) ON DELETE SET NULL
)",
    ];
    
    foreach ($statements as $sql) {
        $pdo->exec($sql);
    }
    $hasViews = (int) $pdo->query(
    "SELECT COUNT(*) FROM pragma_table_info('playlists') WHERE name = 'views'"
)->fetchColumn() > 0;

if (!$hasViews) {
    $pdo->exec('ALTER TABLE playlists ADD COLUMN views INTEGER NOT NULL DEFAULT 0');
}
}

function _db_seed_members(PDO $pdo): void
{
    $count = (int) $pdo->query('SELECT COUNT(*) FROM members')->fetchColumn();
    if ($count > 0) {
        return;
    }
    $defaults = [
        ['Глеб', 'K26-A7F2'], ['Илья', 'K26-B3K9'], ['Богдан', 'K26-C8M4'],
        ['Татьяна', 'K26-D2P7'], ['Павел', 'K26-E5R3'], ['Тимофей', 'K26-F9T6'],
        ['Александр', 'K26-G4V8'], ['Давид', 'K26-H7W2'], ['Ростислав', 'K26-J3X5'],
        ['Максим', 'K26-K8Y9'], ['Тимур', 'K26-L2Z4'], ['Максим', 'K26-M6B7'],
        ['Дмитрий', 'K26-N9C3'], ['Николай', 'K26-P4D8'], ['Иван', 'K26-Q7F5'],
        ['Данило', 'K26-R2G6'],
    ];
    $stmt = $pdo->prepare('INSERT OR IGNORE INTO members (first_name, last_name, access_code) VALUES (?, ?, ?)');
    foreach ($defaults as [$firstName, $code]) {
        $stmt->execute([$firstName, '', $code]);
    }
}