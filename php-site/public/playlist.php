<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/soundcloud.php';
require_once dirname(__DIR__) . '/src/youtube.php';
require_once dirname(__DIR__) . '/src/embed.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    http_response_code(404);
    $playlist = null;
    $tracks = [];
} else {
    $statement = app_db()->prepare(
        'SELECT id, title, author, url, note, cover_url, created_at, views
         FROM playlists
         WHERE id = ? AND is_hidden = 0
         LIMIT 1'
    );
    $statement->execute([$id]);
    $playlist = $statement->fetch();

    if (!$playlist) {
        http_response_code(404);
        $tracks = [];
    } else {
        // ↓↓↓ ВСТАВИТЬ ИМЕННО СЮДА ↓↓↓
        $sessionKey = 'viewed_playlist_' . (int) $playlist['id'];
        if (empty($_SESSION[$sessionKey])) {
            app_db()->prepare('UPDATE playlists SET views = views + 1 WHERE id = ?')
                ->execute([(int) $playlist['id']]);
            $_SESSION[$sessionKey] = 1;
        }
        // ↑↑↑ КОНЕЦ ВСТАВКИ ↑↑↑

        $statement = app_db()->prepare(
            'SELECT id, title, artist, added_by, url, note, duration_seconds, position
             FROM tracks
             WHERE playlist_id = ? AND is_hidden = 0
             ORDER BY position ASC, id ASC'
        );
        $statement->execute([$id]);
        $tracks = $statement->fetchAll();
    }
}

$title    = $playlist ? (string) $playlist['title'] : 'Плейлист не найден';
$coverUrl = $playlist ? trim((string) ($playlist['cover_url'] ?? '')) : '';

// =========================================================================
// СБОРКА EMBED-ПАРАМЕТРОВ ИЗ ВРУЧНУЮ ДОБАВЛЕННЫХ ТРЕКОВ
// =========================================================================

$manualYoutubeItems   = [];
$manualSoundcloudUrls = [];

foreach ($tracks as $t) {
    $tUrl = (string) ($t['url'] ?? '');

    $vid = extract_youtube_video_id($tUrl);
    if ($vid !== null && !in_array($vid, array_column($manualYoutubeItems, 'id'), true)) {
        $manualYoutubeItems[] = [
            'id'       => $vid,
            'title'    => (string) ($t['title'] ?? ''),
            'artist'   => (string) ($t['artist'] ?? ''),
            'duration' => format_duration($t['duration_seconds'] === null ? null : (string) $t['duration_seconds']),
        ];
    }

    $scClean = normalize_soundcloud_url($tUrl);
    if ($scClean !== null && !in_array($scClean, $manualSoundcloudUrls, true)) {
        $manualSoundcloudUrls[] = $scClean;
    }
}

$embed = $playlist
    ? playlist_embed((string) $playlist['url'], $manualYoutubeItems, $manualSoundcloudUrls)
    : null;

