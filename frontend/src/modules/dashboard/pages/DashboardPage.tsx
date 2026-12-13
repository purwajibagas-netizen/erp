import type { ReactNode } from 'react'

/** Dedicated URL-backed page for Dashboard. */
export default function DashboardPage() {
  return (
    <section className="menu-page-placeholder" data-page-path="/dashboard">
      <div className="menu-page-placeholder-icon" aria-hidden="true">▤</div>
      <h3>Dashboard</h3>
      <p>Halaman Dashboard pada modul dashboard. Implementasi proses bisnis mengikuti kontrak API dan permission modul.</p>
    </section>
  )
}
