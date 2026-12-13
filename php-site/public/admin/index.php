<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/bootstrap.php';
require_admin();
$pdo = app_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();   // ← проверка ДО создания токена
}
$error = '';
$pendingCoverUrl = null;

function required_field(string $key, int $maxBytes): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if ($value === '' || strlen($value) > $maxBytes) {
        throw new InvalidArgumentException('Проверь обязательные поля и длину текста.');
    }
    return $value;
}

function required_id(string $key): int
{
    $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($value === false) {
        throw new InvalidArgumentException('Выбери корректную запись.');
    }
    return $value;
}

function required_member_name(string $key): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value);
    if ($value === '' || strlen($value) > 320 || $length === false || $length > 80) {
        throw new InvalidArgumentException('Имя участника должно быть не длиннее 80 символов.');
    }
    return $value;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'add_playlist') {
            $title = required_field('title', 640);
            $author = required_field('author', 400);
            $url = required_field('url', 2048);
            $note = trim((string) ($_POST['note'] ?? ''));
            if (strlen($note) > 8000 || !valid_music_url($url)) {
                throw new InvalidArgumentException('Добавь рабочую ссылку Spotify или SoundCloud и проверь описание.');
            }

                      // используйте ту же логику:
            $pendingCoverUrl = null;
            if (!empty($_FILES['cover']['name']) && ($_FILES['cover']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                try {
                    $pendingCoverUrl = handle_cover_upload($_FILES['cover']);
                } catch (RuntimeException $uploadError) {
                    throw new InvalidArgumentException('Обложка: ' . $uploadError->getMessage());
                }
            }
            if ($pendingCoverUrl === null) {
                $pendingCoverUrl = auto_cover_from_url($url);
            }
            $statement = $pdo->prepare('INSERT INTO playlists (title, author, url, note, cover_url) VALUES (?, ?, ?, ?, ?)');
            $statement->execute([$title, $author, $url, $note === '' ? null : $note, $pendingCoverUrl ?? '']);
            remember_person($author);
            $pendingCoverUrl = null;
            $_SESSION['admin_flash'] = 'Плейлист добавлен.';
        } elseif ($action === 'update_playlist_cover') {
            $playlistId = required_id('playlist_id');
            $lookup = $pdo->prepare('SELECT cover_url FROM playlists WHERE id = ? LIMIT 1');
            $lookup->execute([$playlistId]);
            $currentCover = $lookup->fetchColumn();
            if ($currentCover === false) {
                throw new InvalidArgumentException('Плейлист не найден.');
            }
            try {
                $pendingCoverUrl = handle_cover_upload($_FILES['cover'] ?? []);
            } catch (RuntimeException $uploadError) {
                throw new InvalidArgumentException('Обложка: ' . $uploadError->getMessage());
            }
            if ($pendingCoverUrl === null) {
                throw new InvalidArgumentException('Сначала выбери фотографию для загрузки.');
            }
            $update = $pdo->prepare('UPDATE playlists SET cover_url = ? WHERE id = ?');
            $update->execute([$pendingCoverUrl, $playlistId]);
            delete_cover((string) $currentCover);
            $pendingCoverUrl = null;
            $_SESSION['admin_flash'] = 'Обложка обновлена.';
        } elseif ($action === 'remove_playlist_cover') {
            $playlistId = required_id('playlist_id');
            $lookup = $pdo->prepare('SELECT cover_url FROM playlists WHERE id = ? LIMIT 1');
            $lookup->execute([$playlistId]);
            $currentCover = $lookup->fetchColumn();
            if ($currentCover === false) {
                throw new InvalidArgumentException('Плейлист не найден.');
            }
            $update = $pdo->prepare('UPDATE playlists SET cover_url = ? WHERE id = ?');
            $update->execute(['', $playlistId]);
            delete_cover((string) $currentCover);
            $_SESSION['admin_flash'] = 'Обложка удалена.';
        } elseif ($action === 'add_track') {
            $title = required_field('track_title', 640);
            $artist = required_field('artist', 640);
            $addedBy = required_field('added_by', 400);
            $url = required_field('track_url', 2048);
            $note = trim((string) ($_POST['track_note'] ?? ''));
            $playlistIdInput = trim((string) ($_POST['playlist_id'] ?? ''));
            $durationInput = trim((string) ($_POST['duration_seconds'] ?? ''));
            if (strlen($note) > 8000 || !valid_music_url($url)) {
                throw new InvalidArgumentException('Добавь рабочую ссылку Spotify или SoundCloud и проверь заметку.');
            }

            $playlistId = null;
            if ($playlistIdInput !== '') {
                $playlistId = filter_var($playlistIdInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($playlistId === false) {
                    throw new InvalidArgumentException('Выбери существующий плейлист.');
                }
                $check = $pdo->prepare('SELECT id FROM playlists WHERE id = ? LIMIT 1');
                $check->execute([$playlistId]);
                if (!$check->fetchColumn()) {
                    throw new InvalidArgumentException('Выбранный плейлист не найден.');
                }
            }

            $duration = null;
            if ($durationInput !== '') {
                $duration = filter_var($durationInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 7200]]);
                if ($duration === false) {
                    throw new InvalidArgumentException('Длительность должна быть от 1 до 7200 секунд.');
                }
            }

            $position = 1;
            if ($playlistId !== null) {
                $positionQuery = $pdo->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM tracks WHERE playlist_id = ?');
                $positionQuery->execute([$playlistId]);
                $position = (int) $positionQuery->fetchColumn();
            }

            $statement = $pdo->prepare('INSERT INTO tracks (playlist_id, title, artist, added_by, url, note, duration_seconds, position) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $statement->execute([$playlistId, $title, $artist, $addedBy, $url, $note === '' ? null : $note, $duration, $position]);
            remember_person($addedBy);
            $_SESSION['admin_flash'] = 'Трек добавлен.';
        } elseif ($action === 'create_member') {
            $firstName = required_member_name('first_name');
            $lastName = required_member_name('last_name');
            $statement = $pdo->prepare('INSERT INTO members (first_name, last_name, access_code) VALUES (?, ?, ?)');
            $created = false;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                try {
                    $statement->execute([$firstName, $lastName, generate_access_code()]);
                    $created = true;
                    break;
                } catch (PDOException $exception) {
                    if ((string) $exception->getCode() !== '23000' || $attempt === 4) {
                        throw $exception;
                    }
                }
            }
            if (!$created) {
                throw new InvalidArgumentException('Не удалось создать код участника. Попробуй ещё раз.');
            }
            $_SESSION['admin_flash'] = 'Участник добавлен. Передай ему код из списка участников.';
        } elseif ($action === 'toggle_member') {
            $memberId = required_id('member_id');
            $statement = $pdo->prepare('UPDATE members SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?');
            $statement->execute([$memberId]);
            $_SESSION['admin_flash'] = $statement->rowCount() === 1 ? 'Статус участника обновлён.' : 'Участник не найден.';
        } elseif ($action === 'set_playlist_visibility') {
            $playlistId = required_id('playlist_id');
            $visibility = (string) ($_POST['is_hidden'] ?? '');
            if (!in_array($visibility, ['0', '1'], true)) {
                throw new InvalidArgumentException('Некорректный статус публикации.');
            }
            $statement = $pdo->prepare('UPDATE playlists SET is_hidden = ? WHERE id = ?');
            $statement->execute([(int) $visibility, $playlistId]);
            $_SESSION['admin_flash'] = 'Статус плейлиста обновлён.';
        } elseif ($action === 'set_track_visibility') {
            $trackId = required_id('track_id');
            $visibility = (string) ($_POST['is_hidden'] ?? '');
            if (!in_array($visibility, ['0', '1'], true)) {
                throw new InvalidArgumentException('Некорректный статус публикации.');
            }
            $statement = $pdo->prepare('UPDATE tracks SET is_hidden = ? WHERE id = ?');
            $statement->execute([(int) $visibility, $trackId]);
            $_SESSION['admin_flash'] = 'Статус трека обновлён.';
        } elseif ($action === 'delete_track') {
            $trackId = required_id('track_id');
            $statement = $pdo->prepare('DELETE FROM tracks WHERE id = ?');
            $statement->execute([$trackId]);
            $_SESSION['admin_flash'] = $statement->rowCount() === 1 ? 'Трек удалён.' : 'Этот трек уже удалён.';
        } elseif ($action === 'delete_playlist') {
            $playlistId = required_id('playlist_id');
            $lookup = $pdo->prepare('SELECT cover_url, is_hidden FROM playlists WHERE id = ? LIMIT 1');
            $lookup->execute([$playlistId]);
            $playlistToDelete = $lookup->fetch();
            if (!$playlistToDelete) {
                throw new InvalidArgumentException('Плейлист не найден.');
            }
            $pdo->beginTransaction();
            if ((int) $playlistToDelete['is_hidden'] === 1) {
                $pdo->prepare('UPDATE tracks SET is_hidden = 1 WHERE playlist_id = ?')->execute([$playlistId]);
            }
            $statement = $pdo->prepare('DELETE FROM playlists WHERE id = ?');
            $statement->execute([$playlistId]);
            $deleted = $statement->rowCount() === 1;
            $pdo->commit();
            if ($deleted) {
                delete_cover((string) $playlistToDelete['cover_url']);
            }
            $_SESSION['admin_flash'] = $deleted
                ? 'Плейлист удалён, его треки сохранены как отдельные.'
                : 'Этот плейлист уже удалён.';
        } else {
            throw new InvalidArgumentException('Неизвестное действие.');
        }

        header('Location: /admin/index.php', true, 303);
        exit;
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
    delete_cover($pendingCoverUrl);
    error_log('Class playlist admin action failed: ' . $exception->getMessage());
    $error = 'ОШИБКА БД: ' . $exception->getMessage();
}
}

