import { redirect } from 'next/navigation'
import { AdminLoginForm } from '@/components/admin-login-form'
import { getAdmin } from '@/lib/security'

export const metadata = { title: 'Вход администратора — Классная частота' }

export default async function AdminLoginPage() {
  if (await getAdmin()) redirect('/admin')
  return <AdminLoginForm />
}
