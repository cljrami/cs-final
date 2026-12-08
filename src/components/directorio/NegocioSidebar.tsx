import { useState, useEffect, useCallback } from 'react';
import { getNegocioData, negocioFetch, clearNegocioSession } from '../../lib/negocioAuth';

interface Props {
  activePage: string;
}

interface AnuncioResumen {
  id: number;
  nombre_negocio: string;
  estado: string;
  fecha_expiracion: string | null;
  plan: { nombre: string | null; duracion_dias: number } | null;
}

function estadoInfo(anuncio: AnuncioResumen | null) {
  if (!anuncio) return { label: 'Sin anuncio', color: 'text-gray-500', dot: 'bg-gray-500' };
  switch (anuncio.estado) {
    case 'aprobado':
      return { label: 'Publicado', color: 'text-green-400', dot: 'bg-green-500' };
    case 'pendiente':
      return { label: 'En revisión', color: 'text-yellow-400', dot: 'bg-yellow-500' };
    case 'rechazado':
      return { label: 'Rechazado', color: 'text-red-400', dot: 'bg-red-500' };
    case 'expirado':
      return { label: 'Expirado', color: 'text-orange-400', dot: 'bg-orange-500' };
    default:
      return { label: anuncio.estado, color: 'text-gray-400', dot: 'bg-gray-400' };
  }
}

