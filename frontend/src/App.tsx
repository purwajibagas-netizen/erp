import { useState } from 'react'
import './App.css'

const navigation = [
  { label: 'Ringkasan', icon: '▦', section: 'Umum' },
  { label: 'Organisasi', icon: '⌂', section: 'Pengaturan' },
  { label: 'Pengguna & Akses', icon: '♙', section: 'Pengaturan' },
  { label: 'Master Data', icon: '▤', section: 'Data' },
  { label: 'Persediaan', icon: '▥', section: 'Operasional' },
  { label: 'Pembelian', icon: '⇩', section: 'Operasional' },
  { label: 'Penjualan', icon: '⇧', section: 'Operasional' },
  { label: 'Keuangan', icon: '◎', section: 'Operasional' },
]

function App() {
  const [activePage, setActivePage] = useState('Ringkasan')
  const sections = [...new Set(navigation.map((item) => item.section))]

  return (
    <div className="app-shell">
      <aside className="sidebar">
        <a className="brand" href="/" aria-label="ERP Single Company beranda">
          <span className="brand-mark">E</span>
          <span className="brand-copy">
            <strong>ERP Single</strong>
            <small>COMPANY PLATFORM</small>
          </span>
        </a>
        <div className="workspace-label">WORKSPACE</div>
        <nav aria-label="Navigasi utama">
          {sections.map((section) => (
            <div className="nav-section" key={section}>
              <div className="nav-heading">{section}</div>
              {navigation.filter((item) => item.section === section).map((item) => (
                <button
                  className={activePage === item.label ? 'nav-item active' : 'nav-item'}
                  key={item.label}
                  onClick={() => setActivePage(item.label)}
                  type="button"
                >
                  <span className="nav-icon" aria-hidden="true">{item.icon}</span>
                  {item.label}
                </button>
              ))}
            </div>
          ))}
        </nav>
        <div className="sidebar-footer">
          <span className="status-dot" />
          Fondasi aplikasi
          <span className="version">v1</span>
        </div>
      </aside>

      <main className="main-panel">
        <header className="topbar">
          <div className="breadcrumb">
            <span>Workspace</span><span className="crumb-separator">/</span>
            <strong>{activePage}</strong>
          </div>
          <div className="topbar-context">
            <span className="context-indicator" />
            Konteks organisasi belum diatur
          </div>
        </header>

        <div className="page-content">
          <div className="page-heading">
            <div>
              <div className="eyebrow">ERP SINGLE COMPANY</div>
              <h1>{activePage === 'Ringkasan' ? 'Ringkasan' : activePage}</h1>
              <p>
                {activePage === 'Ringkasan'
                  ? 'Pusat kendali operasional perusahaan.'
                  : 'Modul ini disiapkan dalam kerangka aplikasi dan belum diaktifkan.'}
              </p>
            </div>
            <span className="environment-badge">Lingkungan pengembangan</span>
          </div>

          {activePage === 'Ringkasan' ? (
            <>
              <section className="welcome-panel">
                <div className="welcome-copy">
                  <span className="welcome-kicker">SELAMAT DATANG</span>
                  <h2>Fondasi ERP sedang disiapkan.</h2>
                  <p>
                    Struktur aplikasi telah tersedia. Data operasional akan muncul
                    setelah modul, hak akses, dan konfigurasi organisasi diterapkan.
                  </p>
                </div>
                <div className="welcome-art" aria-hidden="true">
                  <div className="art-square square-one" />
                  <div className="art-square square-two" />
                  <div className="art-square square-three" />
                  <div className="art-core">E</div>
                </div>
              </section>

              <div className="section-title">
                <div>
                  <h2>Area kerja</h2>
                  <p>Modul yang direncanakan dalam platform ERP.</p>
                </div>
                <span className="section-caption">STATUS IMPLEMENTASI</span>
              </div>

              <section className="module-grid" aria-label="Daftar modul ERP">
                {navigation.slice(1).map((item) => (
                  <button
                    className="module-card"
                    key={item.label}
                    onClick={() => setActivePage(item.label)}
                    type="button"
                  >
                    <span className="module-icon">{item.icon}</span>
                    <span className="module-name">{item.label}</span>
                    <span className="module-status">Belum diimplementasikan</span>
                    <span className="module-arrow" aria-hidden="true">↗</span>
                  </button>
                ))}
              </section>

              <section className="notice-panel">
                <span className="notice-icon" aria-hidden="true">i</span>
                <div>
                  <strong>Data belum tersedia</strong>
                  <p>
                    Dashboard ini tidak menampilkan angka simulasi. Ringkasan KPI,
                    transaksi, dan saldo akan terhubung ke API setelah modul terkait
                    selesai dibangun.
                  </p>
                </div>
              </section>
            </>
          ) : (
            <section className="empty-module">
              <span className="empty-icon">◫</span>
              <h2>{activePage} belum tersedia</h2>
              <p>
                Modul ini belum memiliki proses bisnis atau data produksi.
                Implementasi akan mengikuti urutan dependensi pada Development Registry.
              </p>
              <button className="back-button" onClick={() => setActivePage('Ringkasan')} type="button">
                Kembali ke ringkasan
              </button>
            </section>
          )}

          <footer className="page-footer">
            <span>ERP Single Company</span>
            <span>Platform internal · {new Date().getFullYear()}</span>
          </footer>
        </div>
      </main>
    </div>
  )
}

export default App
