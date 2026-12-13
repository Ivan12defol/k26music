import { eq } from 'drizzle-orm'
import { ClassPortal } from '@/components/class-portal'
import { db } from '@/lib/db'
import { classAdmins, classMembers } from '@/lib/db/schema'
import { getPublicMusicPosts } from '@/lib/music'

export const dynamic = 'force-dynamic'

export default async function HomePage() {
  const [posts, admins, members] = await Promise.all([
    getPublicMusicPosts(),
    db.select({ id: classAdmins.id }).from(classAdmins).limit(1),
    db.select({ id: classMembers.id }).from(classMembers).where(eq(classMembers.isActive, true)).limit(1),
  ])
  const secret = process.env.SESSION_SECRET
  const canSubmit = Boolean(secret && secret.length >= 32 && admins.length && members.length)
  return <ClassPortal initialPosts={posts} canSubmit={canSubmit} />
}
