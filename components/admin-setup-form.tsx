'use client'

import { useState, type FormEvent } from 'react'
import { useRouter } from 'next/navigation'
import { ArrowLeft, Copy, KeyRound } from 'lucide-react'

type IssuedCode = { name: string; code: string }

export function AdminSetupForm({ setupAvailable }: { setupAvailable: boolean }) {
  const router = useRouter()
  const [setupToken, setSetupToken] = useState('')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [codes, setCodes] = useState<IssuedCode[]>([])
  const [error, setError] = useState('')
  const [pending, setPending] = useState(false)
  const [copied, setCopied] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setPending(true)
    setError('')
    try {
      const response = await fetch('/api/admin/setup', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ setupToken, email, password }) })
      const result = await response.json()
      if (!response.ok) throw new Error(result.error || 'Не удалось завершить настройку.')
      setCodes(result.issuedCodes ?? [])
      setSetupToken('')
      setPassword('')
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'Не удалось завершить настройку.')
    } finally {
      setPending(false)
    }
  }

  async function copyCodes() {
    await navigator.clipboard.writeText(codes.map(({ name, code }) => `${name}\t${code}`).join('\n'))
    setCopied(true)
  }

  return <main className="admin-shell"><header className="admin-top"><a className="wordmark" href="/"><span className="wordmark-mark">КЧ</span><span>классная<span className="wordmark-light">частота</span></span></a><a href="/admin/login">Вход</a></header><section className="admin-content login-content"><a className="back-link" href="/"><ArrowLeft aria-hidden="true" /> На главную</a><p className="eyebrow"><KeyRound aria-hidden="true" /> ПЕРВЫЙ ЗАПУСК</p><h1>Настройка<br />администратора.</h1><p className="admin-lead">Одноразовое создание учётной записи и 16 кодов для участников.</p>
    {codes.length ? <div className="admin-panel"><h2>Сохраните коды участников</h2><p className="admin-notice">Коды показаны только один раз. Скопируйте список и передайте каждому участнику его личный код.</p><div className="admin-credentials">{codes.map(({ name, code }) => <span key={code}>{name} <code>{code}</code></span>)}</div><div className="setup-actions"><button className="admin-action" type="button" onClick={copyCodes}><Copy aria-hidden="true" /> {copied ? 'Скопировано' : 'Скопировать коды'}</button><button className="hero-cta" type="button" onClick={() => router.replace('/admin/login')}>Перейти ко входу <ArrowLeft aria-hidden="true" /></button></div></div> : setupAvailable ? <form className="admin-panel admin-form" onSubmit={submit}><label>Одноразовый ключ настройки<input type="password" autoComplete="off" required minLength={32} maxLength={256} value={setupToken} onChange={(event) => setSetupToken(event.target.value)} /></label><label>Email администратора<input type="email" autoComplete="username" required maxLength={254} value={email} onChange={(event) => setEmail(event.target.value)} /></label><label>Надёжный пароль (не менее 12 символов)<input type="password" autoComplete="new-password" required minLength={12} maxLength={128} value={password} onChange={(event) => setPassword(event.target.value)} /></label><button className="hero-cta" type="submit" disabled={pending}>{pending ? 'Настраиваем…' : 'Создать администратора'} <ArrowLeft aria-hidden="true" /></button>{error && <p className="admin-notice is-error" role="alert">{error}</p>}<p className="admin-notice">Первичная настройка доступна только пока администратор ещё не создан. Хеши паролей и кодов хранятся в базе; сами коды показываются один раз.</p></form> : <div className="admin-panel"><h2>Настройка заблокирована</h2><p className="admin-notice">Первичная настройка появится после добавления в окружение сайта <code>SESSION_SECRET</code> (не менее 32 символов) и <code>ADMIN_SETUP_TOKEN</code> (не менее 32 символов). Вы выбрали пропустить ввод переменных в v0; оставил сайт безопасным: без этих секретов создание сессий, вход и публикация закрыты.</p><p className="admin-notice">Задайте секреты на хостинге, затем откройте эту страницу снова. Не вставляйте их в публичный код.</p></div>}
    <a className="setup-link" href="/admin/login">← Страница входа</a></section></main>
}
