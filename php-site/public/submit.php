<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = app_db();
$error = '';
$flash = (string) ($_SESSION['member_flash'] ?? '');
unset($_SESSION['member_flash']);
$member = current_member();
$pendingCoverUrl = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    // ---------- Вход по коду ----------
    if ($action === 'login' && $member === null) {
        $rateKey = member_login_rate_key();
        $rateStatement = $pdo->prepare('SELECT attempt_count, window_started_at, locked_until FROM admin_login_attempts WHERE ip_hash = ? LIMIT 1');
        $rateStatement->execute([$rateKey]);
        $rate = $rateStatement->fetch();
        $now = time();

        if ($rate && (int) $rate['locked_until'] > $now) {
            $error = 'Слишком много попыток. Подожди 15 минут и попробуй снова.';
        } else {
            $authenticatedMember = find_member_by_code((string) ($_POST['access_code'] ?? ''));

            if ($authenticatedMember) {
                $pdo->prepare('DELETE FROM admin_login_attempts WHERE ip_hash = ?')->execute([$rateKey]);
                session_regenerate_id(true);
                $_SESSION['member_id'] = (int) $authenticatedMember['id'];
                $_SESSION['member_authenticated_at'] = time();
                $_SESSION['member_last_activity'] = time();
                unset($_SESSION['csrf_token']);
                header('Location: /submit.php', true, 303);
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
                 ON CONFLICT(ip_hash) DO UPDATE SET
                    attempt_count = excluded.attempt_count,
                    window_started_at = excluded.window_started_at,
                    locked_until = excluded.locked_until'
            );
            $saveRate->execute([$rateKey, $attempts, $windowStarted, $lockedUntil]);

            $error = $lockedUntil > 0
                ? 'Слишком много попыток. Подожди 15 минут и попробуй снова.'
                : 'Код не найден или отключён. Проверь его и попробуй ещё раз.';
        }

    // ---------- Выход ----------
    } elseif ($action === 'logout' && $member !== null) {
        unset($_SESSION['member_id'], $_SESSION['member_authenticated_at'], $_SESSION['member_last_activity']);
        session_regenerate_id(true);
        header('Location: /submit.php', true, 303);
        exit;

    // ---------- Удаление своего плейлиста ----------
    } elseif ($action === 'delete_my_playlist' && $member !== null) {
        $playlistId = filter_var($_POST['playlist_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($playlistId === false) {
            $error = 'Некорректный плейлист.';
        } else {
            $check = $pdo->prepare('SELECT id, cover_url FROM playlists WHERE id = ? AND author_id = ? LIMIT 1');
            $check->execute([$playlistId, (int) $member['id']]);
            $playlist = $check->fetch();
            if (!$playlist) {
                $error = 'Этот плейлист не твой (или уже удалён).';
            } else {
                $pdo->prepare('DELETE FROM playlists WHERE id = ?')->execute([$playlistId]);
                delete_cover((string) $playlist['cover_url']);
                $_SESSION['member_flash'] = 'Плейлист удалён.';
                header('Location: /submit.php', true, 303);
                exit;
            }
        }

    // ---------- Удаление своего трека ----------
    } elseif ($action === 'delete_my_track' && $member !== null) {
        $trackId = filter_var($_POST['track_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($trackId === false) {
            $error = 'Некорректный трек.';
        } else {
            $check = $pdo->prepare('SELECT id FROM tracks WHERE id = ? AND author_id = ? LIMIT 1');
            $check->execute([$trackId, (int) $member['id']]);
            if (!$check->fetch()) {
                $error = 'Этот трек не твой (или уже удалён).';
            } else {
                $pdo->prepare('DELETE FROM tracks WHERE id = ?')->execute([$trackId]);
                $_SESSION['member_flash'] = 'Трек удалён.';
                header('Location: /submit.php', true, 303);
                exit;
            }
        }

    // ---------- Публикация ----------
    } elseif ($action === 'submit' && $member !== null) {
        try {
            $member = current_member();
            if ($member === null) {
                throw new InvalidArgumentException('Код участника отключён или сеанс закончился. Войди ещё раз.');
            }

            $kind  = (string) ($_POST['kind'] ?? '');
            $title = trim((string) ($_POST['title'] ?? ''));
            $url   = trim((string) ($_POST['url'] ?? ''));
            $note  = trim((string) ($_POST['note'] ?? ''));

            $length = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : preg_match_all('/./us', $title);

            if (!in_array($kind, ['playlist', 'track'], true)) {
                throw new InvalidArgumentException('Выбери тип публикации.');
            }
            if ($title === '' || strlen($title) > 640 || $length === false || $length > 160) {
                throw new InvalidArgumentException('Название обязательно и должно быть не длиннее 160 символов.');
            }
            if (!valid_music_url($url)) {
                throw new InvalidArgumentException('Добавь ссылку Spotify, SoundCloud или YouTube Music.');
            }
            if (strlen($note) > 8000) {
                throw new InvalidArgumentException('Заметка слишком длинная.');
            }

            if ($kind === 'playlist') {
                $pendingCoverUrl = null;

                // 1) Если участник загрузил файл — используем его
                if (!empty($_FILES['cover']['name']) && ($_FILES['cover']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    try {
                        $pendingCoverUrl = handle_cover_upload($_FILES['cover']);
                    } catch (RuntimeException $uploadError) {
                        throw new InvalidArgumentException('Обложка: ' . $uploadError->getMessage());
                    }
                }

                // 2) Иначе — пробуем подтянуть по ссылке
                if ($pendingCoverUrl === null) {
                    try {
                        $pendingCoverUrl = auto_cover_from_url($url);
                    } catch (Throwable $coverError) {
                        error_log('auto_cover_from_url failed: ' . $coverError->getMessage());
                        $pendingCoverUrl = null;
                    }
                }

                $statement = $pdo->prepare(
                    'INSERT INTO playlists (title, author, author_id, url, note, cover_url, is_hidden)
                     VALUES (?, ?, ?, ?, ?, ?, 0)'
                );
                $statement->execute([
                    $title,
                    member_full_name($member),
                    (int) $member['id'],
                    $url,
                    $note === '' ? null : $note,
                    $pendingCoverUrl ?? '',
                ]);
                $pendingCoverUrl = null;

            } else {
                $artist = trim((string) ($_POST['artist'] ?? ''));
                $artistLength = function_exists('mb_strlen') ? mb_strlen($artist, 'UTF-8') : preg_match_all('/./us', $artist);

                if ($artist === '' || strlen($artist) > 640 || $artistLength === false || $artistLength > 160) {
                    throw new InvalidArgumentException('Укажи исполнителя (не длиннее 160 символов).');
                }

                $playlistInput = trim((string) ($_POST['playlist_id'] ?? ''));
                $playlistId = null;
                if ($playlistInput !== '') {
                    $playlistId = filter_var($playlistInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($playlistId === false) {
                        throw new InvalidArgumentException('Выбери существующий плейлист.');
                    }
                    // Только свой, опубликованный плейлист
                    $check = $pdo->prepare(
                        'SELECT id FROM playlists
                         WHERE id = ? AND is_hidden = 0 AND author_id = ?
                         LIMIT 1'
                    );
                    $check->execute([$playlistId, (int) $member['id']]);
                    if (!$check->fetchColumn()) {
                        throw new InvalidArgumentException('Выбранный плейлист не найден или не твой.');
                    }
                }

                $position = 1;
                if ($playlistId !== null) {
                    $positionQuery = $pdo->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM tracks WHERE playlist_id = ?');
                    $positionQuery->execute([$playlistId]);
                    $position = (int) $positionQuery->fetchColumn();
                }

                $statement = $pdo->prepare(
                    'INSERT INTO tracks (playlist_id, title, artist, added_by, author_id, url, note, position, is_hidden)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)'
                );
                $statement->execute([
                    $playlistId,
                    $title,
                    $artist,
                    member_full_name($member),
                    (int) $member['id'],
                    $url,
                    $note === '' ? null : $note,
                    $position,
                ]);
            }

            $_SESSION['member_flash'] = 'Опубликовано. Материал уже виден на сайте.';
            header('Location: /submit.php', true, 303);
            exit;

        } catch (InvalidArgumentException $exception) {
            delete_cover($pendingCoverUrl);
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            delete_cover($pendingCoverUrl);
            error_log('Class playlist member submission failed: ' . $exception->getMessage());
            $error = 'Не удалось отправить материал. Попробуй ещё раз позже.';
        } catch (Throwable $exception) {
            delete_cover($pendingCoverUrl);
            error_log('Class playlist member submission failed (throwable): ' . $exception->getMessage());
            $error = 'Ошибка: ' . $exception->getMessage();
        }
    }
}

$member = current_member();

// Мои плейлисты и треки (только если участник залогинен)
$myPlaylists = [];
$myTracks = [];
$availablePlaylists = [];
if ($member !== null) {
    $myName = member_full_name($member);

    // Привязать старые записи без author_id, где автор совпадает по имени
    try {
        $pdo->prepare(
            'UPDATE tracks SET author_id = ?
             WHERE author_id IS NULL AND TRIM(added_by) = ?'
        )->execute([(int) $member['id'], $myName]);

        $pdo->prepare(
            'UPDATE playlists SET author_id = ?
             WHERE author_id IS NULL AND TRIM(author) = ?'
        )->execute([(int) $member['id'], $myName]);
    } catch (PDOException $e) {
        error_log('Ownership attach failed: ' . $e->getMessage());
    }

    $stmt = $pdo->prepare(
        'SELECT p.id, p.title, p.cover_url, p.is_hidden, p.created_at,
                (SELECT COUNT(*) FROM tracks WHERE playlist_id = p.id) AS track_count
         FROM playlists p
         WHERE p.author_id = ?
         ORDER BY p.created_at DESC'
    );
    $stmt->execute([(int) $member['id']]);
    $myPlaylists = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        'SELECT t.id, t.title, t.artist, t.is_hidden, t.created_at
         FROM tracks t
         WHERE t.author_id = ?
         ORDER BY t.created_at DESC'
    );
    $stmt->execute([(int) $member['id']]);
    $myTracks = $stmt->fetchAll();

    // Только свои плейлисты для добавления треков
    $stmt = $pdo->prepare(
        'SELECT id, title FROM playlists
         WHERE is_hidden = 0 AND author_id = ?
         ORDER BY title'
    );
    $stmt->execute([(int) $member['id']]);
    $availablePlaylists = $stmt->fetchAll();
}

admin_page_header('Отправить музыку');
?>
<main class="admin-shell admin-shell--narrow">
  <header class="admin-top">
    <a class="wordmark" href="/" aria-label="Классная частота — главная">
      <span class="wordmark-mark" aria-hidden="true">♫</span>
      <span>классная<span class="wordmark-light">частота</span></span>
    </a>
    <div class="admin-top-actions"><a href="/">На сайт ↗</a></div>
  </header>

  <p class="admin-label">ОБЩИЙ ЭФИР · НАШ КЛАСС</p>
  <h1 class="admin-title">Поделись музыкой</h1>
  <p class="admin-lead">
    Войди по коду участника. Новые материалы сразу появляются на сайте.
  </p>

  <div class="admin-alert" style="border-color: var(--line); background: var(--panel);">
    Нет кода? Напиши в группу класса — администратор выдаст его лично.
  </div>

  <?php if ($flash !== ''): ?>
    <p class="admin-alert admin-alert--success" role="status"><?= h($flash) ?></p>
  <?php endif; ?>
  <?php if ($error !== ''): ?>
    <p class="admin-alert admin-alert--error" role="alert"><?= h($error) ?></p>
  <?php endif; ?>

  <?php if ($member === null): ?>
    <section class="admin-panel">
      <h2>Код участника</h2>
      <form class="admin-form" method="post" action="/submit.php">
        <input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="login">
        <div class="admin-field">
          <label for="access_code">Код доступа</label>
          <input id="access_code" name="access_code" autocomplete="one-time-code"
                 autocapitalize="characters" pattern="K26-[A-Za-z0-9]{4}"
                 maxlength="8" placeholder="K26-AB23" required>
        </div>
        <button class="admin-submit" type="submit">Продолжить</button>
      </form>
    </section>
  <?php else: ?>
    <section class="admin-panel">
      <div class="admin-top">
        <div>
          <p class="admin-label">ТЫ ВОШЁЛ(ЛА)</p>
          <h2><?= h(member_full_name($member)) ?></h2>
        </div>
        <form method="post" action="/submit.php">
          <input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="logout">
          <button class="filter-button" type="submit">Выйти</button>
        </form>
      </div>

      <section style="margin-top:20px">
        <h2 style="font-size:18px;margin:0 0 6px">Мои публикации</h2>
        <p style="font-size:12px;color:var(--muted);margin:0 0 16px">
          Здесь всё, что ты загрузил(а). Можешь удалить любую свою запись.
        </p>

        <?php if ($myPlaylists === [] && $myTracks === []): ?>
          <p class="admin-empty">Ты пока ничего не публиковал(а).</p>
        <?php else: ?>
          <ul class="admin-list">
            <?php foreach ($myPlaylists as $pl): ?>
              <li class="admin-managed-item">
                <div class="admin-playlist-row">
                  <div class="admin-cover-thumb">
                    <?php if (!empty($pl['cover_url'])): ?>
                      <img src="<?= h($pl['cover_url']) ?>" alt="">
                    <?php else: ?>
                      <span aria-hidden="true">♫</span>
                    <?php endif; ?>
                  </div>
                  <div>
                    <strong><?= h($pl['title']) ?></strong>
                    <span>
                      Плейлист · <?= (int) $pl['track_count'] ?> трек(ов) ·
                      <?= h(date('d.m.Y', strtotime((string) $pl['created_at']))) ?>
                      <?php if ((int) $pl['is_hidden'] === 1): ?>
                        · <em style="color: var(--muted)">скрыт админом</em>
                      <?php endif; ?>
                    </span>
                  </div>
                </div>
                <details class="admin-delete">
                  <summary>Удалить</summary>
                  <div class="admin-delete-panel">
                    <p>Удалить плейлист «<?= h($pl['title']) ?>»? Треки останутся на сайте отдельными.</p>
                    <form method="post" action="/submit.php">
                      <input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="action" value="delete_my_playlist">
                      <input type="hidden" name="playlist_id" value="<?= (int) $pl['id'] ?>">
                      <button class="admin-danger-button" type="submit">Да, удалить</button>
                    </form>
                  </div>
                </details>
              </li>
            <?php endforeach; ?>

            <?php foreach ($myTracks as $tr): ?>
              <li class="admin-managed-item">
                <div>
                  <strong><?= h($tr['title']) ?> <span class="admin-track-artist">— <?= h($tr['artist']) ?></span></strong>
                  <span>
                    Трек ·
                    <?= h(date('d.m.Y', strtotime((string) $tr['created_at']))) ?>
                    <?php if ((int) $tr['is_hidden'] === 1): ?>
                      · <em style="color: var(--muted)">скрыт админом</em>
                    <?php endif; ?>
                  </span>
                </div>
                <details class="admin-delete">
                  <summary>Удалить</summary>
                  <div class="admin-delete-panel">
                    <p>Удалить трек «<?= h($tr['title']) ?>»?</p>
                    <form method="post" action="/submit.php">
                      <input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="action" value="delete_my_track">
                      <input type="hidden" name="track_id" value="<?= (int) $tr['id'] ?>">
                      <button class="admin-danger-button" type="submit">Да, удалить</button>
                    </form>
                  </div>
                </details>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>

      <form class="admin-form" method="post" action="/submit.php" enctype="multipart/form-data" style="margin-top:24px">
        <input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="submit">

        <div class="admin-field">
          <label for="kind">Что отправляем</label>
          <select id="kind" name="kind">
            <option value="playlist">Плейлист</option>
            <option value="track">Отдельный трек</option>
          </select>
        </div>

        <div class="admin-field">
          <label for="title">Название</label>
          <input id="title" name="title" maxlength="160" required>
        </div>

        <div class="admin-field">
          <label for="artist">Исполнитель (для отдельного трека)</label>
          <input id="artist" name="artist" maxlength="160">
          <span class="admin-help">Для плейлиста это поле можно оставить пустым.</span>
        </div>

        <div class="admin-field">
          <label for="url">Ссылка Spotify, SoundCloud или YouTube Music</label>
          <input id="url" name="url" type="url" maxlength="2048"
                 placeholder="https://open.spotify.com/..." required>
        </div>

        <div class="admin-field">
          <label for="cover">Обложка плейлиста (необязательно)</label>
          <input id="cover" name="cover" type="file"
                 accept="image/jpeg,image/png,image/webp,image/gif">
          <span class="admin-help">JPG, PNG, WebP или GIF, до 5 МБ. Если не загрузить — попробуем подтянуть по ссылке.</span>
        </div>

        <div class="admin-field">
          <label for="playlist_id">Добавить трек в свой плейлист (необязательно)</label>
          <select id="playlist_id" name="playlist_id">
            <option value="">Оставить отдельным треком</option>
            <?php foreach ($availablePlaylists as $playlist): ?>
              <option value="<?= (int) $playlist['id'] ?>"><?= h($playlist['title']) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($availablePlaylists === []): ?>
            <span class="admin-help">У тебя пока нет своих плейлистов — сначала опубликуй плейлист.</span>
          <?php else: ?>
            <span class="admin-help">Можно добавить только в свой плейлист.</span>
          <?php endif; ?>
        </div>

        <div class="admin-field">
          <label for="note">Заметка (необязательно)</label>
          <textarea id="note" name="note" maxlength="2000"></textarea>
        </div>

        <button class="admin-submit" type="submit">Опубликовать</button>
      </form>
    </section>
  <?php endif; ?>

  <p class="admin-footer"><a href="/">← Вернуться к плейлистам</a></p>
</main>
<?php admin_page_footer(); ?>