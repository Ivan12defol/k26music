<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = app_db();

// ---- 1. Проверка: админ вообще создан? ----
$adminExists = (int) $pdo->query('SELECT COUNT(*) FROM admins WHERE id = 1')->fetchColumn() > 0;
if (!$adminExists) {
    header('Location: /admin/setup.php', true, 303);
    exit;
}

// ---- 2. Уже залогинен? ----
if (is_admin()) {
    header('Location: /admin/index.php', true, 303);
    exit;
}

// ---- 3. Вход по ключу (GET или POST) ----
$secretKey = trim((string) app_config()['setup_key']);
$keyError  = '';

// 3a. GET ?key=...
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['key'])) {
    $provided = (string) $_GET['key'];
    if ($secretKey !== '' && hash_equals($secretKey, $provided)) {
        $admin = $pdo->query('SELECT id, email FROM admins WHERE id = 1 LIMIT 1')->fetch();
        if ($admin) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = 1;
            $_SESSION['admin_email'] = (string) $admin['email'];
            $_SESSION['admin_authenticated_at'] = time();
            $_SESSION['admin_last_activity'] = time();
            unset($_SESSION['csrf_token']);
            header('Location: /admin/index.php', true, 303);
            exit;
        }
    }
    // Неверный ключ в URL — 404, как будто страницы нет
    http_response_code(404);
    exit('Not found');
}

// 3b. POST формы «Вход по ключу»
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_key'])) {
    require_csrf();
    $provided = (string) $_POST['login_key'];
    if ($secretKey !== '' && hash_equals($secretKey, $provided)) {
        $admin = $pdo->query('SELECT id, email FROM admins WHERE id = 1 LIMIT 1')->fetch();
        if ($admin) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = 1;
            $_SESSION['admin_email'] = (string) $admin['email'];
            $_SESSION['admin_authenticated_at'] = time();
            $_SESSION['admin_last_activity'] = time();
            header('Location: /admin/index.php', true, 303);
            exit;
        }
    }
    $keyError = 'Ключ не подошёл.';
}

// ---- 4. Обычный вход по email + пароль (оставляем как fallback) ----
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    require_csrf();
    $rateKey = login_rate_key();
    $rateStatement = $pdo->prepare('SELECT attempt_count, window_started_at, locked_until FROM admin_login_attempts WHERE ip_hash = ? LIMIT 1');
    $rateStatement->execute([$rateKey]);
    $rate = $rateStatement->fetch();
    $now = time();

    if ($rate && (int) $rate['locked_until'] > $now) {
        $error = 'Слишком много попыток. Подождите 15 минут и попробуйте снова.';
    } else {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $statement = $pdo->prepare('SELECT id, email, password_hash FROM admins WHERE id = 1 AND email = ? LIMIT 1');
        $statement->execute([$email]);
        $admin = $statement->fetch();

        if ($admin && password_verify($password, (string) $admin['password_hash'])) {
            $pdo->prepare('DELETE FROM admin_login_attempts WHERE ip_hash = ?')->execute([$rateKey]);
            session_regenerate_id(true);
            $_SESSION['admin_id'] = 1;
            $_SESSION['admin_email'] = (string) $admin['email'];
            $_SESSION['admin_authenticated_at'] = time();
            $_SESSION['admin_last_activity'] = time();
            unset($_SESSION['csrf_token']);
            header('Location: /admin/index.php', true, 303);
            exit;
        }

        if (!$rate || $now - (int) $rate['window_started_at'] >= 900) {
            $attempts = 1;
            $windowStarted = $now;
        } else {
            $attempts = (int) $rate['attempt_count'] + 1;
            $windowStarted = (int) $rate['window_started_at'];
        }
        $lockedUntil = $attempts >= 5 ? $now + 900 : 0;
        $saveRate = $pdo->prepare(
            'INSERT INTO admin_login_attempts (ip_hash, attempt_count, window_started_at, locked_until)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE attempt_count = VALUES(attempt_count),
                                     window_started_at = VALUES(window_started_at),
                                     locked_until = VALUES(locked_until)'
        );
        $saveRate->execute([$rateKey, $attempts, $windowStarted, $lockedUntil]);
        $error = $lockedUntil > 0
            ? 'Слишком много попыток. Подождите 15 минут и попробуйте снова.'
            : 'Не удалось войти. Проверьте данные и попробуйте ещё раз.';
    }
}

admin_page_header('Вход администратора');
?>
<main class="admin-shell admin-shell--narrow">
  <header class="admin-top">
    <a class="wordmark" href="/">
      <span class="wordmark-mark" aria-hidden="true">♫</span>
      <span>классная<span class="wordmark-light">частота</span></span>
    </a>
    <div class="admin-top-actions"><a href="/">На сайт ↗</a></div>
  </header>

  <p class="admin-label">ЗАКРЫТЫЙ РАЗДЕЛ</p>
  <h1 class="admin-title">Вход администратора</h1>
  <p class="admin-lead">Введите ключ доступа. Ключ хранится в <code>config.php</code> в параметре <code>setup_key</code>.</p>

  <?php if ($keyError !== ''): ?>
    <p class="admin-alert admin-alert--error" role="alert"><?= h($keyError) ?></p>
  <?php endif; ?>
  <?php if ($error !== ''): ?>
    <p class="admin-alert admin-alert--error" role="alert"><?= h($error) ?></p>
  <?php endif; ?>

  <section class="admin-panel">
    <h2>По ключу</h2>
    <p>Самый простой способ — вставьте <code>setup_key</code> из <code>config.php</code>.</p>
    <form class="admin-form" method="post" action="/admin/login.php">
      <input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">
      <div class="admin-field">
        <label for="login_key">Ключ доступа</label>
        <input id="login_key" name="login_key" type="password" autocomplete="off" required>
      </div>
      <button class="admin-submit" type="submit">Войти по ключу</button>
    </form>
  </section>

  <section class="admin-panel">
    <details>
      <summary>Или по email и паролю</summary>
      <div style="margin-top:12px">
        <form class="admin-form" method="post" action="/admin/login.php">
          <input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">
          <div class="admin-field">
            <label for="email">Email администратора</label>
            <input id="email" name="email" type="email" autocomplete="username" required maxlength="254">
          </div>
          <div class="admin-field">
            <label for="password">Пароль</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
          </div>
          <button class="admin-submit" type="submit">Войти</button>
        </form>
      </div>
    </details>
  </section>

  <p class="admin-footer"><a href="/">← Вернуться к плейлистам</a></p>
</main>
<?php admin_page_footer(); ?>