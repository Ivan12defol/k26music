<?php
declare(strict_types=1);

const MEDIA_PLATFORM_SPOTIFY    = 'Spotify';
const MEDIA_PLATFORM_SOUNDCLOUD = 'SoundCloud';
const MEDIA_PLATFORM_YOUTUBE    = 'YouTube Music';
const MEDIA_PLATFORM_UNKNOWN    = 'Музыка';

// =========================================================================
// Классификация ссылок
// =========================================================================

/**
 * Классифицирует ссылку: платформа + тип ресурса.
 *
 * @return array{platform:string, type:string}|null
 *   platform: 'Spotify' | 'SoundCloud' | 'YouTube Music'
 *   type: 'playlist' | 'album' | 'track' | 'video' | 'set' | 'short' | 'artist' | 'show' | 'episode'
 */
function classify_music_url(string $url): ?array
{
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return null;
    }
    if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
        return null;
    }

    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    $path = (string) parse_url($url, PHP_URL_PATH);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    // ---- Spotify ----
    if ($host === 'spotify.link' || $host === 'spotify.com' || str_ends_with($host, '.spotify.com')) {
        if ($host === 'spotify.link') {
            return ['platform' => MEDIA_PLATFORM_SPOTIFY, 'type' => 'short'];
        }
        $cleanPath = preg_replace('#^/intl-[a-z]{2}(-[a-z]{2})?#i', '', $path);
        if (preg_match('#^/(track|playlist|album|artist|episode|show)/[A-Za-z0-9]+#', (string) $cleanPath, $m)) {
            return ['platform' => MEDIA_PLATFORM_SPOTIFY, 'type' => $m[1]];
        }
        return null;
    }

    // ---- SoundCloud ----
    if ($host === 'soundcloud.com' || str_ends_with($host, '.soundcloud.com')) {
        if ($host === 'on.soundcloud.com' || $host === 'm.soundcloud.com') {
            return ['platform' => MEDIA_PLATFORM_SOUNDCLOUD, 'type' => 'short'];
        }
        return [
            'platform' => MEDIA_PLATFORM_SOUNDCLOUD,
            'type'     => str_contains($path, '/sets/') ? 'set' : 'track',
        ];
    }

    // ---- YouTube / YouTube Music ----
    if (
        $host === 'music.youtube.com' || $host === 'youtube.com'
        || $host === 'www.youtube.com' || $host === 'm.youtube.com'
        || $host === 'youtu.be'
    ) {
        if (!empty($query['list'])) {
            return ['platform' => MEDIA_PLATFORM_YOUTUBE, 'type' => 'playlist'];
        }
        if (!empty($query['v']) || $host === 'youtu.be' || preg_match('#^/(shorts|embed|live)/#', $path)) {
            return ['platform' => MEDIA_PLATFORM_YOUTUBE, 'type' => 'video'];
        }
        return null;
    }

    return null;
}

function music_platform(string $url): string
{
    return classify_music_url($url)['platform'] ?? MEDIA_PLATFORM_UNKNOWN;
}

function valid_music_url(string $url): bool
{
    return classify_music_url($url) !== null;
}

// =========================================================================
// YouTube helpers
// =========================================================================

/**
 * Извлекает video id из любого формата YouTube-ссылки.
 * Поддерживает: youtu.be/ID, watch?v=ID, /shorts/ID, /embed/ID, /live/ID, music.youtube.com.
 */
function extract_youtube_video_id(string $url): ?string
{
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return null;
    }
    $host = strtolower($parts['host'] ?? '');
    $path = $parts['path'] ?? '';
    parse_str($parts['query'] ?? '', $query);

    if ($host === 'youtu.be') {
        $id = trim(explode('/', ltrim($path, '/'))[0] ?? '');
        return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
    }

    if (isset($query['v']) && preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $query['v'])) {
        return (string) $query['v'];
    }

    if (preg_match('#^/(?:shorts|embed|live)/([A-Za-z0-9_-]{11})#', $path, $m)) {
        return $m[1];
    }

    return null;
}

/**
 * Извлекает ID YouTube-плейлиста из URL.
 */
function extract_youtube_playlist_id(string $url): ?string
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $listId = isset($query['list']) && is_string($query['list']) ? trim($query['list']) : '';
    return preg_match('/^[A-Za-z0-9_-]{10,64}$/', $listId) ? $listId : null;
}

/** @deprecated используйте extract_youtube_video_id() */
function _extract_youtube_video_id(string $url): ?string
{
    return extract_youtube_video_id($url);
}

// =========================================================================
// Обложки
// =========================================================================

/**
 * Возвращает URL обложки для плейлиста/трека. Кеширует на 12 часов.
 */
function fetch_cover_url(string $url): ?string
{
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }

    $cacheFile = sys_get_temp_dir() . '/cover_url_' . hash('sha256', $url) . '.json';
    if (is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < 43200) {
        $cached = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached) && array_key_exists('url', $cached)) {
            return $cached['url'] !== '' ? (string) $cached['url'] : null;
        }
    }

    $cover = _fetch_cover_uncached($url);

    @file_put_contents($cacheFile, json_encode(['url' => $cover ?? ''], JSON_UNESCAPED_UNICODE), LOCK_EX);

    return $cover;
}