export default function NegocioSidebar({ activePage }: Props) {
  const [mobileOpen, setMobileOpen] = useState(false);
  const [anuncio, setAnuncio] = useState<AnuncioResumen | null>(null);
  const [loading, setLoading] = useState(true);
  const [showLogoutModal, setShowLogoutModal] = useState(false);
  const [negocio] = useState(() => getNegocioData());

  const fetchAnuncio = useCallback(() => {
    if (typeof window === 'undefined') return;
    const token = localStorage.getItem('negocio_token');
    if (!token) return;

    setLoading(true);
    negocioFetch(`/api/directorio/anuncio-mio.php?_=${Date.now()}`)
      .then((res) => res.json())
      .then((data) => {
        if (data.success) setAnuncio(data.anuncio || null);
      })
      .catch(() => {})
      .finally(() => setLoading(false));
  }, []);

  useEffect(() => {
    fetchAnuncio();
    const interval = setInterval(fetchAnuncio, 30000);
    const onRefresh = () => fetchAnuncio();
    window.addEventListener('negocio-sidebar-refresh', onRefresh);
    return () => {
      clearInterval(interval);
      window.removeEventListener('negocio-sidebar-refresh', onRefresh);
    };
  }, [fetchAnuncio]);

  const closeMobile = () => setMobileOpen(false);

  const handleLogoutConfirm = () => {
    clearNegocioSession();
    window.location.href = '/negocio/login';
  };

  const estado = estadoInfo(anuncio);
  const nombre = negocio?.nombre || 'Mi negocio';
  const email = negocio?.email || '';
  const inicial = String(nombre).trim().charAt(0).toUpperCase() || 'N';

  const menuItems = [
    { id: 'panel', label: 'Mi Panel', icon: 'fa-chart-line', href: '/directorio/panel' },
    { id: 'mi-plan', label: 'Mi Plan', icon: 'fa-credit-card', href: '/directorio/mi-plan' },
    anuncio
      ? { id: 'anuncio', label: 'Editar Anuncio', icon: 'fa-pen-to-square', href: '/directorio/registro-anuncio?editar=1' }
      : { id: 'anuncio', label: 'Crear Anuncio', icon: 'fa-plus-circle', href: '/directorio/registro-anuncio' },
    { id: 'galeria', label: 'Galería', icon: 'fa-images', href: '/directorio/galeria' },
    { id: 'datos', label: 'Mis Datos', icon: 'fa-id-card', href: '/directorio/mis-datos' },
  ];

  const diasRestantes = anuncio?.fecha_expiracion
    ? Math.ceil((new Date(anuncio.fecha_expiracion).getTime() - Date.now()) / 86400000)
    : null;

  return (
    <>
      <button
        onClick={() => setMobileOpen((v) => !v)}
        className="lg:hidden fixed top-3 left-3 z-50 w-10 h-10 rounded-lg bg-negocio-card border border-negocio-border text-negocio-text flex items-center justify-center"
        aria-label="Abrir menú"
      >
        <i className={`fas ${mobileOpen ? 'fa-times' : 'fa-bars'}`} />
      </button>

      {mobileOpen && (
        <div className="lg:hidden fixed inset-0 bg-black/60 z-40" onClick={closeMobile} />
      )}

      <aside
        className={`fixed left-0 top-0 h-screen w-[260px] bg-negocio-card border-r border-negocio-border z-50 flex flex-col transform transition-transform duration-300 ${
          mobileOpen ? 'translate-x-0' : '-translate-x-full'
        } lg:translate-x-0`}
      >
        <div className="h-16 flex items-center gap-3 px-5 border-b border-negocio-border flex-shrink-0">
          <div className="w-9 h-9 rounded-lg bg-gradient-to-br from-red-500 to-red-600 flex items-center justify-center">
            <i className="fas fa-store text-white text-sm" />
          </div>
          <div className="min-w-0">
            <div className="text-sm font-bold text-white leading-tight">Panel de Negocio</div>
            <div className="text-[10px] text-negocio-muted uppercase tracking-wider">Directorio</div>
          </div>
        </div>

        <div className="flex-1 overflow-y-auto py-4">
          <div className="px-3 pb-2 text-[10px] font-bold uppercase tracking-wider text-negocio-muted">Principal</div>

          <nav className="space-y-1 px-2">
            {menuItems.map((item) => {
              const active = activePage === item.id;
              return (
                <a
                  key={item.id}
                  href={item.href}
                  onClick={closeMobile}
                  className={`flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm transition-colors ${
                    active
                      ? 'bg-red-500/10 text-red-400 font-semibold'
                      : 'text-negocio-muted hover:text-white hover:bg-white/5'
                  }`}
                >
                  <i className={`fas ${item.icon} w-4 text-center`} />
                  <span className="truncate">{item.label}</span>
                  {active && <i className="fas fa-chevron-right ml-auto text-[10px]" />}
                </a>
              );
            })}
          </nav>
        </div>

        <div className="border-t border-negocio-border p-3 flex-shrink-0">
          <div className="flex items-center gap-3">
            <div className="w-9 h-9 rounded-full bg-gradient-to-br from-red-500 to-red-700 flex items-center justify-center text-sm font-bold text-white flex-shrink-0">
              {inicial}
            </div>
            <div className="min-w-0 flex-1">
              <div className="text-sm font-medium text-white truncate">{nombre}</div>
              <div className="text-[11px] text-negocio-muted truncate">{email}</div>
            </div>
            <button
              onClick={() => setShowLogoutModal(true)}
              className="w-8 h-8 rounded-lg text-negocio-muted hover:text-red-400 hover:bg-red-500/10 transition-colors flex items-center justify-center"
              aria-label="Cerrar sesión"
            >
              <i className="fas fa-sign-out-alt text-sm" />
            </button>
          </div>
        </div>
      </aside>

      {showLogoutModal && (
        <div className="fixed inset-0 z-[60] flex items-center justify-center p-4">
          <div className="absolute inset-0 bg-black/70 backdrop-blur-sm" onClick={() => setShowLogoutModal(false)} />
          <div className="relative bg-negocio-card border border-negocio-border rounded-2xl p-6 w-full max-w-sm shadow-2xl">
            <div className="w-12 h-12 rounded-xl bg-red-500/10 flex items-center justify-center mb-4">
              <i className="fas fa-sign-out-alt text-red-400 text-xl" />
            </div>
            <h3 className="text-lg font-bold text-white mb-2">Cerrar sesión</h3>
            <p className="text-sm text-negocio-muted mb-6">¿Seguro que quieres salir de tu panel de negocio?</p>
            <div className="flex gap-3">
              <button
                onClick={() => setShowLogoutModal(false)}
                className="flex-1 py-2.5 rounded-lg bg-white/5 border border-negocio-border text-white text-sm font-medium hover:bg-white/10 transition-colors"
              >
                Cancelar
              </button>
              <button
                onClick={handleLogoutConfirm}
                className="flex-1 py-2.5 rounded-lg bg-gradient-to-r from-red-500 to-red-600 text-white text-sm font-semibold hover:opacity-90 transition-opacity"
              >
                Cerrar sesión
              </button>
            </div>
          </div>
        </div>
      )}
    </>
  );
}
