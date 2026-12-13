<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$pdo = app_db();
$adminExists = (int) $pdo->query('SELECT COUNT(*) FROM admins WHERE id = 1')->fetchColumn() > 0;
if ($adminExists) {
    header('Location: /admin/login.php', true, 303);
    exit;
}
$setupKey = trim((string) (app_config()['setup_key'] ?? ''));
$setupReady = strlen($setupKey) >= 32;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirmation = (string) ($_POST['password_confirmation'] ?? '');
    $providedKey = (string) ($_POST['setup_key'] ?? '');
    if (!$setupReady || !hash_equals($setupKey, $providedKey)) {
        $error = 'Первичная настройка недоступна. Проверьте секретный ключ в конфигурации хостинга.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        $error = 'Укажите корректный email.';
    } elseif (strlen($password) < 12) {
        $error = 'Пароль должен содержать не менее 12 символов.';
    } elseif (!hash_equals($password, $confirmation)) {
        $error = 'Пароли не совпадают.';
    } else {
        try {
            $statement = $pdo->prepare('INSERT INTO admins (id, email, password_hash) VALUES (1, ?, ?)');
            $statement->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['admin_id'] = 1;
            $_SESSION['admin_email'] = $email;
            $_SESSION['admin_authenticated_at'] = time();
            $_SESSION['admin_last_activity'] = time();
            unset($_SESSION['csrf_token']);
            header('Location: /admin/index.php', true, 303);
            exit;
        } catch (PDOException $exception) {
            error_log('Class playlist initial admin setup failed: ' . $exception->getMessage());
            $error = 'Не удалось создать администратора. Возможно, настройка уже завершена.';
        }
    }
}
admin_page_header('Первичная настройка');
?>
<main class="admin-shell admin-shell--narrow">
  <header class="admin-top"><a class="wordmark" href="/"><span class="wordmark-mark" aria-hidden="true">♫</span><span>классная<span class="wordmark-light">частота</span></span></a><div class="admin-top-actions"><a href="/">На сайт ↗</a></div></header>
  <p class="admin-label">ОДИН РАЗ ПРИ УСТАНОВКЕ</p><h1 class="admin-title">Создай аккаунт администратора</h1><p class="admin-lead">Этот шаг доступен только до создания первой учётной записи и требует ключ из серверной конфигурации.</p>
  <?php if (!$setupReady): ?><div class="setup-key-note">В конфигурации хостинга нужно задать <code>setup_key</code> — случайную строку не короче 32 символов. Не публикуй её и не отправляй в чат.</div><?php endif; ?>
  <?php if ($error !== ''): ?><p class="admin-alert admin-alert--error" role="alert"><?= h($error) ?></p><?php endif; ?>
  <?php if ($setupReady): ?><section class="admin-panel"><form class="admin-form" method="post" action="/admin/setup.php"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><div class="admin-field"><label for="setup_key">Ключ первичной настройки</label><input id="setup_key" name="setup_key" type="password" autocomplete="off" required></div><div class="admin-field"><label for="email">Email администратора</label><input id="email" name="email" type="email" autocomplete="username" required maxlength="254"></div><div class="admin-field"><label for="password">Новый пароль</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required><span class="admin-help">Не менее 12 символов.</span></div><div class="admin-field"><label for="password_confirmation">Повтори пароль</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required></div><button class="admin-submit" type="submit">Создать администратора</button></form></section><?php endif; ?>
  <p class="admin-footer"><a href="/">← Вернуться к плейлистам</a></p>
</main>
<?php admin_page_footer(); ?>
