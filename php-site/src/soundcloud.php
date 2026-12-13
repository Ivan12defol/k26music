<?php
declare(strict_types=1);

function normalize_soundcloud_url(string $url): ?string
{
    $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }

    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if ($host !== 'soundcloud.com' && !str_ends_with($host, '.soundcloud.com') && $host !== 'snd.sc') {
        return null;
    }

    if ($host === 'on.soundcloud.com' || $host === 'm.soundcloud.com' || $host === 'snd.sc') {
        $resolved = _resolve_soundcloud_short_link($url);
        if ($resolved === null) {
            return null;
        }
        $url  = $resolved;
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host !== 'soundcloud.com' && !str_ends_with($host, '.soundcloud.com')) {
            return null;
        }
    }

    $path = (string) parse_url($url, PHP_URL_PATH);
    if ($path === '' || $path === '/') {
        return null;
    }

    return 'https://soundcloud.com' . $path;
}

function build_soundcloud_embed_url(string $url): ?string
{
    $cleanUrl = normalize_soundcloud_url($url);
    if ($cleanUrl === null) {
        return null;
    }

    $params = [
        'url'            => $cleanUrl,
        'color'          => '#414141',
        'auto_play'      => 'false',
        'hide_related'   => 'true',
        'show_comments'  => 'false',
        'show_user'      => 'true',
        'show_reposts'   => 'false',
        'show_teaser'    => 'false',
        'show_artwork'   => 'true',
        'show_playcount' => 'false',
        'visual'         => 'false',
        'start_track'    => '0',
    ];

    return 'https://w.soundcloud.com/player/?' . http_build_query($params);
}

function _resolve_soundcloud_short_link(string $url): ?string
{
    $context = stream_context_create([
        'http' => [
            'method'          => 'HEAD',
            'timeout'         => 5,
            'ignore_errors'   => true,
            'follow_location' => 0,
            'max_redirects'   => 0,
            'header'          => "User-Agent: Mozilla/5.0 (compatible; ClassPlaylistBot/1.0)\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);

    $headers = @get_headers($url, true, $context);
    if (!is_array($headers)) {
        return null;
    }

    $location = $headers['Location'] ?? null;
    if (is_array($location)) {
        $location = end($location);
    }

    if (is_string($location) && filter_var($location, FILTER_VALIDATE_URL)) {
        return $location;
    }
    return null;
}