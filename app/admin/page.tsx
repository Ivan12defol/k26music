import { and, desc, eq } from 'drizzle-orm'
import { redirect } from 'next/navigation'
import { AdminConsole } from '@/components/admin-console'
import { db } from '@/lib/db'
import { classMembers, musicPosts } from '@/lib/db/schema'
import { getAdmin } from '@/lib/security'

export const dynamic = 'force-dynamic'

export default async function AdminPage() {
  const admin = await getAdmin()
  if (!admin) redirect('/admin/login')
  const [members, posts] = await Promise.all([
    db.select({ id: classMembers.id, fullName: classMembers.fullName, isActive: classMembers.isActive }).from(classMembers).orderBy(classMembers.fullName),
    db.select({ id: musicPosts.id, authorId: musicPosts.authorId, kind: musicPosts.kind, title: musicPosts.title, artist: musicPosts.artist, url: musicPosts.url, isVisible: musicPosts.isVisible, createdAt: musicPosts.createdAt, author: classMembers.fullName }).from(musicPosts).innerJoin(classMembers, eq(musicPosts.authorId, classMembers.id)).orderBy(desc(musicPosts.createdAt)),
  ])
  return <AdminConsole email={admin.email} initialMembers={members} initialPosts={posts.map((post) => ({ ...post, createdAt: post.createdAt.toISOString() }))} />
}
