import { NextRequest, NextResponse } from 'next/server'
import { and, eq } from 'drizzle-orm'
import { db } from '@/lib/db'
import { classMembers, musicPosts } from '@/lib/db/schema'
import { digestIp, hashAccessCode } from '@/lib/security'
import { getPublicMusicPosts } from '@/lib/music'
import { hasTrustedOrigin, validHttpUrl } from '@/lib/http'
import { clearFailedAttempts, clientIpKey, isAttemptBlocked, recordFailedAttempt } from '@/lib/rate-limit'

export const runtime = 'nodejs'
export const dynamic = 'force-dynamic'

export async function GET() {
  try {
    return NextResponse.json({ posts: await getPublicMusicPosts() }, { headers: { 'Cache-Control': 'no-store' } })
  } catch {
    return NextResponse.json({ error: 'Не удалось загрузить музыкальную коллекцию.' }, { status: 503 })
  }
}

export async function POST(request: NextRequest) {
  if (!hasTrustedOrigin(request)) return NextResponse.json({ error: 'Недоверенный источник запроса.' }, { status: 403 })
  try {
    const body = await request.json()
    const kind = body?.kind
    const title = typeof body?.title === 'string' ? body.title.trim() : ''
    const url = typeof body?.url === 'string' ? body.url.trim() : ''
    const artist = typeof body?.artist === 'string' ? body.artist.trim() : ''
    const code = typeof body?.code === 'string' ? body.code.trim().toUpperCase() : ''
    if (!['playlist', 'track'].includes(kind) || !title || title.length > 160 || !url || url.length > 2048 || !validHttpUrl(url)) {
      return NextResponse.json({ error: 'Проверьте название и ссылку на материал.' }, { status: 400 })
    }
    if ((kind === 'track' && (!artist || artist.length > 160)) || (kind === 'playlist' && artist)) {
      return NextResponse.json({ error: 'Укажите исполнителя для трека.' }, { status: 400 })
    }
    if (!/^K26-[A-F0-9]{8}$/.test(code)) return NextResponse.json({ error: 'Код доступа не распознан.' }, { status: 400 })

    const attemptKey = clientIpKey(request.headers, 'public-code', digestIp)
    if (await isAttemptBlocked(attemptKey)) return NextResponse.json({ error: 'Слишком много попыток. Попробуйте позже.' }, { status: 429 })
    const codeHash = hashAccessCode(code)
    const [member] = await db.select({ id: classMembers.id })
      .from(classMembers)
      .where(and(eq(classMembers.codeHash, codeHash), eq(classMembers.isActive, true)))
      .limit(1)
    if (!member) {
      const locked = await recordFailedAttempt(attemptKey)
      return NextResponse.json({ error: locked ? 'Слишком много попыток. Попробуйте позже.' : 'Код доступа не распознан.' }, { status: locked ? 429 : 401 })
    }
    await clearFailedAttempts(attemptKey)

    const [post] = await db.insert(musicPosts).values({
      authorId: member.id,
      kind,
      title,
      artist: kind === 'track' ? artist : null,
      url,
    }).returning({ id: musicPosts.id })
    return NextResponse.json({ id: post.id, message: 'Публикация добавлена.' }, { status: 201 })
  } catch {
    return NextResponse.json({ error: 'Не удалось опубликовать материал. Попробуйте позже.' }, { status: 503 })
  }
}
