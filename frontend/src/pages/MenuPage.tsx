import type { ComponentType, ReactNode } from 'react'
import type { MenuItem } from '../menu/menu'

type Props = {
  item: MenuItem
  parent?: string
  implemented?: boolean
  children?: ReactNode
}

type DedicatedPageModule = { default: ComponentType }
const dedicatedPages = import.meta.glob<DedicatedPageModule>('../modules/**/pages/*Page.tsx', { eager: true })

function pageSlug(value: string): string {
  return value.normalize('NFD').replace(/[\\u0300-\\u036f]/g, '').replace(/[^a-zA-Z0-9]+/g, '-')
}

function resolveDedicatedPage(item: MenuItem): ComponentType | null {
  const module = item.path.split('/').filter(Boolean)[0]
  if (!module) return null
  const key = `../modules/${module}/pages/${pageSlug(item.label)}Page.tsx`
  return dedicatedPages[key]?.default ?? null
}

/** Route shell for one menu leaf. Feature workspaces can be mounted through children. */
export function MenuPage({ item, parent, implemented = false, children }: Props) {
  const DedicatedPage = resolveDedicatedPage(item)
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
      {children ?? (DedicatedPage ? <DedicatedPage /> : (
        <div className="menu-page-placeholder">
          <div className="menu-page-placeholder-icon" aria-hidden="true">▤</div>
          <h3>{item.label}</h3>
          <p>
            Halaman dan navigasi sudah disiapkan mengikuti struktur menu Dokumen Induk ERP.
            Proses bisnis, data, dan tindakan akan diaktifkan setelah API, permission, serta
            acceptance criteria modul tersedia.
          </p>
        </div>
      ))}
    </section>
  )
}
