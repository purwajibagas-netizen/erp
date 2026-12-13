import type { ReactNode } from 'react'
import type { MenuItem } from '../menu/menu'

type Props = {
  item: MenuItem
  parent?: string
  implemented?: boolean
  children?: ReactNode
}

/** One URL-backed page per leaf menu. Feature workspaces can be mounted through children. */
export function MenuPage({ item, parent, implemented = false, children }: Props) {
  return (
    <section className="menu-page">
      <div className="menu-page-heading">
        <div>
          <div className="eyebrow">{parent ?? 'ERP SINGLE COMPANY'}</div>
          <h2>{item.label}</h2>
          <p>{item.description ?? `Halaman ${item.label} pada modul ${parent ?? 'ERP'}.`}</p>
        </div>
        <span className={implemented ? 'page-state page-state-ready' : 'page-state'}>
          {implemented ? 'Fitur tersedia' : 'Menunggu implementasi'}
        </span>
      </div>
      {children ?? (
        <div className="menu-page-placeholder">
          <div className="menu-page-placeholder-icon" aria-hidden="true">▤</div>
          <h3>{item.label}</h3>
          <p>
            Halaman dan navigasi sudah disiapkan mengikuti struktur menu Dokumen Induk ERP.
            Proses bisnis, data, dan tindakan akan diaktifkan setelah API, permission, serta
            acceptance criteria modul tersedia.
          </p>
        </div>
      )}
    </section>
  )
}