$flash = (string) ($_SESSION['admin_flash'] ?? '');
unset($_SESSION['admin_flash']);
$counts = $pdo->query('SELECT (SELECT COUNT(*) FROM playlists) AS playlist_count, (SELECT COUNT(*) FROM tracks) AS track_count')->fetch();
$playlists = $pdo->query(
    'SELECT p.id, p.title, p.author, p.cover_url, p.created_at, p.is_hidden, COUNT(t.id) AS track_count
     FROM playlists p LEFT JOIN tracks t ON t.playlist_id = p.id AND t.is_hidden = 0
     GROUP BY p.id, p.title, p.author, p.cover_url, p.created_at, p.is_hidden
     ORDER BY p.created_at DESC, p.id DESC'
)->fetchAll();
$playlistOptions = $pdo->query('SELECT id, title FROM playlists WHERE is_hidden = 0 ORDER BY title')->fetchAll();
$members = $pdo->query('SELECT id, first_name, last_name, access_code, is_active, created_at FROM members ORDER BY last_name, first_name, id')->fetchAll();
$people = $pdo->query(
    "SELECT person FROM (
        SELECT author AS person FROM playlists
        UNION
        SELECT added_by AS person FROM tracks
    ) AS known_people
    WHERE TRIM(person) <> ''
    ORDER BY person"
)->fetchAll(PDO::FETCH_COLUMN);
$tracks = $pdo->query(
    'SELECT t.id, t.title, t.artist, t.added_by, t.url, t.note, t.created_at, t.is_hidden, p.title AS playlist_title
     FROM tracks t LEFT JOIN playlists p ON p.id = t.playlist_id
     ORDER BY t.created_at DESC, t.id DESC'
)->fetchAll();
$submittedPlaylists = $pdo->query(
    'SELECT p.id, p.title, p.author, p.url, p.is_hidden, p.created_at, m.first_name, m.last_name
     FROM playlists p LEFT JOIN members m ON m.id = p.author_id
     WHERE p.author_id IS NOT NULL ORDER BY p.created_at DESC, p.id DESC'
)->fetchAll();
$submittedTracks = $pdo->query(
    'SELECT t.id, t.title, t.artist, t.url, t.is_hidden, t.created_at, m.first_name, m.last_name
     FROM tracks t LEFT JOIN members m ON m.id = t.author_id
     WHERE t.author_id IS NOT NULL ORDER BY t.created_at DESC, t.id DESC'
)->fetchAll();
admin_page_header('Админ-панель');
?>
<main class="admin-shell">
  <header class="admin-top"><a class="wordmark" href="/"><span class="wordmark-mark" aria-hidden="true">♫</span><span>классная<span class="wordmark-light">частота</span></span></a><div class="admin-top-actions"><span><?= h($_SESSION['admin_email'] ?? 'Администратор') ?></span><form method="post" action="/admin/logout.php"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><button class="filter-button" type="submit">Выйти</button></form></div></header>
  <p class="admin-label">УПРАВЛЕНИЕ МУЗЫКАЛЬНОЙ ПОЛКОЙ</p><h1 class="admin-title">Плейлисты и треки</h1><p class="admin-lead">Добавляй подборки, управляй треклистами и удаляй устаревшее.</p>
  <?php if ($flash !== ''): ?><p class="admin-alert admin-alert--success" role="status"><?= h($flash) ?></p><?php endif; ?>
  <?php if ($error !== ''): ?><p class="admin-alert admin-alert--error" role="alert"><?= h($error) ?></p><?php endif; ?>
  <section class="admin-stats" aria-label="Сводка музыкальной полки"><article><span>ПЛЕЙЛИСТЫ</span><strong><?= (int) $counts['playlist_count'] ?></strong></article><article><span>ТРЕКИ</span><strong><?= (int) $counts['track_count'] ?></strong></article></section>
  <section class="admin-panel"><h2>Участники</h2><p>Коды доступа позволяют участникам отправлять материалы на проверку. Деактивация кода сразу закрывает доступ.</p><form class="admin-form" method="post" action="/admin/index.php"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="create_member"><div class="admin-columns"><div class="admin-field"><label for="member_first_name">Имя</label><input id="member_first_name" name="first_name" maxlength="80" required></div><div class="admin-field"><label for="member_last_name">Фамилия</label><input id="member_last_name" name="last_name" maxlength="80" required></div></div><button class="admin-submit" type="submit">Создать участника и код</button></form><?php if ($members !== []): ?><ul class="admin-list"><?php foreach ($members as $member): ?><li class="admin-managed-item"><div><strong><?= h(member_full_name($member)) ?></strong><span>Код доступа: <code><?= h($member['access_code']) ?></code> · <?= (int) $member['is_active'] === 1 ? 'активен' : 'отключён' ?></span></div><form method="post" action="/admin/index.php"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="toggle_member"><input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>"><button class="<?= (int) $member['is_active'] === 1 ? 'admin-danger-button' : 'admin-submit' ?>" type="submit"><?= (int) $member['is_active'] === 1 ? 'Отключить код' : 'Включить код' ?></button></form></li><?php endforeach; ?></ul><?php else: ?><p class="admin-empty">Участников пока нет.</p><?php endif; ?></section>
  <div class="admin-columns">
    <section class="admin-panel"><h2>Новый плейлист</h2><p>Добавь ссылку, автора и небольшое описание.</p><form class="admin-form" method="post" action="/admin/index.php" enctype="multipart/form-data"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="add_playlist"><div class="admin-field"><label for="title">Название плейлиста</label><input id="title" name="title" maxlength="160" required></div><div class="admin-field"><label for="author">Кто собрал</label><input id="author" name="author" list="known-people" maxlength="100" autocomplete="off" required><datalist id="known-people"><?php foreach ($people as $person): ?><option value="<?= h($person) ?>"><?php endforeach; ?></datalist><span class="admin-help">Выбери имя из списка или впиши новое.</span></div><div class="admin-field"><label for="url">Ссылка Spotify или SoundCloud</label><input id="url" name="url" type="url" placeholder="https://open.spotify.com/playlist/..." maxlength="2048" required></div><div class="admin-field"><label for="note">Описание от себя</label><textarea id="note" name="note" maxlength="2000" placeholder="Например: для дороги домой и долгих прогулок"></textarea></div><div class="admin-field"><label for="cover">Фото обложки</label><input id="cover" name="cover" type="file" accept="image/jpeg,image/png,image/webp,image/gif"><span class="admin-help">JPG, PNG, WebP или GIF — до 5 МБ. Фото необязательно.</span></div><button class="admin-submit" type="submit">Опубликовать плейлист</button></form></section>
    <section class="admin-panel"><h2>Новый трек</h2><p>Добавь трек в плейлист или оставь его отдельно.</p><form class="admin-form" method="post" action="/admin/index.php"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="add_track"><div class="admin-field"><label for="track_title">Название трека</label><input id="track_title" name="track_title" maxlength="160" required></div><div class="admin-field"><label for="artist">Исполнитель</label><input id="artist" name="artist" maxlength="160" required></div><div class="admin-field"><label for="added_by">Кто добавил</label><input id="added_by" name="added_by" list="known-people" maxlength="100" autocomplete="off" required><span class="admin-help">Выбери имя из списка или впиши новое.</span></div><div class="admin-field"><label for="track_url">Ссылка Spotify или SoundCloud</label><input id="track_url" name="track_url" type="url" placeholder="https://soundcloud.com/..." maxlength="2048" required></div><div class="admin-field"><label for="playlist_id">Плейлист (необязательно)</label><select id="playlist_id" name="playlist_id"><option value="">Отдельный трек</option><?php foreach ($playlistOptions as $playlist): ?><option value="<?= (int) $playlist['id'] ?>"><?= h($playlist['title']) ?></option><?php endforeach; ?></select></div><div class="admin-field"><label for="duration_seconds">Длительность в секундах (необязательно)</label><input id="duration_seconds" name="duration_seconds" type="number" min="1" max="7200" inputmode="numeric"></div><div class="admin-field"><label for="track_note">Заметка</label><textarea id="track_note" name="track_note" maxlength="2000" placeholder="Чем зацепил этот трек?"></textarea></div><button class="admin-submit" type="submit">Добавить трек</button></form></section>
  </div>
  <section class="admin-panel"><h2>Плейлисты</h2><ul class="admin-list"><?php if ($playlists === []): ?><li>Плейлистов пока нет.</li><?php else: foreach ($playlists as $playlist): ?><li class="admin-managed-item"><div class="admin-playlist-row"><div class="admin-cover-thumb"><?php if (!empty($playlist['cover_url'])): ?><img src="<?= h($playlist['cover_url']) ?>" alt=""> <?php else: ?><span aria-hidden="true">♫</span><?php endif; ?></div><div><strong><?= h($playlist['title']) ?></strong><span><?= h($playlist['author']) ?> · <?= (int) $playlist['track_count'] ?> трек(ов) · <?= h(date('d.m.Y', strtotime((string) $playlist['created_at']))) ?></span></div></div><div class="admin-item-actions"><details class="admin-delete"><summary>Обложка</summary><div class="admin-delete-panel"><form method="post" action="/admin/index.php" enctype="multipart/form-data"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="update_playlist_cover"><input type="hidden" name="playlist_id" value="<?= (int) $playlist['id'] ?>"><label class="admin-field"><span>Загрузить фото</span><input type="file" name="cover" accept="image/jpeg,image/png,image/webp,image/gif" required></label><button class="admin-submit" type="submit">Сохранить фото</button></form><?php if (!empty($playlist['cover_url'])): ?><form method="post" action="/admin/index.php"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="remove_playlist_cover"><input type="hidden" name="playlist_id" value="<?= (int) $playlist['id'] ?>"><button class="admin-danger-button" type="submit">Удалить обложку</button></form><?php endif; ?></div></details><details class="admin-delete"><summary>Удалить</summary><div class="admin-delete-panel"><p>Плейлист удалится. Его треки останутся на сайте отдельными.</p><form method="post" action="/admin/index.php"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="delete_playlist"><input type="hidden" name="playlist_id" value="<?= (int) $playlist['id'] ?>"><button class="admin-danger-button" type="submit">Подтвердить удаление</button></form></div></details></div></li><?php endforeach; endif; ?></ul></section>
  <section class="admin-panel"><h2>Треки</h2><p>Удаление необратимо. Поиск фильтрует название, исполнителя и плейлист.</p>
    <?php if ($tracks !== []): ?><div class="admin-track-toolbar"><label class="admin-field"><span class="sr-only">Поиск треков</span><input type="search" data-admin-search placeholder="Найти трек, исполнителя или плейлист" autocomplete="off"></label><span data-admin-search-status aria-live="polite">Всего треков: <?= count($tracks) ?></span></div><?php endif; ?>
    <div class="admin-track-list" data-admin-list><?php if ($tracks === []): ?><p class="admin-empty">Треков пока нет. Добавь первый выше.</p><?php else: foreach ($tracks as $track): $searchText = (string) $track['title'] . ' ' . (string) $track['artist'] . ' ' . (string) $track['added_by'] . ' ' . (string) ($track['playlist_title'] ?? ''); ?><article class="admin-managed-item admin-track-item" data-admin-search-item data-search="<?= h($searchText) ?>"><div><strong><?= h($track['title']) ?> <span class="admin-track-artist">— <?= h($track['artist']) ?></span></strong><span><?= h($track['playlist_title'] ?? 'Отдельный трек') ?> · добавил(а) <?= h($track['added_by']) ?> · <?= h(music_platform((string) $track['url'])) ?></span><?php if (!empty($track['note'])): ?><span><?= h($track['note']) ?></span><?php endif; ?></div><div class="admin-item-actions"><?php if (valid_music_url((string) $track['url'])): ?><a class="admin-open-link" href="<?= h($track['url']) ?>" target="_blank" rel="noopener noreferrer">Открыть</a><?php endif; ?><details class="admin-delete"><summary>Удалить</summary><div class="admin-delete-panel"><p>Удалить трек «<?= h($track['title']) ?>»?</p><form method="post" action="/admin/index.php"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="delete_track"><input type="hidden" name="track_id" value="<?= (int) $track['id'] ?>"><button class="admin-danger-button" type="submit">Удалить навсегда</button></form></div></details></div></article><?php endforeach; ?><p class="admin-empty" data-admin-no-results hidden>По этому запросу ничего не найдено.</p><?php endif; ?></div>
  </section>
  <section class="admin-panel"><h2>Материалы участников</h2><p>Новые публикации скрыты от посетителей до одобрения. Здесь можно одобрить или снова скрыть материал.</p><?php if ($submittedPlaylists === [] && $submittedTracks === []): ?><p class="admin-empty">Отправленных участниками материалов пока нет.</p><?php else: ?><div class="admin-track-list"><?php foreach ($submittedPlaylists as $submission): ?><article class="admin-managed-item"><div><strong>Плейлист: <?= h($submission['title']) ?></strong><span><?= h(trim((string) $submission['first_name'] . ' ' . (string) $submission['last_name'])) ?> · <?= (int) $submission['is_hidden'] === 1 ? 'ожидает проверки / скрыт' : 'опубликован' ?> · <?= h(music_platform((string) $submission['url'])) ?></span></div><form method="post" action="/admin/index.php"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="set_playlist_visibility"><input type="hidden" name="playlist_id" value="<?= (int) $submission['id'] ?>"><input type="hidden" name="is_hidden" value="<?= (int) $submission['is_hidden'] === 1 ? '0' : '1' ?>"><button class="admin-submit" type="submit"><?= (int) $submission['is_hidden'] === 1 ? 'Одобрить' : 'Скрыть' ?></button></form></article><?php endforeach; ?><?php foreach ($submittedTracks as $submission): ?><article class="admin-managed-item"><div><strong>Трек: <?= h($submission['title']) ?> — <?= h($submission['artist']) ?></strong><span><?= h(trim((string) $submission['first_name'] . ' ' . (string) $submission['last_name'])) ?> · <?= (int) $submission['is_hidden'] === 1 ? 'ожидает проверки / скрыт' : 'опубликован' ?> · <?= h(music_platform((string) $submission['url'])) ?></span></div><form method="post" action="/admin/index.php"><input type="hidden" name="_csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="set_track_visibility"><input type="hidden" name="track_id" value="<?= (int) $submission['id'] ?>"><input type="hidden" name="is_hidden" value="<?= (int) $submission['is_hidden'] === 1 ? '0' : '1' ?>"><button class="admin-submit" type="submit"><?= (int) $submission['is_hidden'] === 1 ? 'Одобрить' : 'Скрыть' ?></button></form></article><?php endforeach; ?></div><?php endif; ?></section>
  <p class="admin-footer"><a href="/">← Посмотреть публичную страницу</a> · <a href="/submit.php">Открыть отправку для участников</a></p>
</main>
<?php admin_page_footer(); ?>
