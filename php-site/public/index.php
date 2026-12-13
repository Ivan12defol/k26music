<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = app_db();
$playlists = $pdo->query(
    'SELECT p.id, p.title, p.author, p.url, p.note, p.cover_url, p.views, p.created_at, COUNT(t.id) AS track_count
     FROM playlists p LEFT JOIN tracks t ON t.playlist_id = p.id AND t.is_hidden = 0
     WHERE p.is_hidden = 0
     GROUP BY p.id, p.title, p.author, p.url, p.note, p.cover_url, p.views, p.created_at
     ORDER BY p.created_at DESC, p.id DESC'
)->fetchAll();
$tracks = $pdo->query(
    'SELECT id, title, artist, added_by, url, note, created_at
     FROM tracks WHERE playlist_id IS NULL AND is_hidden = 0 ORDER BY created_at DESC, id DESC'
)->fetchAll();
$playlistCount = count($playlists);
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#111312">
  <meta name="description" content="Музыкальные плейлисты и треки нашего класса — слушай, открывай новое, делись любимым.">
  <title>Классная частота — плейлисты класса</title>
  <link rel="icon" type="image/png" href="/uploads/free-icon-font-spotify.png">
  <link rel="stylesheet" href="/assets/style.css">
  <link rel="stylesheet" href="/assets/admin.css">
  <script src="/assets/portal.js" defer></script>
</head>
<body>
  <header class="topbar">
    <a class="wordmark" href="/" aria-label="Классная частота — главная"><span class="wordmark-mark" aria-hidden="true">♫</span><span> классная<span class="wordmark-light">частота</span></span></a>
    <nav class="top-actions" aria-label="Навигация"><a class="top-link" href="/submit.php">Поделиться музыкой <span aria-hidden="true">↗</span></a></nav>
  </header>
  <main>
    <section class="hero" aria-labelledby="page-title">
      <div class="hero-copy">
        <p class="eyebrow"><span class="live-dot"></span> ОБЩИЙ ЭФИР · НАШ КЛАСС</p>
        <h1 id="page-title">У каждого —<br><span>свой саундтрек.</span></h1>
        <p class="hero-description">Плейлисты и треки, которыми мы делимся друг с другом. Слушай, находи новое, забирай с собой.</p>
        <a class="hero-cta" href="#playlists">Смотреть подборки <span aria-hidden="true">↓</span></a>
      </div>
      <div class="hero-art" aria-hidden="true"><div class="art-disc"><div class="disc-grooves"></div><div class="disc-label"><span>КЧ</span></div></div><div class="art-note note-one">♪</div><div class="art-note note-two">♫</div><div class="art-caption">SIDE A<br>CLASS MIX</div></div>
      <div class="hero-index"><span>PLAYLISTS</span><span><?= h(str_pad((string) $playlistCount, 2, '0', STR_PAD_LEFT)) ?></span></div>
    </section>
    <section class="library" id="playlists" aria-labelledby="library-title">
      <div class="section-heading"><div><p class="eyebrow">НАША МУЗЫКАЛЬНАЯ ПОЛКА</p><h2 id="library-title">Свежие подборки</h2></div><p class="library-note">Выбирай настроение.<br>Остальное — play.</p></div>
      <div class="toolbar">
        <label class="search-wrap"><span class="search-icon" aria-hidden="true">⌕</span><span class="sr-only">Поиск плейлистов</span><input id="playlist-search" type="search" placeholder="Название или автор" autocomplete="off"></label>
        <div class="filters" role="group" aria-label="Фильтр по платформе">
          <button class="filter-button is-active" type="button" data-platform="all" aria-pressed="true">Все</button>
          <button class="filter-button" type="button" data-platform="SoundCloud" aria-pressed="false">SoundCloud</button>
          <button class="filter-button" type="button" data-platform="Spotify" aria-pressed="false">Spotify</button>
          <button class="filter-button" type="button" data-platform="YouTube Music" aria-pressed="false">YouTube Music</button>
        </div>
      </div>
      <div id="playlist-grid" class="playlist-grid" aria-live="polite">
        <?php foreach ($playlists as $index => $playlist):
          $platform = music_platform((string) $playlist['url']);
          $searchSource = (string) $playlist['title'] . ' ' . (string) $playlist['author'] . ' ' . (string) $playlist['note'];
          $searchText = function_exists('mb_strtolower') ? mb_strtolower($searchSource, 'UTF-8') : strtolower($searchSource);
          $coverUrl = trim((string) ($playlist['cover_url'] ?? ''));
        ?>
        <article class="playlist-card" data-platform="<?= h($platform) ?>" data-search="<?= h($searchText) ?>">
          <a class="card-link" href="/playlist.php?id=<?= (int) $playlist['id'] ?>" aria-label="Открыть плейлист «<?= h($playlist['title']) ?>»">
            <div class="cover cover-<?= $index % 6 ?>"><div class="cover-art"><?php if ($coverUrl !== ''): ?><img src="<?= h($coverUrl) ?>" alt="Обложка плейлиста «<?= h($playlist['title']) ?>"><?php else: ?><div class="cover-graphic"><div class="cover-title"><?= h($playlist['title']) ?></div><div class="cover-index">CLASS MIX · <?= h(str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)) ?></div></div><?php endif; ?></div><span class="card-play" aria-hidden="true">↗</span></div>
           <div class="card-meta">
    <span class="platform-label"><?= h($platform) ?></span>
    <span><?= h(date('d.m.Y', strtotime((string) $playlist['created_at']))) ?>
        <?php if (!empty($playlist['views'])): ?>
            · 👁 <?= (int) $playlist['views'] ?>
        <?php endif; ?>
    </span>
</div>
				<h3 class="card-title"><?= h($playlist['title']) ?></h3>
				<p class="card-author">от <?= h($playlist['author'] ?: 'Неизвестен') ?></p>
				<p class="card-description"><?= h($playlist['note'] ?: 'Подборка нашего класса') ?></p>
          </a>
        </article>
        <?php endforeach; ?>
      </div>
      <p id="empty-state" class="empty-state" <?= $playlistCount > 0 ? 'hidden' : '' ?>>Подборок пока нет. Загляни позже.</p>
      <?php if ($tracks !== []): ?>
      <section class="standalone-tracks" aria-labelledby="tracks-title"><div class="tracks-heading"><h2 id="tracks-title">Треки от класса</h2><span><?= h(str_pad((string) count($tracks), 2, '0', STR_PAD_LEFT)) ?> ТРЕКОВ</span></div>
        <?php foreach ($tracks as $track): ?>
        <article class="standalone-track"><div><h3><?= h($track['title']) ?> <span class="track-artist">— <?= h($track['artist']) ?></span></h3><p><?= h(music_platform((string) $track['url'])) ?> · добавил(а) <?= h($track['added_by']) ?></p><?php if (!empty($track['note'])): ?><span class="track-note"><?= h($track['note']) ?></span><?php endif; ?></div><?php if (valid_music_url((string) $track['url'])): ?><a href="<?= h($track['url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="Открыть трек «<?= h($track['title']) ?>»">Открыть ↗</a><?php endif; ?></article>
        <?php endforeach; ?>
      </section>
      <?php endif; ?>
    </section>
  </main>
  <footer class="site-footer"><a class="wordmark footer-mark" href="/"><span class="wordmark-mark" aria-hidden="true">♫</span><span>классная<span class="wordmark-light">частота</span></span></a><p>Собрано с любовью и хорошим вкусом.</p><span>© НАШ КЛАСС</span></footer>
</body>
</html>