// Fallback: основной URL не дал embed, но в треках есть YouTube / SoundCloud
if ($playlist && $embed === null) {
    $origin = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off' ? 'https' : 'http')
              . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');

    if (count($manualYoutubeItems) > 0) {
        $ids     = array_column($manualYoutubeItems, 'id');
        $firstId = $ids[0];
        $params  = [
            'rel'            => '0',
            'modestbranding' => '1',
            'playsinline'    => '1',
            'enablejsapi'    => '1',
            'origin'         => $origin,
        ];
        if (count($ids) > 1) {
            $params['playlist'] = implode(',', $ids);
        }
        $embed = [
            'url'             => 'https://www.youtube-nocookie.com/embed/' . rawurlencode($firstId) . '?' . http_build_query($params),
            'height'          => count($ids) > 1 ? 360 : 260,
            'track_count'     => count($ids),
            'platform'        => 'youtube-music',
            'is_set'          => count($ids) > 1,
            'video_ids'       => $ids,
            'youtube_items'   => $manualYoutubeItems,
            'soundcloud_urls' => [],
        ];
    } elseif (count($manualSoundcloudUrls) > 0) {
        $firstSc  = $manualSoundcloudUrls[0];
        $embedUrl = build_soundcloud_embed_url($firstSc);
        if ($embedUrl !== null) {
            $embed = [
                'url'             => $embedUrl,
                'height'          => 142,
                'track_count'     => count($manualSoundcloudUrls),
                'platform'        => 'soundcloud',
                'is_set'          => str_contains($firstSc, '/sets/') || count($manualSoundcloudUrls) > 1,
                'video_ids'       => [],
                'youtube_items'   => [],
                'soundcloud_urls' => $manualSoundcloudUrls,
            ];
        }
    }
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#111312">
  <link rel="icon" type="image/png" href="/uploads/free-icon-font-spotify.png">
  <meta name="description" content="Плейлист нашего класса — музыка, которой хочется поделиться.">
  <title><?= h($title) ?> — Классная частота</title>
  <link rel="stylesheet" href="/assets/style.css">
  <link rel="stylesheet" href="/assets/admin.css">
</head>
<body class="detail-page">
  <header class="topbar">
    <a class="wordmark" href="/" aria-label="Классная частота — главная">
      <span class="wordmark-mark" aria-hidden="true"><span class="wordmark-glyph">♫</span></span>
      <span>классная<span class="wordmark-light">частота</span></span>
    </a>
    <a class="top-link" href="/">← Все плейлисты</a>
  </header>

  <main class="detail-main">
    <?php if (!$playlist): ?>
    <section class="not-found">
      <p class="eyebrow">404 · НЕ НАШЛИ ТРЕК</p>
      <h1>Такого плейлиста нет.</h1>
      <p>Возможно, ссылка устарела или в адресе опечатка.</p>
      <a class="hero-cta" href="/">Вернуться к подборкам <span aria-hidden="true">↗</span></a>
    </section>
    <?php else: ?>
    <a class="back-link" href="/"><span aria-hidden="true">←</span> Все плейлисты</a>

    <section class="detail-hero">
      <div class="detail-cover">
        <?php if ($coverUrl !== ''): ?>
          <img src="<?= h($coverUrl) ?>" alt="Обложка плейлиста «<?= h($playlist['title']) ?>»">
        <?php else: ?>
          <div class="cover-graphic">
            <div class="cover-title"><?= h($playlist['title']) ?></div>
            <div class="cover-index">CLASS MIX · <?= h(str_pad((string) $playlist['id'], 2, '0', STR_PAD_LEFT)) ?></div>
          </div>
        <?php endif; ?>
      </div>
      <div class="detail-copy">
        <p class="eyebrow">
          <span class="live-dot"></span>
          <?= h(music_platform((string) $playlist['url'])) ?>
          · <?= h(date('d.m.Y', strtotime((string) $playlist['created_at']))) ?>
          <?php if (isset($playlist['views']) && (int) $playlist['views'] > 0): ?>
            · 👁 <?= (int) $playlist['views'] ?>
          <?php endif; ?>
        </p>
        <h1><?= h($playlist['title']) ?></h1>
        <p class="detail-byline">Собрал(а) <strong><?= h($playlist['author']) ?></strong></p>
        <?php if (!empty($playlist['note'])): ?>
          <p class="detail-description"><?= h($playlist['note']) ?></p>
        <?php endif; ?>
        <?php if (valid_music_url((string) $playlist['url'])): ?>
          <a class="detail-open" href="<?= h($playlist['url']) ?>" target="_blank" rel="noopener noreferrer">
            Открыть на <?= h(music_platform((string) $playlist['url'])) ?> <span aria-hidden="true">↗</span>
          </a>
        <?php endif; ?>
      </div>
    </section>

    <section class="tracks-section" aria-labelledby="tracks-title">
      <div class="tracks-heading">
        <h2 id="tracks-title">Треклист и плеер</h2>
        <span id="tracks-counter-label">
          <?php if ($tracks !== []): ?>
            <?= h(str_pad((string) count($tracks), 2, '0', STR_PAD_LEFT)) ?>
            <?= count($tracks) === 1 ? 'ТРЕК' : 'ТРЕКОВ' ?>
          <?php elseif ($embed !== null && $embed['track_count'] > 1): ?>
            <?= (int) $embed['track_count'] ?> ТРЕКОВ В ПЛЕЕРЕ
          <?php elseif ($embed !== null): ?>
            ПЛЕЕР <?= h(strtoupper(music_platform((string) $playlist['url']))) ?>
          <?php else: ?>
            0 ТРЕКОВ
          <?php endif; ?>
        </span>
      </div>

      <?php if ($embed !== null): ?>
        <div class="playlist-embed-card playlist-embed-card--<?= h($embed['platform']) ?>">
          <div class="playlist-embed-bar">
            <span>
              ▶ <strong><?= h(music_platform((string) $playlist['url'])) ?></strong>
              <span id="player-status-hint">
                <?php if ($embed['track_count'] > 1): ?>
                  · треков: <strong><?= (int) $embed['track_count'] ?></strong>
                <?php endif; ?>
              </span>
            </span>

            <div class="playlist-embed-controls">

              <?php if ($embed['platform'] === 'soundcloud'): ?>
                <div class="volume-control" aria-label="Громкость SoundCloud">
                  <button type="button" class="widget-nav-btn volume-mute-btn" id="sc-mute-btn" title="Выключить звук">🔊</button>
                  <input type="range" id="sc-volume-slider" class="volume-slider"
                         min="0" max="100" value="100" step="1"
                         aria-label="Громкость">
                  <span class="volume-value" id="sc-volume-value">100%</span>
                </div>
              <?php elseif ($embed['platform'] === 'youtube' || $embed['platform'] === 'youtube-music'): ?>
                <div class="volume-control" aria-label="Громкость YouTube">
                  <button type="button" class="widget-nav-btn volume-mute-btn" id="yt-mute-btn" title="Выключить звук">🔊</button>
                  <input type="range" id="yt-volume-slider" class="volume-slider"
                         min="0" max="100" value="100" step="1"
                         aria-label="Громкость">
                  <span class="volume-value" id="yt-volume-value">100%</span>
                </div>
              <?php elseif ($embed['platform'] === 'spotify'): ?>
                <span class="volume-hint" title="Spotify-плеер имеет свой ползунок громкости">
                  🔉 Громкость — в плеере Spotify
                </span>
              <?php endif; ?>

              <?php if ($embed['platform'] === 'soundcloud' && ($embed['is_set'] || count($embed['soundcloud_urls']) > 1)): ?>
                <button type="button" class="widget-nav-btn" id="sc-prev-btn" title="Предыдущий трек">⏮ Назад</button>
                <button type="button" class="widget-nav-btn" id="sc-next-btn" title="Следующий трек">Вперёд ⏭</button>
              <?php elseif (!empty($embed['video_ids']) && count($embed['video_ids']) > 1): ?>
                <button type="button" class="widget-nav-btn" id="yt-prev-btn" title="Предыдущий трек">⏮ Назад</button>
                <button type="button" class="widget-nav-btn" id="yt-next-btn" title="Следующий трек">Вперёд ⏭</button>
              <?php endif; ?>

              <?php if (valid_music_url((string) $playlist['url'])): ?>
                <a href="<?= h($playlist['url']) ?>" target="_blank" rel="noopener noreferrer">
                  Оригинал ↗
                </a>
              <?php endif; ?>
            </div>
          </div>

          <?php if ($embed['platform'] === 'soundcloud'): ?>
            <div class="sc-dark-frame-wrap">
              <iframe
                id="main-playlist-iframe"
                src="<?= h($embed['url']) ?>"
                width="100%"
                height="142"
                scrolling="no"
                loading="lazy"
                frameborder="0"
                allow="autoplay"
                referrerpolicy="strict-origin-when-cross-origin"
                title="Плеер плейлиста «<?= h($playlist['title']) ?>»"
              ></iframe>
              <?php if ($coverUrl !== ''): ?>
                <img class="sc-cover-fix" src="<?= h($coverUrl) ?>" alt="">
              <?php endif; ?>
            </div>
          <?php else: ?>
            <iframe
              id="main-playlist-iframe"
              src="<?= h($embed['url']) ?>"
              width="100%"
              height="<?= (int) $embed['height'] ?>"
              loading="lazy"
              frameborder="0"
              allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture"
              referrerpolicy="strict-origin-when-cross-origin"
              allowfullscreen
              title="Плеер плейлиста «<?= h($playlist['title']) ?>»"
            ></iframe>
          <?php endif; ?>

          <?php if ($tracks === [] && !empty($embed['youtube_items']) && count($embed['youtube_items']) > 1): ?>
            <div id="yt-auto-tracklist" class="widget-embedded-tracklist">
              <?php foreach ($embed['youtube_items'] as $ytIdx => $ytItem): ?>
                <div class="widget-track-item <?= $ytIdx === 0 ? 'is-active' : '' ?>"
                     data-yt-id="<?= h($ytItem['id']) ?>"
                     data-track-index="<?= (int) $ytIdx ?>"
                     tabindex="0"
                     role="button"
                     onclick="playYoutubeByIndex(<?= (int) $ytIdx ?>)"
                     onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();playYoutubeByIndex(<?= (int) $ytIdx ?>);}">
                  <div class="widget-item-left">
                    <span class="widget-item-num"><?= $ytIdx === 0 ? '▶' : h(str_pad((string) ($ytIdx + 1), 2, '0', STR_PAD_LEFT)) ?></span>
                    <div class="widget-item-info">
                      <span class="widget-item-title"><?= h($ytItem['title']) ?></span>
                      <?php if ($ytItem['artist'] !== ''): ?>
                        <span class="widget-item-artist"><?= h($ytItem['artist']) ?></span>
                      <?php endif; ?>
                    </div>
                  </div>
                  <span class="widget-item-dur"><?= h($ytItem['duration']) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if ($embed['platform'] === 'soundcloud' && $tracks === []): ?>
            <div id="sc-auto-tracklist" class="widget-embedded-tracklist" hidden></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($tracks !== []): ?>
        <ol class="track-list">
          <?php foreach ($tracks as $index => $track): ?>
            <?php
              $trackUrl   = (string) ($track['url'] ?? '');
              $trackVid   = extract_youtube_video_id($trackUrl);
              $trackScUrl = normalize_soundcloud_url($trackUrl);

              $embedIndex = ($trackVid !== null && $embed !== null && !empty($embed['video_ids']))
                  ? array_search($trackVid, $embed['video_ids'], true)
                  : false;

              $canPlayYt = $embedIndex !== false && $embed['platform'] !== 'soundcloud';
              $canPlaySc = $trackScUrl !== null && $embed !== null && $embed['platform'] === 'soundcloud';
              $canPlayInWidget = $canPlayYt || $canPlaySc;
            ?>
            <li class="track-row <?= $canPlayInWidget ? 'track-row--playable' : '' ?>"
                <?php if ($canPlayYt): ?>
                  data-yt-id="<?= h($trackVid) ?>"
                  data-track-index="<?= (int) $embedIndex ?>"
                  tabindex="0"
                  onclick="playYoutubeByIndex(<?= (int) $embedIndex ?>)"
                  onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();playYoutubeByIndex(<?= (int) $embedIndex ?>);}"
                <?php elseif ($canPlaySc): ?>
                  data-sc-url="<?= h($trackScUrl) ?>"
                  data-sc-index="<?= (int) $index ?>"
                  tabindex="0"
                  onclick="playSoundcloudTrack(this)"
                  onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();playSoundcloudTrack(this);}"
                <?php endif; ?>
            >
              <span class="track-position"><?= h(str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)) ?></span>
              <span>
                <span class="track-name">
                  <?= h($track['title']) ?>
                  <?php if ($canPlayInWidget): ?>
                    <span class="track-play-badge">▶ Слушать</span>
                  <?php endif; ?>
                </span>
                <span class="track-artist"><?= h($track['artist']) ?> · добавил(а) <?= h($track['added_by']) ?></span>
                <?php if (!empty($track['note'])): ?>
                  <span class="track-note"><?= h($track['note']) ?></span>
                <?php endif; ?>
              </span>
              <span class="track-duration"><?= h(format_duration($track['duration_seconds'] === null ? null : (string) $track['duration_seconds'])) ?></span>
              <?php if (valid_music_url($trackUrl)): ?>
                <a class="track-link" href="<?= h($trackUrl) ?>" target="_blank" rel="noopener noreferrer" onclick="event.stopPropagation()" aria-label="Открыть трек «<?= h($track['title']) ?>»">↗</a>
              <?php else: ?>
                <span></span>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>

      <?php elseif ($embed !== null): ?>
        <p class="embed-hint">
          Используй кнопки <strong>⏮ / ⏭</strong> или выбери любой трек из списка в плеере.
          <a href="<?= h($playlist['url']) ?>" target="_blank" rel="noopener noreferrer">
            Открыть на <?= h(music_platform((string) $playlist['url'])) ?> ↗
          </a>
        </p>

      <?php else: ?>
        <div class="embed-fallback">
          <p>Не удалось получить список треков для встраивания. Открой подборку напрямую:</p>
          <a class="detail-open" href="<?= h($playlist['url']) ?>" target="_blank" rel="noopener noreferrer">
            Открыть на <?= h(music_platform((string) $playlist['url'])) ?> <span aria-hidden="true">↗</span>
          </a>
        </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </main>

  <footer class="site-footer">
    <a class="wordmark footer-mark" href="/">
      <span class="wordmark-mark" aria-hidden="true"><span class="wordmark-glyph">♫</span></span>
      <span>классная<span class="wordmark-light">частота</span></span>
    </a>
    <p>Собрано с любовью и хорошим вкусом.</p>
    <span>© НАШ КЛАСС</span>
  </footer>

  <?php if ($embed !== null && !empty($embed['video_ids']) && $embed['platform'] !== 'spotify' && $embed['platform'] !== 'soundcloud'): ?>
  <script src="https://www.youtube.com/iframe_api"></script>
  <script>
  (function () {
    'use strict';

    const PLAYLIST_VIDEO_IDS = <?= json_encode(array_values($embed['video_ids']), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const IFRAME_ID = 'main-playlist-iframe';

    let player = null;
    let playerReady = false;
    let playlistLoadedInApi = false;
    let currentIndex = 0;
    let pendingIndex = null;

    // ---------- Громкость YouTube ----------
    const ytVolumeSlider = document.getElementById('yt-volume-slider');
    const ytVolumeValue  = document.getElementById('yt-volume-value');
    const ytMuteBtn      = document.getElementById('yt-mute-btn');
    let lastYtVolume = 100;

    function updateYtVolumeUI(vol) {
      vol = Math.max(0, Math.min(100, Math.round(Number(vol) || 0)));
      if (ytVolumeSlider) ytVolumeSlider.value = String(vol);
      if (ytVolumeValue)  ytVolumeValue.textContent = vol + '%';
      if (ytMuteBtn)      ytMuteBtn.textContent = vol === 0 ? '🔇' : (vol < 50 ? '🔉' : '🔊');
    }

    function applyYtVolume(vol) {
      if (!player || !playerReady) return;
      try {
        if (typeof player.setVolume === 'function') {
          player.setVolume(vol);
        }
      } catch (err) { /* ignore */ }
    }

    if (ytVolumeSlider) {
      ytVolumeSlider.addEventListener('input', function () {
        const v = Number(this.value);
        applyYtVolume(v);
        updateYtVolumeUI(v);
      });
    }

    if (ytMuteBtn) {
      ytMuteBtn.addEventListener('click', function () {
        if (!player || !playerReady) return;
        let current = 100;
        try {
          if (typeof player.getVolume === 'function') {
            current = Number(player.getVolume());
          }
        } catch (err) { /* ignore */ }

        if (current > 0) {
          lastYtVolume = current;
          applyYtVolume(0);
          updateYtVolumeUI(0);
        } else {
          const restore = lastYtVolume > 0 ? lastYtVolume : 100;
          applyYtVolume(restore);
          updateYtVolumeUI(restore);
        }
      });
    }

    function initYtPlayer() {
      const frame = document.getElementById(IFRAME_ID);
      if (!frame || typeof YT === 'undefined' || !YT.Player) return;

      player = new YT.Player(IFRAME_ID, {
        events: {
          onReady: function () {
            playerReady = true;

            // Стартовая громкость из слайдера
            const initialVol = ytVolumeSlider ? Number(ytVolumeSlider.value) : 100;
            applyYtVolume(initialVol);
            updateYtVolumeUI(initialVol);

            if (pendingIndex !== null) {
              const target = pendingIndex;
              pendingIndex = null;
              switchToIndex(target);
            }
          },
          onStateChange: function (e) {
            if (e.data === YT.PlayerState.PLAYING && player && typeof player.getPlaylistIndex === 'function') {
              try {
                const idx = player.getPlaylistIndex();
                if (typeof idx === 'number' && idx >= 0) {
                  currentIndex = idx;
                  highlightActiveIndex(idx);
                }
              } catch (err) { /* ignore */ }
            }
          }
        }
      });
    }

    if (typeof YT !== 'undefined' && YT.Player) {
      initYtPlayer();
    } else {
      window.onYouTubeIframeAPIReady = initYtPlayer;
    }

    function highlightActiveIndex(index) {
      document.querySelectorAll('#yt-auto-tracklist .widget-track-item').forEach(function (item, i) {
        const active = i === index;
        item.classList.toggle('is-active', active);
        const numEl = item.querySelector('.widget-item-num');
        if (numEl) {
          numEl.textContent = active ? '▶' : String(i + 1).padStart(2, '0');
        }
        if (active) {
          item.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
      });

      document.querySelectorAll('.track-row--playable').forEach(function (row) {
        const rowIdx = parseInt(row.getAttribute('data-track-index'), 10);
        row.classList.toggle('track-row--active', rowIdx === index);
      });
    }

    function switchToIndex(index) {
      if (PLAYLIST_VIDEO_IDS.length === 0) return;
      if (index < 0) index = PLAYLIST_VIDEO_IDS.length - 1;
      if (index >= PLAYLIST_VIDEO_IDS.length) index = 0;

      currentIndex = index;
      highlightActiveIndex(index);

      const frame = document.getElementById(IFRAME_ID);
      if (frame && frame.scrollIntoView) {
        frame.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }

      if (playerReady && player && typeof player.playVideoAt === 'function') {
        try {
          if (!playlistLoadedInApi && typeof player.cuePlaylist === 'function') {
            player.cuePlaylist(PLAYLIST_VIDEO_IDS, index, 0);
            playlistLoadedInApi = true;
          }
          player.playVideoAt(index);
          return;
        } catch (err) { /* fallback below */ }
      }

      pendingIndex = index;
      if (frame) {
        const rotatedIds = PLAYLIST_VIDEO_IDS.slice(index).concat(PLAYLIST_VIDEO_IDS.slice(0, index));
        const params = new URLSearchParams({
          playlist:       rotatedIds.join(','),
          autoplay:       '1',
          rel:            '0',
          modestbranding: '1',
          playsinline:    '1',
          iv_load_policy: '3',
          enablejsapi:    '1',
          origin:         window.location.origin
        });
        frame.src = 'https://www.youtube-nocookie.com/embed/'
          + encodeURIComponent(rotatedIds[0])
          + '?' + params.toString();
      }
    }

    window.playYoutubeByIndex = function (idx) {
      switchToIndex(idx);
    };

    const ytPrevBtn = document.getElementById('yt-prev-btn');
    const ytNextBtn = document.getElementById('yt-next-btn');
    if (ytPrevBtn) {
      ytPrevBtn.addEventListener('click', function () {
        switchToIndex(currentIndex - 1);
      });
    }
    if (ytNextBtn) {
      ytNextBtn.addEventListener('click', function () {
        switchToIndex(currentIndex + 1);
      });
    }
  })();
  </script>
  <?php endif; ?>

  <?php if ($embed !== null && $embed['platform'] === 'soundcloud'): ?>
  <script src="https://w.soundcloud.com/player/api.js"></script>
  <script>
    (function () {
      const iframe = document.getElementById('main-playlist-iframe');
      if (!iframe || typeof SC === 'undefined') return;

      const widget = SC.Widget(iframe);
      const manualUrls = <?= json_encode(array_values($embed['soundcloud_urls']), JSON_UNESCAPED_SLASHES) ?>;
      const isSet = <?= $embed['is_set'] ? 'true' : 'false' ?>;
      let currentManualIndex = 0;

      // ---------- Громкость SoundCloud ----------
      const scVolumeSlider = document.getElementById('sc-volume-slider');
      const scVolumeValue  = document.getElementById('sc-volume-value');
      const scMuteBtn      = document.getElementById('sc-mute-btn');
      let lastScVolume = 100;

      function updateScVolumeUI(vol) {
        vol = Math.max(0, Math.min(100, Math.round(Number(vol) || 0)));
        if (scVolumeSlider) scVolumeSlider.value = String(vol);
        if (scVolumeValue)  scVolumeValue.textContent = vol + '%';
        if (scMuteBtn)      scMuteBtn.textContent = vol === 0 ? '🔇' : (vol < 50 ? '🔉' : '🔊');
      }

      if (scVolumeSlider) {
        scVolumeSlider.addEventListener('input', function () {
          const v = Number(this.value);
          widget.setVolume(v);
          updateScVolumeUI(v);
        });
      }

      if (scMuteBtn) {
        scMuteBtn.addEventListener('click', function () {
          widget.getVolume(function (vol) {
            const current = Number(vol);
            if (current > 0) {
              lastScVolume = current;
              widget.setVolume(0);
              updateScVolumeUI(0);
            } else {
              const restore = lastScVolume > 0 ? lastScVolume : 100;
              widget.setVolume(restore);
              updateScVolumeUI(restore);
            }
          });
        });
      }

      // ---------- Утилиты ----------
      function formatMs(ms) {
        if (!ms || ms <= 0) return '';
        const totalSec = Math.floor(ms / 1000);
        const min = Math.floor(totalSec / 60);
        const sec = String(totalSec % 60).padStart(2, '0');
        return min + ':' + sec;
      }

      function highlightManualRow(index) {
        document.querySelectorAll('.track-row[data-sc-url]').forEach(function (row, i) {
          row.classList.toggle('track-row--active', i === index);
        });
      }

      function highlightAutoList(index) {
        document.querySelectorAll('#sc-auto-tracklist .widget-track-item').forEach(function (item, i) {
          const active = i === index;
          item.classList.toggle('is-active', active);
          const numEl = item.querySelector('.widget-item-num');
          if (numEl) {
            numEl.textContent = active ? '▶' : String(i + 1).padStart(2, '0');
          }
          if (active) {
            item.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          }
        });
      }

      function renderSoundcloudTracklist() {
        widget.getSounds(function (sounds) {
          if (!Array.isArray(sounds) || sounds.length <= 1) return;

          const loadedSounds = sounds
            .map((sound, originalIdx) => ({ sound, originalIdx }))
            .filter(item => item.sound && typeof item.sound.title === 'string' && item.sound.title.trim() !== '');

          const counterLabel = document.getElementById('tracks-counter-label');
          if (counterLabel && counterLabel.textContent.includes('ПЛЕЕР')) {
            counterLabel.textContent = sounds.length + ' ТРЕКОВ В ПЛЕЕРЕ';
          }

          const statusHint = document.getElementById('player-status-hint');
          if (statusHint) {
            statusHint.innerHTML = ' · треков в сете: <strong>' + sounds.length + '</strong>';
          }

          const autoList = document.getElementById('sc-auto-tracklist');
          if (!autoList) return;

          autoList.innerHTML = '';
          loadedSounds.forEach(({ sound, originalIdx }, displayIdx) => {
            const row = document.createElement('div');
            row.className = 'widget-track-item' + (originalIdx === 0 ? ' is-active' : '');
            row.dataset.soundIndex = String(originalIdx);

            const titleText  = sound.title.trim();
            const artistText = (sound.user && sound.user.username) ? sound.user.username : '';

            row.innerHTML =
              '<div class="widget-item-left">' +
                '<span class="widget-item-num">' + (originalIdx === 0 ? '▶' : String(displayIdx + 1).padStart(2, '0')) + '</span>' +
                '<div class="widget-item-info">' +
                  '<span class="widget-item-title"></span>' +
                  (artistText ? '<span class="widget-item-artist"></span>' : '') +
                '</div>' +
              '</div>' +
              '<span class="widget-item-dur">' + formatMs(sound.duration) + '</span>';

            row.querySelector('.widget-item-title').textContent = titleText;
            if (artistText) {
              row.querySelector('.widget-item-artist').textContent = artistText;
            }

            row.addEventListener('click', function () {
              widget.skip(originalIdx);
              widget.play();
              highlightAutoList(displayIdx);
            });
            autoList.appendChild(row);
          });

          autoList.hidden = loadedSounds.length === 0;
        });
      }

      // ---------- События виджета ----------
      widget.bind(SC.Widget.Events.READY, function () {
        // 1. Инициализация громкости
        widget.getVolume(function (vol) {
          updateScVolumeUI(vol);
        });
        // 2. Треклист
        renderSoundcloudTracklist();
      });

      widget.bind(SC.Widget.Events.PLAY, function () {
        renderSoundcloudTracklist();
        widget.getCurrentSoundIndex(function (idx) {
          if (typeof idx === 'number') {
            const items = Array.from(document.querySelectorAll('#sc-auto-tracklist .widget-track-item'));
            const displayIdx = items.findIndex(el => Number(el.dataset.soundIndex) === idx);
            if (displayIdx >= 0) highlightAutoList(displayIdx);
          }
        });
      });

      widget.bind(SC.Widget.Events.FINISH, function () {
        if (!isSet && manualUrls.length > 1 && currentManualIndex + 1 < manualUrls.length) {
          loadManualTrack(currentManualIndex + 1);
        }
      });

      // ---------- Ручное переключение ----------
      function loadManualTrack(index) {
        if (index < 0 || index >= manualUrls.length) return;
        currentManualIndex = index;
        highlightManualRow(index);
        widget.load(manualUrls[index], {
          color: '#0a3ae7',
          auto_play: true,
          hide_related: true,
          show_comments: false,
          show_user: true,
          show_reposts: false,
          show_teaser: false,
          visual: false
        });
      }

      const prevBtn = document.getElementById('sc-prev-btn');
      const nextBtn = document.getElementById('sc-next-btn');

      if (prevBtn) {
        prevBtn.addEventListener('click', function () {
          if (isSet) {
            widget.prev();
          } else if (manualUrls.length > 1) {
            loadManualTrack((currentManualIndex - 1 + manualUrls.length) % manualUrls.length);
          }
        });
      }

      if (nextBtn) {
        nextBtn.addEventListener('click', function () {
          if (isSet) {
            widget.next();
          } else if (manualUrls.length > 1) {
            loadManualTrack((currentManualIndex + 1) % manualUrls.length);
          }
        });
      }

      window.playSoundcloudTrack = function (el) {
        const scUrl = el.getAttribute('data-sc-url');
        if (!scUrl) return;
        const idx = manualUrls.indexOf(scUrl);
        if (idx >= 0) {
          loadManualTrack(idx);
        } else {
          widget.load(scUrl, {
            color: '#0a3ae7',
            auto_play: true,
            hide_related: true,
            show_comments: false,
            show_user: true,
            show_reposts: false,
            show_teaser: false,
            visual: false
          });
        }
        iframe.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      };
    })();
  </script>
  <?php endif; ?>
</body>
</html>