function _fetch_cover_uncached(string $url): ?string
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));

    // Spotify oEmbed
    if ($host === 'spotify.com' || str_ends_with($host, '.spotify.com') || $host === 'spotify.link') {
        return _fetch_oembed_thumbnail('https://open.spotify.com/oembed?url=' . urlencode($url));
    }

    // SoundCloud oEmbed
    if ($host === 'soundcloud.com' || str_ends_with($host, '.soundcloud.com')) {
        return _fetch_oembed_thumbnail('https://soundcloud.com/oembed?url=' . urlencode($url) . '&format=json');
    }

    // YouTube — по video id напрямую, без HTTP-запроса
    if (
        $host === 'music.youtube.com' || $host === 'youtube.com'
        || $host === 'www.youtube.com' || $host === 'm.youtube.com'
        || $host === 'youtu.be'
    ) {
        $videoId = extract_youtube_video_id($url);
        if ($videoId !== null) {
            return 'https://i.ytimg.com/vi/' . $videoId . '/hqdefault.jpg';
        }
        return _fetch_og_image($url);
    }

    return null;
}

function _fetch_oembed_thumbnail(string $endpoint): ?string
{
    if (!_is_safe_external_url($endpoint)) {
        return null;
    }

    $response = _http_get($endpoint, 6, 'application/json');
    if ($response === null) {
        return null;
    }

    $data = json_decode($response, true);
    if (!is_array($data) || empty($data['thumbnail_url']) || !is_string($data['thumbnail_url'])) {
        return null;
    }

    $thumb = trim($data['thumbnail_url']);
    if (!filter_var($thumb, FILTER_VALIDATE_URL)) {
        return null;
    }
    if (strtolower((string) parse_url($thumb, PHP_URL_SCHEME)) !== 'https') {
        return null;
    }
    return $thumb;
}

function _fetch_og_image(string $url): ?string
{
    if (!_is_safe_external_url($url)) {
        return null;
    }

    // og:image всегда в <head>, качаем только первые 200 КБ
    $html = _http_get($url, 6, 'text/html', 200 * 1024);
    if ($html === null) {
        return null;
    }

    $patterns = [
        '/<meta\s+(?:property|name)=["\']og:image["\']\s+content=["\']([^"\']+)["\']/i',
        '/<meta\s+content=["\']([^"\']+)["\']\s+(?:property|name)=["\']og:image["\']/i',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $html, $m)) {
            $img = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (filter_var($img, FILTER_VALIDATE_URL)
                && strtolower((string) parse_url($img, PHP_URL_SCHEME)) === 'https') {
                return $img;
            }
        }
    }
    return null;
}

/**
 * Скачивает внешнюю обложку и сохраняет локально в /uploads/covers/.
 */
function download_cover_to_local(string $remoteUrl): ?string
{
    if (!_is_safe_external_url($remoteUrl)) {
        return null;
    }

    $data = _http_get($remoteUrl, 8, 'image/*');
    if ($data === null || $data === '') {
        return null;
    }
    if (strlen($data) > 5 * 1024 * 1024) {
        return null;
    }

    $info = @getimagesizefromstring($data);
    if ($info === false || !isset($info['mime'])) {
        return null;
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($allowed[$info['mime']])) {
        return null;
    }
    if (($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1 || ($info[0] ?? 0) > 6000 || ($info[1] ?? 0) > 6000) {
        return null;
    }

    if (!is_dir(cover_directory()) && !mkdir(cover_directory(), 0750, true) && !is_dir(cover_directory())) {
        return null;
    }
    if (!is_writable(cover_directory())) {
        return null;
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$info['mime']];
    $target   = cover_directory() . '/' . $filename;
    if (@file_put_contents($target, $data) === false) {
        return null;
    }
    @chmod($target, 0644);

    return '/uploads/covers/' . $filename;
}

function auto_cover_from_url(string $url): ?string
{
    $remote = fetch_cover_url($url);
    if ($remote === null) {
        return null;
    }
    return download_cover_to_local($remote);
}

// =========================================================================
// Низкоуровневые HTTP-хелперы
// =========================================================================

/**
 * Проверяет, что URL ведёт на публичный хост (защита от SSRF).
 */
function _is_safe_external_url(string $url): bool
{
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if ($scheme !== 'https' && $scheme !== 'http') {
        return false;
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if ($host === '' || $host === 'localhost') {
        return false;
    }

    $ips = @gethostbynamel($host);
    if (!is_array($ips) || $ips === []) {
        return false;
    }
    foreach ($ips as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
    }
    return true;
}

/**
 * GET-запрос с таймаутом. Возвращает тело или null.
 * Если $maxBytes > 0, читает не больше этого количества байт.
 */
function _http_get(string $url, int $timeout = 6, string $accept = 'text/html', int $maxBytes = 0): ?string
{
    $context = stream_context_create([
        'http' => [
            'method'          => 'GET',
            'timeout'         => $timeout,
            'ignore_errors'   => true,
            'follow_location' => 1,
            'max_redirects'   => 3,
            'header'          => "User-Agent: ClassPlaylistBot/1.0\r\nAccept: {$accept}\r\n",
        ],
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ]);

    if ($maxBytes > 0) {
        $handle = @fopen($url, 'rb', false, $context);
        if ($handle === false) {
            return null;
        }
        $data = @fread($handle, $maxBytes);
        @fclose($handle);
        return is_string($data) ? $data : null;
    }

    $data = @file_get_contents($url, false, $context);
    return is_string($data) ? $data : null;
}