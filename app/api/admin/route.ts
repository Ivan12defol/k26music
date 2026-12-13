import { NextResponse } from 'next/server'
import { desc, eq } from 'drizzle-orm'
import { db } from '@/lib/db'
import { classAdmins, classMembers, musicPosts } from '@/lib/db/schema'
import { getAdmin } from '@/lib/security'

export const runtime = 'nodejs'
export const dynamic = 'force-dynamic'

export async function GET() {
  try {
    const admin = await getAdmin()
    if (!admin) return NextResponse.json({ error: 'Требуется вход администратора.' }, { status: 401 })
    const [members, posts] = await Promise.all([
      db.select({ id: classMembers.id, fullName: classMembers.fullName, isActive: classMembers.isActive, createdAt: classMembers.createdAt })
        .from(classMembers).orderBy(classMembers.fullName),
      db.select({ id: musicPosts.id, authorId: musicPosts.authorId, kind: musicPosts.kind, title: musicPosts.title, artist: musicPosts.artist, url: musicPosts.url, isVisible: musicPosts.isVisible, createdAt: musicPosts.createdAt, author: classMembers.fullName })
        .from(musicPosts).innerJoin(classMembers, eq(musicPosts.authorId, classMembers.id)).orderBy(desc(musicPosts.createdAt)),
    ])
    return NextResponse.json({ admin, members, posts: posts.map((post) => ({ ...post, createdAt: post.createdAt.toISOString() })) }, { headers: { 'Cache-Control': 'no-store' } })
  } catch {
    return NextResponse.json({ error: 'Не удалось загрузить панель управления.' }, { status: 503 })
  }
}
