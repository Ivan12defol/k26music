export type MusicPlatform = 'youtube' | 'spotify' | 'soundcloud'
export type MusicLink = {
  platform: MusicPlatform
  kind: 'playlist' | 'track'
  embedUrl: string
  sourceUrl: string
}

const YOUTUBE_HOSTS = new Set(['youtube.com', 'www.youtube.com', 'music.youtube.com', 'youtu.be', 'www.youtu.be'])
const SPOTIFY_HOSTS = new Set(['open.spotify.com'])
const SOUNDCLOUD_HOSTS = new Set(['soundcloud.com', 'www.soundcloud.com', 'on.soundcloud.com'])

export function parseMusicLink(value: string): MusicLink | null {
  let url: URL
  try {
    url = new URL(value)
  } catch {
    return null
  }
  if (url.protocol !== 'https:' || url.username || url.password || url.port) return null

  if (YOUTUBE_HOSTS.has(url.hostname)) {
    const listId = url.searchParams.get('list')
    const videoId = url.hostname.endsWith('youtu.be')
      ? url.pathname.split('/').filter(Boolean)[0]
      : url.searchParams.get('v')
    if (listId && /^[A-Za-z0-9_-]{5,200}$/.test(listId)) {
      return {
        platform: 'youtube',
        kind: 'playlist',
        sourceUrl: url.toString(),
        embedUrl: `https://www.youtube-nocookie.com/embed/videoseries?list=${encodeURIComponent(listId)}`,
      }
    }
    if (videoId && /^[A-Za-z0-9_-]{6,20}$/.test(videoId)) {
      return {
        platform: 'youtube',
        kind: 'track',
        sourceUrl: url.toString(),
        embedUrl: `https://www.youtube-nocookie.com/embed/${encodeURIComponent(videoId)}`,
      }
    }
    return null
  }

  if (SPOTIFY_HOSTS.has(url.hostname)) {
    const [, type, id] = url.pathname.match(/^\/(playlist|track|album)\/([A-Za-z0-9]{10,30})\/?$/) ?? []
    if (!type || !id) return null
    const kind = type === 'track' ? 'track' : 'playlist'
    return {
      platform: 'spotify',
      kind,
      sourceUrl: url.toString(),
      embedUrl: `https://open.spotify.com/embed/${type}/${id}?utm_source=generator`,
    }
  }

  if (SOUNDCLOUD_HOSTS.has(url.hostname)) {
    const isPlaylist = url.pathname.split('/').includes('sets')
    if (url.hostname === 'on.soundcloud.com' || url.pathname.split('/').filter(Boolean).length >= 2) {
      const params = new URLSearchParams({
        url: url.toString(),
        color: '#c5f06a',
        auto_play: 'false',
        hide_related: 'true',
        show_comments: 'false',
        show_user: 'true',
        show_reposts: 'false',
        visual: 'false',
      })
      return {
        platform: 'soundcloud',
        kind: isPlaylist ? 'playlist' : 'track',
        sourceUrl: url.toString(),
        embedUrl: `https://w.soundcloud.com/player/?${params.toString()}`,
      }
    }
  }

  return null
}

export function isAllowedCoverUrl(value: string) {
  try {
    const url = new URL(value)
    if (url.protocol !== 'https:' || url.username || url.password) return false
    const hostname = url.hostname.toLowerCase()
    return hostname === 'i.scdn.co'
      || hostname.endsWith('.scdn.co')
      || hostname.endsWith('.sndcdn.com')
      || hostname.endsWith('.ytimg.com')
      || hostname.endsWith('.googleusercontent.com')
  } catch {
    return false
  }
}

export function platformLabel(platform: MusicPlatform) {
  if (platform === 'youtube') return 'YouTube / YouTube Music'
  if (platform === 'spotify') return 'Spotify'
  return 'SoundCloud'
}
