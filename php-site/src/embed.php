<?php
declare(strict_types=1);

/**
 * Возвращает параметры iframe-плеера.
 *
 * @return array{url:string,height:int,track_count:int,platform:string,is_set:bool,video_ids:string[],youtube_items:array,soundcloud_urls:string[]}|null
 */
function playlist_embed(string $url, array $manualYtItems = [], array $manualScUrls = []): ?array
{
    $host   = strtolower((string) parse_url($url, PHP_URL_HOST));
    $origin = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off' ? 'https' : 'http')
              . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');

    // ---- Spotify ----
    if ($host === 'spotify.com' || str_ends_with($host, '.spotify.com') || $host === 'spotify.link') {
        if (preg_match('~spotify\.com/(?:intl-[a-z]{2,}/)?(playlist|track|album)/([A-Za-z0-9]+)~i', $url, $m)) {
            $type = strtolower($m[1]);
            $id   = $m[2];
            return [
               'url' => 'https://open.spotify.com/embed/' . $type . '/' . $id
                . '?utm_source=generator&theme=0&volume=80',
                'height'          => $type === 'track' ? 152 : 620,
                'track_count'     => 0,
                'platform'        => 'spotify',
                'is_set'          => $type !== 'track',
                'video_ids'       => [],
                'youtube_items'   => [],
                'soundcloud_urls' => [],
            ];
        }
    }

    // ---- SoundCloud ----
    if ($host === 'soundcloud.com' || str_ends_with($host, '.soundcloud.com') || $host === 'snd.sc') {
        $cleanUrl = normalize_soundcloud_url($url);
        if ($cleanUrl === null) {
            return null;
        }
        $embedUrl = build_soundcloud_embed_url($cleanUrl);
        if ($embedUrl === null) {
            return null;
        }
        $isSet = str_contains($cleanUrl, '/sets/');
        $allScUrls = $manualScUrls;
        if (!$isSet && !in_array($cleanUrl, $allScUrls, true)) {
            array_unshift($allScUrls, $cleanUrl);
        }

        return [
            'url'             => $embedUrl,
            'height'          => 142,
            'track_count'     => count($allScUrls),
            'platform'        => 'soundcloud',
            'is_set'          => $isSet,
            'video_ids'       => [],
            'youtube_items'   => [],
            'soundcloud_urls' => $allScUrls,
        ];
    }

    // ---- YouTube / YouTube Music ----
    if (
        $host === 'music.youtube.com' || $host === 'youtube.com'
        || $host === 'www.youtube.com' || $host === 'm.youtube.com'
        || $host === 'youtu.be'
    ) {
        $listId  = extract_youtube_playlist_id($url);
        $videoId = extract_youtube_video_id($url);

        $allItems = $manualYtItems;
        $seenIds  = array_column($allItems, 'id');

        if ($listId !== null) {
            $fetchedItems = extract_youtube_playlist_items($listId, $videoId);
            foreach ($fetchedItems as $item) {
                if (!in_array($item['id'], $seenIds, true)) {
                    $seenIds[]  = $item['id'];
                    $allItems[] = $item;
                }
            }
        } elseif ($videoId !== null && !in_array($videoId, $seenIds, true)) {
            $seenIds[]  = $videoId;
            $meta       = fetch_youtube_oembed_meta($videoId);
            $allItems[] = [
                'id'       => $videoId,
                'title'    => $meta['title'] !== '' ? $meta['title'] : 'Трек #1',
                'artist'   => $meta['artist'],
                'duration' => '',
            ];
        }

        $allVideoIds = array_column($allItems, 'id');

        $params = [
            'rel'            => '0',
            'modestbranding' => '1',
            'playsinline'    => '1',
            'iv_load_policy' => '3',
            'enablejsapi'    => '1',
            'origin'         => $origin,
        ];

        if (count($allVideoIds) > 1) {
            $firstId = $allVideoIds[0];
            $params['playlist'] = implode(',', $allVideoIds);

            return [
                'url'             => 'https://www.youtube-nocookie.com/embed/' . rawurlencode($firstId) . '?' . http_build_query($params),
                'height'          => 360,
                'track_count'     => count($allVideoIds),
                'platform'        => $host === 'music.youtube.com' ? 'youtube-music' : 'youtube',
                'is_set'          => true,
                'video_ids'       => $allVideoIds,
                'youtube_items'   => $allItems,
                'soundcloud_urls' => [],
            ];
        }

        if ($listId !== null && !str_starts_with($listId, 'OLAK5uy_')) {
            $params['list'] = $listId;
            return [
                'url'             => 'https://www.youtube-nocookie.com/embed/videoseries?' . http_build_query($params),
                'height'          => 380,
                'track_count'     => 0,
                'platform'        => 'youtube',
                'is_set'          => true,
                'video_ids'       => $allVideoIds,
                'youtube_items'   => $allItems,
                'soundcloud_urls' => [],
            ];
        }

        if ($videoId !== null) {
            return [
                'url'             => 'https://www.youtube-nocookie.com/embed/' . rawurlencode($videoId) . '?' . http_build_query($params),
                'height'          => 260,
                'track_count'     => 1,
                'platform'        => $host === 'music.youtube.com' ? 'youtube-music' : 'youtube',
                'is_set'          => false,
                'video_ids'       => [$videoId],
                'youtube_items'   => $allItems,
                'soundcloud_urls' => [],
            ];
        }
    }

    return null;
}

function format_duration(?string $seconds): string
{
    if ($seconds === null || $seconds === '') {
        return '';
    }
    $value = (int) $seconds;
    return intdiv($value, 60) . ':' . str_pad((string) ($value % 60), 2, '0', STR_PAD_LEFT);
}