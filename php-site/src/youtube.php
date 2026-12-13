<?php
declare(strict_types=1);

/**
 * Название и автор через официальный YouTube oEmbed (без API-ключа).
 *
 * @return array{title:string,artist:string}
 */
function fetch_youtube_oembed_meta(string $videoId): array
{
    $oembedUrl = 'https://www.youtube.com/oembed?url='
        . rawurlencode('https://www.youtube.com/watch?v=' . $videoId)
        . '&format=json';

    $json = _yt_http_get($oembedUrl, 4, 'application/json');
    if ($json !== null && $json !== '') {
        $data = json_decode($json, true);
        if (is_array($data) && !empty($data['title']) && is_string($data['title'])) {
            $rawTitle  = trim($data['title']);
            $rawArtist = trim((string) ($data['author_name'] ?? ''));
            $rawArtist = preg_replace('/\s*-\s*Topic$/i', '', $rawArtist) ?? $rawArtist;
            return ['title' => $rawTitle, 'artist' => $rawArtist];
        }
    }

    return ['title' => '', 'artist' => ''];
}

/**
 * @return array<int, array{id:string, title:string, artist:string, duration:string}>
 */
function extract_youtube_playlist_items(string $listId, ?string $fallbackVideoId = null): array
{
    if (preg_match('/^[A-Za-z0-9_-]{10,64}$/', $listId) !== 1) {
        if ($fallbackVideoId !== null) {
            $meta = fetch_youtube_oembed_meta($fallbackVideoId);
            return [[
                'id'       => $fallbackVideoId,
                'title'    => $meta['title'] !== '' ? $meta['title'] : 'Трек #1',
                'artist'   => $meta['artist'],
                'duration' => '',
            ]];
        }
        return [];
    }

    $cacheFile = sys_get_temp_dir() . '/yt_pl_v7_' . hash('sha256', $listId) . '.json';
    if (is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < 43200) {
        $cached = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached) && $cached !== []) {
            return $cached;
        }
    }

    $targetUrl = 'https://www.youtube.com/playlist?list=' . rawurlencode($listId) . '&hl=ru';

    $context = stream_context_create([
        'http' => [
            'method'          => 'GET',
            'timeout'         => 10,
            'ignore_errors'   => true,
            'follow_location' => 1,
            'max_redirects'   => 5,
            'header'          => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36\r\n"
                               . "Accept-Language: ru-RU,ru;q=0.9,en;q=0.8\r\n"
                               . "Cookie: CONSENT=YES+cb.20230531-07-p0.en+FX+908; SOCS=CAI\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);

    $html  = @file_get_contents($targetUrl, false, $context);
    $items = [];
    $seen  = [];

    if (is_string($html) && $html !== '') {
        $data = _extract_yt_initial_data($html);
        if (is_array($data)) {
            _yt_walk_for_tracks($data, $items, $seen);
        }

        if ($items === [] && preg_match_all(
            '/"(?:playlistVideoRenderer|playlistPanelVideoRenderer|watchEndpoint)"\s*:\s*\{[^}]*"videoId"\s*:\s*"([A-Za-z0-9_-]{11})"/s',
            $html,
            $m
        )) {
            foreach ($m[1] as $vid) {
                if (!isset($seen[$vid])) {
                    $seen[$vid] = true;
                    $items[] = ['id' => $vid, 'title' => '', 'artist' => '', 'duration' => ''];
                }
            }
        }
    }

    if ($fallbackVideoId !== null && preg_match('/^[A-Za-z0-9_-]{11}$/', $fallbackVideoId) && !isset($seen[$fallbackVideoId])) {
        array_unshift($items, ['id' => $fallbackVideoId, 'title' => '', 'artist' => '', 'duration' => '']);
    }

    $items = array_slice($items, 0, 50);

    foreach ($items as $idx => &$item) {
        if ($item['title'] === '') {
            $meta = fetch_youtube_oembed_meta($item['id']);
            if ($meta['title'] !== '') {
                $item['title']  = $meta['title'];
                $item['artist'] = $meta['artist'];
            } else {
                $item['title'] = 'Трек #' . ($idx + 1);
            }
        }
    }
    unset($item);

    if (count($items) > 0) {
        @file_put_contents($cacheFile, json_encode($items, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    return $items;
}

function _extract_yt_initial_data(string $html): ?array
{
    $patterns = [
        '/(?:var\s+)?ytInitialData\s*=\s*\{/',
        '/window\[["\']ytInitialData["\']\]\s*=\s*\{/',
        '/window\.ytInitialData\s*=\s*\{/',
    ];

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $html, $startMatch, PREG_OFFSET_CAPTURE)) {
            $startPos = $startMatch[0][1] + strlen($startMatch[0][0]) - 1;
            $endPos   = _find_json_end($html, $startPos);
            if ($endPos > $startPos) {
                $json = substr($html, $startPos, $endPos - $startPos + 1);
                $data = json_decode($json, true);
                if (is_array($data)) {
                    return $data;
                }
            }
        }
    }
    return null;
}

function _find_json_end(string $html, int $startPos): int
{
    $length   = strlen($html);
    $depth    = 0;
    $inString = false;
    $escape   = false;

    for ($i = $startPos; $i < $length; $i++) {
        $ch = $html[$i];
        if ($inString) {
            if ($escape)          { $escape = false; }
            elseif ($ch === '\\') { $escape = true; }
            elseif ($ch === '"')  { $inString = false; }
            continue;
        }
        if ($ch === '"')     { $inString = true; }
        elseif ($ch === '{') { $depth++; }
        elseif ($ch === '}') {
            $depth--;
            if ($depth === 0) {
                return $i;
            }
        }
    }
    return -1;
}

function _yt_walk_for_tracks(array $data, array &$items, array &$seen): void
{
    $stack = [$data];
    while ($stack !== []) {
        $node = array_pop($stack);
        if (!is_array($node)) {
            continue;
        }

        if (isset($node['playlistVideoRenderer']) && is_array($node['playlistVideoRenderer'])) {
            $r   = $node['playlistVideoRenderer'];
            $vid = $r['videoId'] ?? '';
            if (is_string($vid) && preg_match('/^[A-Za-z0-9_-]{11}$/', $vid) && !isset($seen[$vid])) {
                $seen[$vid] = true;
                $artist = _yt_render_text($r['shortBylineText'] ?? ($r['longBylineText'] ?? null), '');
                $artist = preg_replace('/\s*-\s*Topic$/i', '', $artist) ?? $artist;
                $items[] = [
                    'id'       => $vid,
                    'title'    => _yt_render_text($r['title'] ?? null, ''),
                    'artist'   => $artist,
                    'duration' => _yt_render_text($r['lengthText'] ?? null, ''),
                ];
            }
            continue;
        }

        if (isset($node['playlistPanelVideoRenderer']) && is_array($node['playlistPanelVideoRenderer'])) {
            $r   = $node['playlistPanelVideoRenderer'];
            $vid = $r['videoId'] ?? '';
            if (is_string($vid) && preg_match('/^[A-Za-z0-9_-]{11}$/', $vid) && !isset($seen[$vid])) {
                $seen[$vid] = true;
                $artist = _yt_render_text($r['shortBylineText'] ?? ($r['longBylineText'] ?? null), '');
                $artist = preg_replace('/\s*-\s*Topic$/i', '', $artist) ?? $artist;
                $items[] = [
                    'id'       => $vid,
                    'title'    => _yt_render_text($r['title'] ?? null, ''),
                    'artist'   => $artist,
                    'duration' => _yt_render_text($r['lengthText'] ?? null, ''),
                ];
            }
            continue;
        }

        if (isset($node['musicResponsiveListItemRenderer']) && is_array($node['musicResponsiveListItemRenderer'])) {
            $r   = $node['musicResponsiveListItemRenderer'];
            $vid = $r['playlistItemData']['videoId'] ?? '';
            if (is_string($vid) && preg_match('/^[A-Za-z0-9_-]{11}$/', $vid) && !isset($seen[$vid])) {
                $seen[$vid] = true;
                $items[] = _parse_music_responsive_item($r);
            }
            continue;
        }

        if (isset($node['compactVideoRenderer']) && is_array($node['compactVideoRenderer'])) {
            $r   = $node['compactVideoRenderer'];
            $vid = $r['videoId'] ?? '';
            if (is_string($vid) && preg_match('/^[A-Za-z0-9_-]{11}$/', $vid) && !isset($seen[$vid])) {
                $seen[$vid] = true;
                $artist = _yt_render_text($r['shortBylineText'] ?? null, '');
                $artist = preg_replace('/\s*-\s*Topic$/i', '', $artist) ?? $artist;
                $items[] = [
                    'id'       => $vid,
                    'title'    => _yt_render_text($r['title'] ?? null, ''),
                    'artist'   => $artist,
                    'duration' => _yt_render_text($r['lengthText'] ?? null, ''),
                ];
            }
            continue;
        }

        if (isset($node['richItemRenderer']['content']) && is_array($node['richItemRenderer']['content'])) {
            $stack[] = $node['richItemRenderer']['content'];
            continue;
        }

        foreach ($node as $child) {
            if (is_array($child)) {
                $stack[] = $child;
            }
        }
    }
}

function _yt_render_text(mixed $node, string $default = ''): string
{
    if (!is_array($node)) {
        return $default;
    }
    if (isset($node['simpleText']) && is_string($node['simpleText'])) {
        return trim($node['simpleText']);
    }
    if (isset($node['runs']) && is_array($node['runs'])) {
        $parts = [];
        foreach ($node['runs'] as $run) {
            if (isset($run['text']) && is_string($run['text'])) {
                $parts[] = $run['text'];
            }
        }
        $result = trim(implode('', $parts));
        return $result !== '' ? $result : $default;
    }
    return $default;
}

function _parse_music_responsive_item(array $r): array
{
    $title    = '';
    $artist   = '';
    $duration = '';

    if (isset($r['flexColumns'][0]['musicResponsiveListItemFlexColumnRenderer']['text'])) {
        $title = _yt_render_text($r['flexColumns'][0]['musicResponsiveListItemFlexColumnRenderer']['text'], '');
    }
    if (isset($r['flexColumns'][1]['musicResponsiveListItemFlexColumnRenderer']['text'])) {
        $artist = _extract_first_run($r['flexColumns'][1]['musicResponsiveListItemFlexColumnRenderer']['text']);
    }
    if (isset($r['fixedColumns'][0]['musicResponsiveListItemFixedColumnRenderer']['text'])) {
        $duration = _yt_render_text($r['fixedColumns'][0]['musicResponsiveListItemFixedColumnRenderer']['text'], '');
    }

    return [
        'id'       => (string) ($r['playlistItemData']['videoId'] ?? ''),
        'title'    => $title,
        'artist'   => $artist,
        'duration' => $duration,
    ];
}

function _extract_first_run(array $node): string
{
    if (!isset($node['runs']) || !is_array($node['runs'])) {
        return _yt_render_text($node, '');
    }
    foreach ($node['runs'] as $run) {
        if (!isset($run['text']) || !is_string($run['text'])) {
            continue;
        }
        $text = trim($run['text']);
        if ($text === '' || $text === '•' || $text === '·' || preg_match('/^\d{1,2}:\d{2}/', $text)) {
            continue;
        }
        return $text;
    }
    return '';
}

/**
 * Простой GET, не зависящий от _http_get() из bootstrap.php.
 */
function _yt_http_get(string $url, int $timeout = 6, string $accept = 'application/json'): ?string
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
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);

    $data = @file_get_contents($url, false, $context);
    return is_string($data) ? $data : null;
}