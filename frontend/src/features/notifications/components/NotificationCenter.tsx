import { useEffect, useMemo, useRef, useState } from 'react'
import { fetchNotifications, markNotificationRead } from '../api/notificationsApi'
import type { UserNotification } from '../types/notification'
import '../styles/notifications.css'

type Props = { canView: boolean }

function formatDate(value: string): string {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return 'Waktu tidak tersedia'
  return new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(date)
}

export function NotificationCenter({ canView }: Props) {
  const [open, setOpen] = useState(false)
  const [filter, setFilter] = useState<'all' | 'unread'>('all')
  const [items, setItems] = useState<UserNotification[]>([])
  const [unreadCount, setUnreadCount] = useState(0)
  const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [loading, setLoading] = useState(false)
  const [markingId, setMarkingId] = useState<number | null>(null)
  const [error, setError] = useState('')
  const rootRef = useRef<HTMLDivElement>(null)

  const visibleItems = useMemo(
    () => filter === 'unread' ? items.filter((item) => !item.read_at) : items,
    [filter, items],
  )

  async function load(page = 1) {
    setLoading(true)
    setError('')
    try {
      const result = await fetchNotifications(page)
      setItems(result.data)
      setUnreadCount(result.meta.unread_count)
      setPagination(result.meta.pagination ?? { current_page: page, last_page: 1, total: result.data.length })
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Notifikasi gagal dimuat.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    if (!open) return
    function handlePointerDown(event: PointerEvent) {
      if (event.target instanceof Node && !rootRef.current?.contains(event.target)) setOpen(false)
    }
    function handleKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') setOpen(false)
    }
    document.addEventListener('pointerdown', handlePointerDown)
    document.addEventListener('keydown', handleKeyDown)
    return () => {
      document.removeEventListener('pointerdown', handlePointerDown)
      document.removeEventListener('keydown', handleKeyDown)
    }
  }, [open])

  async function markRead(notification: UserNotification) {
    if (notification.read_at || markingId !== null) return
    setMarkingId(notification.id)
    setError('')
    try {
      const updated = await markNotificationRead(notification.id)
      setItems((current) => current.map((item) => item.id === updated.id ? updated : item))
      setUnreadCount((count) => Math.max(0, count - 1))
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Status notifikasi gagal diperbarui.')
    } finally {
      setMarkingId(null)
    }
  }

  if (!canView) return null

  return (
    <div className="notification-center" ref={rootRef}>
      <button
        className={open ? 'notification-trigger is-open' : 'notification-trigger'}
        type="button"
        aria-label={unreadCount > 0 ? `Notifikasi, ${unreadCount} belum dibaca` : 'Notifikasi'}
        aria-expanded={open}
        aria-haspopup="dialog"
        onClick={() => {
          const next = !open
          setOpen(next)
          if (next) void load()
        }}
      >
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
        </svg>
        <span>Notifikasi</span>
        {unreadCount > 0 && <span className="notification-count">{unreadCount > 99 ? '99+' : unreadCount}</span>}
      </button>

      {open && (
        <section className="notification-popover" role="dialog" aria-label="Pusat notifikasi">
          <header className="notification-popover-header">
            <div>
              <h2>Notifikasi</h2>
              <p>{unreadCount} belum dibaca</p>
            </div>
            <button type="button" className="notification-refresh" onClick={() => void load(pagination.current_page)} disabled={loading}>
              Muat ulang
            </button>
          </header>
          <div className="notification-filters" role="tablist" aria-label="Filter notifikasi">
            <button type="button" role="tab" aria-selected={filter === 'all'} className={filter === 'all' ? 'selected' : ''} onClick={() => setFilter('all')}>Semua</button>
            <button type="button" role="tab" aria-selected={filter === 'unread'} className={filter === 'unread' ? 'selected' : ''} onClick={() => setFilter('unread')}>Belum dibaca</button>
          </div>
          {error && <div className="notification-error" role="alert">{error}</div>}
          {loading && items.length === 0 ? (
            <div className="notification-state" role="status"><span className="notification-spinner" />Memuat notifikasi...</div>
          ) : visibleItems.length === 0 ? (
            <div className="notification-state">
              <span className="notification-empty-icon" aria-hidden="true">✓</span>
              <strong>{filter === 'unread' ? 'Semua sudah dibaca' : 'Belum ada notifikasi'}</strong>
              <p>{filter === 'unread' ? 'Tidak ada notifikasi yang memerlukan perhatian.' : 'Notifikasi approval akan muncul di sini setelah tersedia.'}</p>
            </div>
          ) : (
            <ul className="notification-list">
              {visibleItems.map((item) => (
                <li key={item.id} className={item.read_at ? 'notification-item is-read' : 'notification-item is-unread'}>
                  <div className="notification-item-indicator" aria-hidden="true" />
                  <div className="notification-item-content">
                    <div className="notification-item-topline">
                      <strong>{item.title}</strong>
                      <time dateTime={item.created_at}>{formatDate(item.created_at)}</time>
                    </div>
                    <p>{item.body}</p>
                    {item.data.document_type && (
                      <span className="notification-document">
                        {item.data.document_type.replaceAll('_', ' ')}{item.data.document_id ? ` · #${item.data.document_id}` : ''}
                      </span>
                    )}
                    {!item.read_at && (
                      <button
                        type="button"
                        className="notification-mark-read"
                        disabled={markingId !== null}
                        onClick={() => void markRead(item)}
                      >
                        {markingId === item.id ? 'Memperbarui...' : 'Tandai dibaca'}
                      </button>
                    )}
                  </div>
                </li>
              ))}
            </ul>
          )}
          <footer className="notification-popover-footer">
            <span>{pagination.total} notifikasi · Halaman {pagination.current_page} dari {pagination.last_page}</span>
            <div className="notification-pagination">
              <button type="button" onClick={() => void load(pagination.current_page - 1)} disabled={loading || pagination.current_page <= 1}>Sebelumnya</button>
              <button type="button" onClick={() => void load(pagination.current_page + 1)} disabled={loading || pagination.current_page >= pagination.last_page}>Berikutnya</button>
            </div>
          </footer>
        </section>
      )}
    </div>
  )
}
