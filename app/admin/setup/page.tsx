import { redirect } from 'next/navigation'
import { AdminSetupForm } from '@/components/admin-setup-form'
import { db } from '@/lib/db'
import { classAdmins } from '@/lib/db/schema'
import { getAdmin } from '@/lib/security'

export const dynamic = 'force-dynamic'
export const metadata = { title: 'Первичная настройка — Классная частота' }

export default async function AdminSetupPage() {
  if (await getAdmin()) redirect('/admin')
  const [admin] = await db.select({ id: classAdmins.id }).from(classAdmins).limit(1)
  const setupAvailable = !admin && Boolean(process.env.ADMIN_SETUP_TOKEN && process.env.ADMIN_SETUP_TOKEN.length >= 32) && Boolean(process.env.SESSION_SECRET && process.env.SESSION_SECRET.length >= 32)
  return <AdminSetupForm setupAvailable={setupAvailable} />
}
