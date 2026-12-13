'use client'

import { useState, type FormEvent } from 'react'
import { useRouter } from 'next/navigation'
import { ArrowLeft, LockKeyhole } from 'lucide-react'

export function AdminLoginForm() {
  const router = useRouter()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState('')
  const [pending, setPending] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setPending(true)
    setError('')
    try {
      const response = await fetch('/api/admin/login', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email, password }) })
      const result = await response.json()
      if (!response.ok) throw new Error(result.error || 'Не удалось войти.')
      router.replace('/admin')
      router.refresh()
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'Не удалось войти.')
    } finally {
      setPending(false)
    }
  }

  return <main className="admin-shell"><header className="admin-top"><a className="wordmark" href="/"><span className="wordmark-mark">КЧ</span><span>классная<span className="wordmark-light">частота</span></span></a><a href="/">На сайт</a></header><section className="admin-content login-content"><a className="back-link" href="/"><ArrowLeft aria-hidden="true" /> На главную</a><p className="eyebrow"><LockKeyhole aria-hidden="true" /> ЗАКРЫТАЯ ЗОНА</p><h1>Вход для<br />администратора.</h1><p className="admin-lead">Управление материалами и доступом участников.</p><form className="admin-panel admin-form" onSubmit={submit}><label>Email<input type="email" autoComplete="username" required maxLength={254} value={email} onChange={(event) => setEmail(event.target.value)} /></label><label>Пароль<input type="password" autoComplete="current-password" required maxLength={128} value={password} onChange={(event) => setPassword(event.target.value)} /></label><button className="hero-cta" type="submit" disabled={pending}>{pending ? 'Проверяем…' : 'Войти'} <ArrowLeft aria-hidden="true" /></button>{error && <p className="admin-notice is-error" role="alert">{error}</p>}<p className="admin-notice">Вход защищён ограничением частоты попыток. Доступ имеют только созданные администраторы.</p></form><a className="setup-link" href="/admin/setup">Первичная настройка</a></section></main>
}
