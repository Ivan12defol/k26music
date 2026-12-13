'use client'

import { useMemo, useState, type FormEvent } from 'react'
import { useRouter } from 'next/navigation'
import { ArrowDown, ArrowUpRight, Disc3, Music2, Search } from 'lucide-react'
import type { PublicMusicPost } from '@/lib/music'

type Props = { initialPosts: PublicMusicPost[]; canSubmit: boolean }
type PostKind = 'playlist' | 'track'

const dateLabel = (value: string) => new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(value))

export function ClassPortal({ initialPosts, canSubmit }: Props) {
  const router = useRouter()
  const [query, setQuery] = useState('')
  const [filter, setFilter] = useState<'all' | PostKind>('all')
  const [kind, setKind] = useState<PostKind>('playlist')
  const [submitting, setSubmitting] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState(false)
  const [formValues, setFormValues] = useState({ title: '', artist: '', url: '', code: '' })
  const posts = useMemo(() => {
    const search = query.trim().toLocaleLowerCase('ru')
    return initialPosts.filter((post) => {
      const matchesQuery = !search || `${post.title} ${post.artist ?? ''} ${post.author}`.toLocaleLowerCase('ru').includes(search)
      return matchesQuery && (filter === 'all' || post.kind === filter)
    })
  }, [filter, initialPosts, query])

  async function submitPost(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSubmitting(true)
    setMessage('')
    setError(false)
    try {
      const response = await fetch('/api/posts', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...formValues, kind, artist: kind === 'track' ? formValues.artist : undefined }),
      })
      const result = await response.json()
      if (!response.ok) throw new Error(result.error || 'Не удалось опубликовать материал.')
      setFormValues({ title: '', artist: '', url: '', code: '' })
      setMessage('Готово — публикация появилась в общей ленте.')
      router.refresh()
    } catch (caught) {
      setError(true)
      setMessage(caught instanceof Error ? caught.message : 'Не удалось опубликовать материал.')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <>
      <header className="topbar">
        <a className="wordmark" href="#top" aria-label="Классная частота — на главную"><span className="wordmark-mark"><Music2 aria-hidden="true" /></span><span>классная<span className="wordmark-light">частота</span></span></a>
        <nav className="topnav" aria-label="Основная навигация"><a href="#collection">Коллекция <ArrowDown aria-hidden="true" /></a><a href="#share">Добавить музыку <ArrowUpRight aria-hidden="true" /></a><a href="/admin">Админ-панель</a></nav>
      </header>

      <main>
      <section className="hero" id="top" aria-labelledby="hero-title">
        <div className="hero-copy">
          <p className="eyebrow"><span className="live-dot" /> ОБЩИЙ ЭФИР · НАШ КЛАСС</p>
          <h1 id="hero-title">У каждого —<br /><span>свой саундтрек.</span></h1>
          <p className="hero-description">Плейлисты и треки, которыми мы делимся друг с другом. Слушай, находи новое, забирай с собой.</p>
          <a className="hero-cta" href="#collection">Смотреть коллекцию <ArrowDown aria-hidden="true" /></a>
        </div>
        <div className="hero-record" aria-hidden="true"><div className="record-label">КЧ</div><span className="record-caption">SIDE A<br />CLASS MIX</span></div>
        <div className="hero-index"><span>МАТЕРИАЛОВ В КОЛЛЕКЦИИ</span><strong>{String(initialPosts.length).padStart(2, '0')}</strong></div>
      </section>

      <section className="library" id="collection" aria-labelledby="collection-title">
        <div className="section-heading"><div><p className="eyebrow">НАША МУЗЫКАЛЬНАЯ ПОЛКА</p><h2 id="collection-title">Свежие подборки</h2></div><p className="library-note">Собрано участниками класса.<br />Остальное — play.</p></div>
        <div className="toolbar">
          <label className="search-wrap"><Search aria-hidden="true" /><span className="sr-only">Поиск по названию, исполнителю или автору</span><input type="search" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Найти материал или автора" /></label>
          <div className="filters" role="group" aria-label="Фильтр публикаций">
            {[['all', 'Все'], ['playlist', 'Плейлисты'], ['track', 'Треки']].map(([value, label]) => <button key={value} className={`filter-button${filter === value ? ' is-active' : ''}`} type="button" aria-pressed={filter === value} onClick={() => setFilter(value as 'all' | PostKind)}>{label}</button>)}
          </div>
        </div>
        {posts.length ? <div className="playlist-grid" aria-live="polite">{posts.map((post, index) => <article className="playlist-card" key={post.id}>
          <a className={`music-art art-tone-${index % 4}`} href={post.url} target="_blank" rel="noopener noreferrer" aria-label={`${post.kind === 'playlist' ? 'Открыть плейлист' : 'Открыть трек'} «${post.title}» в новой вкладке`}>
            <span className="art-kicker">{post.kind === 'playlist' ? 'ПЛЕЙЛИСТ' : 'ТРЕК'} · {dateLabel(post.createdAt)}</span><span className="art-title">{post.title}</span>{post.artist && <span className="art-artist">{post.artist}</span>}<span className="art-symbol" aria-hidden="true">{post.kind === 'playlist' ? <Disc3 /> : <Music2 />}</span><span className="art-open"><ArrowUpRight aria-hidden="true" /></span>
          </a>
          <div className="card-meta"><span className="platform-label">{post.kind === 'playlist' ? 'ПЛЕЙЛИСТ' : 'ТРЕК'}</span><span>{dateLabel(post.createdAt)}</span></div>
          <h3 className="card-title">{post.title}</h3><p className="card-byline">{post.artist ? `${post.artist} · ` : ''}добавил(а) <strong>{post.author}</strong></p>
        </article>)}</div> : <div className="empty-state"><Music2 aria-hidden="true" /><p>{initialPosts.length ? 'По вашему запросу ничего не нашлось.' : 'Коллекция пока пустая. Поделись первым треком или плейлистом.'}</p></div>}
      </section>

      <section className="share-section" id="share" aria-labelledby="share-title">
        <div className="share-intro"><p className="eyebrow">ТВОЯ ОЧЕРЕДЬ</p><h2 id="share-title">Добавь свой<br /><span>звук в коллекцию.</span></h2><p>Введи персональный код — имя появится автоматически. Для просмотра сайта код не нужен.</p></div>
        {canSubmit ? <form className="share-form" onSubmit={submitPost}>
          <fieldset className="kind-switch"><legend>Что добавляем?</legend><div className="filters"><button className={`filter-button${kind === 'playlist' ? ' is-active' : ''}`} type="button" aria-pressed={kind === 'playlist'} onClick={() => setKind('playlist')}>Плейлист</button><button className={`filter-button${kind === 'track' ? ' is-active' : ''}`} type="button" aria-pressed={kind === 'track'} onClick={() => setKind('track')}>Трек</button></div></fieldset>
          <label className="form-field"><span>Название</span><input name="title" required maxLength={160} value={formValues.title} onChange={(event) => setFormValues({ ...formValues, title: event.target.value })} placeholder={kind === 'playlist' ? 'Название плейлиста' : 'Название трека'} /></label>
          {kind === 'track' && <label className="form-field"><span>Исполнитель</span><input name="artist" required maxLength={160} value={formValues.artist} onChange={(event) => setFormValues({ ...formValues, artist: event.target.value })} placeholder="Имя исполнителя" /></label>}
          <label className="form-field"><span>Ссылка</span><input name="url" type="url" required maxLength={2048} value={formValues.url} onChange={(event) => setFormValues({ ...formValues, url: event.target.value })} placeholder="https://…" /></label>
          <label className="form-field"><span>Персональный код</span><input name="code" required maxLength={13} autoCapitalize="characters" autoComplete="off" value={formValues.code} onChange={(event) => setFormValues({ ...formValues, code: event.target.value.toUpperCase() })} placeholder="K26-A7F2C91D" /></label>
          <div className="submit-row"><p className="form-hint">Код нужен только для публикации.</p><button className="hero-cta" type="submit" disabled={submitting}>{submitting ? 'Публикуем…' : 'Опубликовать'} <ArrowUpRight aria-hidden="true" /></button></div>
          {message && <p className={`form-message${error ? ' is-error' : ''}`} role={error ? 'alert' : 'status'}>{message}</p>}
        </form> : <div className="share-disabled" role="status"><p>Публикации пока закрыты. Администратору нужно завершить защищённую настройку и выдать участникам коды.</p><a href="/admin/setup">Перейти к первичной настройке <ArrowUpRight aria-hidden="true" /></a></div>}
      </section>
      </main>
      <footer className="site-footer"><a className="wordmark footer-mark" href="#top"><span className="wordmark-mark"><Music2 aria-hidden="true" /></span><span>классная<span className="wordmark-light">частота</span></span></a><p>Музыка, которой делятся друг с другом.</p><span>© НАШ КЛАСС</span></footer>
    </>
  )
}
