'use client'

import { useState, type FormEvent } from 'react'
import { useRouter } from 'next/navigation'
import { ArrowLeft, LogOut, Save, Trash2 } from 'lucide-react'

type Member = { id: string; fullName: string; isActive: boolean }
type Post = { id: string; authorId: string; kind: string; title: string; artist: string | null; url: string; isVisible: boolean; createdAt: string; author: string }
type Props = { email: string; initialMembers: Member[]; initialPosts: Post[] }

export function AdminConsole({ email, initialMembers, initialPosts }: Props) {
  const router = useRouter()
  const [notice, setNotice] = useState('')
  const [error, setError] = useState(false)
  const [busy, setBusy] = useState<string | null>(null)

  async function request(url: string, method: string, body?: Record<string, unknown>) {
    setBusy(url)
    setNotice('')
    setError(false)
    try {
      const response = await fetch(url, { method, headers: body ? { 'Content-Type': 'application/json' } : undefined, body: body ? JSON.stringify(body) : undefined })
      const result = await response.json()
      if (!response.ok) throw new Error(result.error || 'Не удалось сохранить изменения.')
      if (result.newCode) setNotice(`Новый одноразовый код для участника: ${result.newCode}. Скопируйте его сейчас — повторно он не показывается.`)
      else setNotice('Изменения сохранены.')
      router.refresh()
      return true
    } catch (caught) {
      setError(true)
      setNotice(caught instanceof Error ? caught.message : 'Не удалось сохранить изменения.')
      return false
    } finally {
      setBusy(null)
    }
  }

  async function logout() {
    await request('/api/admin/logout', 'POST')
    router.replace('/admin/login')
    router.refresh()
  }

  return (
    <main className="admin-shell">
      <header className="admin-top"><a className="wordmark" href="/"><span className="wordmark-mark" aria-hidden="true">КЧ</span><span>классная<span className="wordmark-light">частота</span></span></a><div className="admin-top-actions"><span>{email}</span><button className="admin-action" type="button" onClick={logout}><LogOut aria-hidden="true" /> Выйти</button></div></header>
      <div className="admin-content">
        <a className="back-link" href="/"><ArrowLeft aria-hidden="true" /> Вернуться на сайт</a>
        <p className="eyebrow">УПРАВЛЕНИЕ КОЛЛЕКЦИЕЙ</p><h1>Админ-панель</h1><p className="admin-lead">Публикации, участники и коды доступа — в одном месте.</p>
        <div className="admin-summary"><span>УЧАСТНИКИ <strong>{initialMembers.length}</strong></span><span>ПУБЛИКАЦИИ <strong>{initialPosts.length}</strong></span><span>НА САЙТЕ <strong>{initialPosts.filter((post) => post.isVisible).length}</strong></span></div>
        {notice && <p className={`admin-notice${error ? ' is-error' : ''}`} role={error ? 'alert' : 'status'}>{notice}</p>}

        <section className="admin-section" aria-labelledby="members-heading"><div className="admin-section-heading"><h2 id="members-heading">Участники</h2><p>Персональные коды показываются только при выпуске или замене.</p></div><div className="admin-list">{initialMembers.map((member, index) => <MemberRow key={member.id} member={member} index={index} busy={busy} onSave={(body) => request(`/api/admin/members/${member.id}`, 'PATCH', body)} />)}</div></section>

        <section className="admin-section" aria-labelledby="posts-heading"><div className="admin-section-heading"><h2 id="posts-heading">Публикации</h2><p>Скрытые материалы видны только здесь.</p></div>{initialPosts.length ? <div className="admin-list">{initialPosts.map((post) => <PostRow key={post.id} post={post} busy={busy} onSave={(body) => request(`/api/admin/posts/${post.id}`, 'PATCH', body)} onDelete={() => request(`/api/admin/posts/${post.id}`, 'DELETE')} />)}</div> : <p className="admin-notice">Пока публикаций нет.</p>}</section>
        <p className="admin-footer"><a href="/">← На главную</a></p>
      </div>
    </main>
  )
}

function MemberRow({ member, index, busy, onSave }: { member: Member; index: number; busy: string | null; onSave: (body: Record<string, unknown>) => Promise<boolean> }) {
  const [name, setName] = useState(member.fullName)
  const [isActive, setIsActive] = useState(member.isActive)
  const [rotate, setRotate] = useState(false)
  const [notice, setNotice] = useState('')
  const [saving, setSaving] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSaving(true)
    setNotice('')
    const ok = await onSave({ fullName: name, isActive, ...(rotate ? { rotateCode: true } : {}) })
    if (ok) { setRotate(false); setNotice(rotate ? 'Код обновлён; сохраните его из уведомления выше.' : 'Сохранено.') }
    setSaving(false)
  }

  return <form className="admin-row member-row" onSubmit={submit}>
    <div className="member-number"><span className="admin-row-label">УЧАСТНИК {String(index + 1).padStart(2, '0')}</span><span className={`admin-badge${member.isActive ? '' : ' is-muted'}`}>{member.isActive ? 'активен' : 'отключён'}</span></div>
    <label className="sr-only" htmlFor={`member-${member.id}`}>Имя участника {index + 1}</label><input id={`member-${member.id}`} value={name} maxLength={120} onChange={(event) => setName(event.target.value)} />
    <div className="admin-row-actions"><label className="member-toggle"><input type="checkbox" checked={isActive} onChange={(event) => setIsActive(event.target.checked)} /> Активен</label><label className="member-toggle"><input type="checkbox" checked={rotate} onChange={(event) => setRotate(event.target.checked)} /> Новый код</label><button className="admin-action" type="submit" disabled={saving || busy !== null}><Save aria-hidden="true" /> Сохранить</button></div>
    {notice && <span className="member-row-notice" role="status">{notice}</span>}
  </form>
}

function PostRow({ post, busy, onSave, onDelete }: { post: Post; busy: string | null; onSave: (body: Record<string, unknown>) => Promise<boolean>; onDelete: () => Promise<boolean> }) {
  const [title, setTitle] = useState(post.title)
  const [artist, setArtist] = useState(post.artist ?? '')
  const [url, setUrl] = useState(post.url)
  const [isVisible, setIsVisible] = useState(post.isVisible)
  const [saving, setSaving] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSaving(true)
    await onSave({ title, url, isVisible, ...(post.kind === 'track' ? { artist } : {}) })
    setSaving(false)
  }

  async function removePost() {
    if (window.confirm(`Удалить «${post.title}»? Это действие нельзя отменить.`)) await onDelete()
  }

  return <form className="admin-row admin-post-row" onSubmit={submit}>
    <div><span className="admin-row-label">{post.kind === 'playlist' ? 'ПЛЕЙЛИСТ' : 'ТРЕК'} · {post.author}</span><span className="post-date">{new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'short' }).format(new Date(post.createdAt))}</span></div>
    <div className="admin-post-fields"><label className="sr-only" htmlFor={`title-${post.id}`}>Название</label><input id={`title-${post.id}`} value={title} maxLength={160} onChange={(event) => setTitle(event.target.value)} /><label className="sr-only" htmlFor={`url-${post.id}`}>Ссылка</label><input id={`url-${post.id}`} type="url" value={url} maxLength={2048} onChange={(event) => setUrl(event.target.value)} />{post.kind === 'track' && <><label className="sr-only" htmlFor={`artist-${post.id}`}>Исполнитель</label><input id={`artist-${post.id}`} value={artist} maxLength={160} onChange={(event) => setArtist(event.target.value)} /></>}</div>
    <div className="admin-row-actions"><label className="member-toggle"><input type="checkbox" checked={isVisible} onChange={(event) => setIsVisible(event.target.checked)} /> Показана</label><button className="admin-action" type="submit" disabled={saving || busy !== null}><Save aria-hidden="true" /> Сохранить</button><button className="admin-action danger-action" type="button" onClick={removePost} disabled={busy !== null}><Trash2 aria-hidden="true" /><span className="sr-only">Удалить публикацию</span></button></div>
  </form>
}
