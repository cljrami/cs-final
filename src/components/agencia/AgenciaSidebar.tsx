// src/components/agencia/AgenciaSidebar.tsx
import { useState, useEffect, useCallback } from 'react';
import { Skeleton } from '../ui/Skeleton';

interface Props {
  activePage?: string;
  sidebarMode?: 'agencia' | 'escort' | 'aviso';
  avisoId?: number;
}

interface AgenciaData {
  id: number;
  nombre: string;
  logo_url: string | null;
  plan_nombre: string | null;
  plan_color: string | null;
  plan_estado: string | null;
  cuenta_aprobada: number;
  activa: number;
}

export default function AgenciaSidebar({ activePage = 'dashboard', sidebarMode = 'agencia', avisoId: avisoIdProp }: Props) {
  const [mobileOpen, setMobileOpen] = useState(false);
  const [agencia, setAgencia] = useState<AgenciaData | null>(null);
  const [loading, setLoading] = useState(true);
  const [showLogoutModal, setShowLogoutModal] = useState(false);
  const [avisoId, setAvisoId] = useState<number | undefined>(avisoIdProp);
const [avisoSlug, setAvisoSlug] = useState<string | undefined>(undefined);

  // Read avisoId from URL in 'aviso'/'escort' mode if not provided as prop
  useEffect(() => {
    if (avisoIdProp) return;
    if (sidebarMode === 'aviso') {
      const match = window.location.pathname.match(/\/([a-z0-9-]+)\/escort-(\d+)/) || window.location.pathname.match(/\/agencia-aviso\/(\d+)/);
      if (match) {
        if (match[2]) {
          setAvisoSlug(match[1]);
          setAvisoId(Number(match[2]));
        } else {
          setAvisoId(Number(match[1]));
        }
      }
    } else if (sidebarMode === 'escort') {
      const match = window.location.pathname.match(/\/mi-agencia\/avisos\/(?:editar|resumen|fotos|historias|comentarios|estadisticas|datos)\/(\d+)/);
      if (match) {
        setAvisoId(Number(match[1]));
      }
    }
  }, [sidebarMode, avisoIdProp]);

  const fetchSidebar = useCallback(() => {
    const token = localStorage.getItem('agencia_token');
    if (!token) return;

    setLoading(true);
    const ts = Date.now();
    fetch(`/api/agencias/micuenta-status.php?_=${ts}`, {
      headers: { 'Authorization': `Bearer ${token}` }
    })
      .then(res => {
        if (res.status === 401) {
          localStorage.removeItem('agencia_token');
          return;
        }
        if (!res.ok) throw new Error(`Error ${res.status}`);
        return res.json();
      })
      .then(data => {
        if (data && data.success) {
          setAgencia({
            id: data.agencia?.id || 0,
            nombre: data.agencia?.nombre || 'Agencia',
            logo_url: data.agencia?.logo_url || null,
            plan_nombre: data.plan_nombre || null,
            plan_color: null,
            plan_estado: data.plan_estado || null,
            cuenta_aprobada: data.agencia?.cuenta_aprobada ?? 0,
            activa: data.agencia?.activa ?? 1,
          });
        }
      })
      .catch((err: any) => {
        if (err.message?.includes('401') || !navigator.onLine) return;
        console.error('Sidebar fetch error:', err);
      })
      .finally(() => setLoading(false));
  }, []);

  useEffect(() => {
    fetchSidebar();
    const interval = setInterval(fetchSidebar, 15000);
    const onRefresh = () => fetchSidebar();
    window.addEventListener('sidebar-refresh', onRefresh);
    return () => {
      clearInterval(interval);
      window.removeEventListener('sidebar-refresh', onRefresh);
    };
  }, [fetchSidebar]);

  const toggleMobile = () => setMobileOpen(!mobileOpen);
  const closeMobile = () => setMobileOpen(false);

  const handleLogoutClick = (e: React.MouseEvent) => {
    e.preventDefault();
    setShowLogoutModal(true);
  };

  const handleLogoutConfirm = () => {
    localStorage.removeItem('agencia_token');
    localStorage.removeItem('agencia_data');
    window.location.href = '/login-agencia';
  };

  const menuItems = sidebarMode === 'escort' ? [
    { id: 'volver', label: 'Volver al Panel', icon: 'fa-arrow-left', href: '/mi-agencia/' },
    { id: 'resumen', label: 'Resumen', icon: 'fa-chart-line', href: avisoId ? `/mi-agencia/avisos/resumen/${avisoId}` : '/mi-agencia/' },
    { id: 'perfil', label: 'Editar Perfil', icon: 'fa-user-edit', href: avisoId ? `/mi-agencia/avisos/editar/${avisoId}` : '/mi-agencia/perfil' },
    { id: 'fotos', label: 'Gestionar Fotos', icon: 'fa-images', href: avisoId ? `/mi-agencia/avisos/fotos/${avisoId}` : '/mi-agencia/avisos/' },
    { id: 'historias', label: 'Mis Historias', icon: 'fa-history', href: avisoId ? `/mi-agencia/avisos/historias/${avisoId}` : '/mi-agencia/' },
    { id: 'comentarios', label: 'Mis Comentarios', icon: 'fa-comments', href: avisoId ? `/mi-agencia/avisos/comentarios/${avisoId}` : '/mi-agencia/' },
    { id: 'estadisticas', label: 'Estadísticas', icon: 'fa-chart-simple', href: avisoId ? `/mi-agencia/avisos/estadisticas/${avisoId}` : '/mi-agencia/' },
    { id: 'datos', label: 'Mis Datos', icon: 'fa-id-card', href: avisoId ? `/mi-agencia/avisos/datos/${avisoId}` : '/mi-agencia/perfil' },
  ] : sidebarMode === 'aviso' ? [
    { id: 'resumen', label: 'Resumen', icon: 'fa-chart-line', href: avisoId ? (avisoSlug ? `/agencias/${avisoSlug}/escort-${avisoId}` : `/agencia-aviso/${avisoId}`) : '/mi-agencia/avisos/' },
    { id: 'perfil', label: 'Editar Perfil', icon: 'fa-user-edit', href: avisoId ? `/mi-agencia/avisos/editar/${avisoId}` : '/mi-agencia/avisos/' },
    { id: 'fotos', label: 'Gestionar Fotos', icon: 'fa-images', href: avisoId ? `/mi-agencia/avisos/editar/${avisoId}` : '/mi-agencia/avisos/' },
    { id: 'historias', label: 'Mis Historias', icon: 'fa-history', href: avisoId ? `/mi-agencia/avisos/editar/${avisoId}` : '/mi-agencia/avisos/' },
    { id: 'comentarios', label: 'Mis Comentarios', icon: 'fa-comments', href: avisoId ? (avisoSlug ? `/agencias/${avisoSlug}/escort-${avisoId}` : `/agencia-aviso/${avisoId}`) : '/mi-agencia/avisos/' },
    { id: 'estadisticas', label: 'Estadísticas', icon: 'fa-chart-simple', href: avisoId ? (avisoSlug ? `/agencias/${avisoSlug}/escort-${avisoId}` : `/agencia-aviso/${avisoId}`) : '/mi-agencia/avisos/' },
  ] : [
    { id: 'dashboard', label: 'Resumen', icon: 'fa-chart-line', href: '/mi-agencia/' },
    { id: 'perfil', label: 'Perfil', icon: 'fa-user', href: '/mi-agencia/perfil' },
    { id: 'plan', label: 'Plan', icon: 'fa-credit-card', href: '/mi-agencia/plan' },
    { id: 'pagos', label: 'Pagos', icon: 'fa-receipt', href: '/mi-agencia/pagos' },
    { id: 'datos', label: 'Mis Datos', icon: 'fa-id-card', href: '/mi-agencia/datos' },
    { id: 'avisos', label: 'Mis Avisos', icon: 'fa-file-alt', href: '/mi-agencia/avisos' },
  ];

  const isActive = (id: string) => activePage === id;

  const renderMenuItem = (item: { id: string; label: string; icon: string; href: string }) => {
    const active = isActive(item.id);
    return (
      <a
        key={item.id}
        href={item.href}
        onClick={closeMobile}
        className={`
          flex items-center gap-3.5 px-3 py-2.5 rounded-lg mb-1 text-sm
          transition-all duration-200
          ${active
            ? 'bg-gradient-to-r from-amber-500 to-orange-600 text-white shadow-lg shadow-amber-500/20'
            : 'text-gray-400 hover:bg-[#2d2d44] hover:text-white'
          }
        `}
      >
        <i className={`fas ${item.icon} w-6 text-center`}></i>
        <div className="flex-1 min-w-0">
          <span>{item.label}</span>
        </div>
      </a>
    );
  };

  const skeletonBase = { baseColor: '#2d2d44', highlightColor: '#3d3d5c' };

  return (
    <>
      {mobileOpen && (
        <div
          onClick={closeMobile}
          className="fixed inset-0 bg-black/60 backdrop-blur-sm z-[99] lg:hidden transition-opacity duration-300"
        />
      )}

      <button
        onClick={toggleMobile}
        className="fixed top-3 left-3 z-[101] bg-[#1a1a2e] border border-[#2d2d44] text-white p-2.5 rounded-lg lg:hidden shadow-lg shadow-black/30 active:scale-95 transition-transform"
        aria-label="Menu"
      >
        <i className={`fas ${mobileOpen ? 'fa-times' : 'fa-bars'} text-lg`}></i>
      </button>

      <aside className={`
        fixed top-0 left-0 h-[100dvh] w-[260px] bg-[#1a1a2e] border-r border-[#2d2d44]
        flex flex-col z-[100] transition-transform duration-300 ease-in-out
        ${mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'}
      `}>
        <div className="p-4 lg:p-5 border-b border-[#2d2d44] flex items-center gap-3 flex-shrink-0">
          <div className="w-9 h-9 bg-gradient-to-br from-amber-500 to-orange-600 rounded-lg flex items-center justify-center flex-shrink-0">
            <i className="fas fa-building text-white"></i>
          </div>
          <div className="min-w-0">
            <div className="font-bold text-base lg:text-lg truncate">Panel Agencia</div>
            <div className="text-xs text-gray-500">Agencia</div>
          </div>
        </div>

        <div className="flex-1 overflow-y-auto p-3 min-h-0">
          <div className="text-[0.7rem] text-gray-500 uppercase tracking-widest px-3 mb-2">
            Principal
          </div>
          {loading ? (
            <div className="px-3 pb-2 space-y-2">
              <Skeleton height={44} width="100%" borderRadius="0.75rem" />
              <Skeleton height={44} width="100%" borderRadius="0.75rem" />
              <Skeleton height={44} width="100%" borderRadius="0.75rem" />
            </div>
          ) : (
            <>{menuItems.map(item => renderMenuItem(item))}</>
          )}
        </div>

        <div className="p-3 lg:p-4 border-t border-[#2d2d44] flex-shrink-0 bg-[#1a1a2e]">
          <div className="flex items-center gap-3 p-2 rounded-lg bg-[#2d2d44]">
            <div className="w-8 h-8 lg:w-9 lg:h-9 bg-gradient-to-br from-amber-500 to-orange-600 rounded-full flex items-center justify-center font-bold text-sm flex-shrink-0 overflow-hidden relative">
              {agencia?.logo_url ? (
                <img src={agencia.logo_url} alt="" className="w-full h-full object-cover" />
              ) : (
                <i className="fas fa-building text-white text-xs"></i>
              )}
            </div>
            <div className="flex-1 min-w-0">
              <div className="text-sm font-medium truncate">
                {loading ? <Skeleton width={120} height={16} {...skeletonBase} /> : (agencia?.nombre || 'Agencia')}
              </div>
              <div className="text-[10px] text-gray-500 font-mono mt-0.5">
                {loading ? <Skeleton width={80} height={12} {...skeletonBase} /> : `ID: #${agencia?.id || 0}`}
              </div>
              {agencia?.plan_nombre && (
                <div className="flex items-center gap-1.5 mt-0.5">
                  <span
                    className="w-1.5 h-1.5 rounded-full"
                    style={{ backgroundColor: agencia.plan_color || '#f59e0b' }}
                  />
                  <span className="text-[11px] text-gray-400">{agencia.plan_nombre}</span>
                </div>
              )}
            </div>
          </div>

          <button
            onClick={handleLogoutClick}
            className="flex items-center gap-2 mt-2 lg:mt-3 text-red-500 text-sm bg-transparent border-none cursor-pointer p-2 w-full text-left rounded-lg hover:bg-red-500/10 transition-colors active:scale-[0.98]"
          >
            <i className="fas fa-sign-out-alt w-6 text-center"></i>
            Cerrar Sesión
          </button>
        </div>
      </aside>

      {showLogoutModal && (
        <div className="fixed inset-0 z-[200] flex items-center justify-center p-3 lg:p-4 bg-black/70 backdrop-blur-sm">
          <div className="bg-[#1a1a2e] border border-[#2d2d44] rounded-2xl w-full max-w-[320px] lg:max-w-sm shadow-2xl p-5 lg:p-6">
            <div className="flex flex-col items-center text-center">
              <div className="w-12 h-12 lg:w-14 lg:h-14 rounded-full bg-red-500/10 flex items-center justify-center mb-3 lg:mb-4">
                <i className="fas fa-sign-out-alt text-red-400 text-lg lg:text-xl"></i>
              </div>
              <h3 className="text-base lg:text-lg font-bold text-white mb-1 lg:mb-2">Cerrar sesión?</h3>
              <p className="text-gray-400 text-sm mb-4 lg:mb-6">Estás seguro de que deseas salir del panel?</p>
              <div className="flex gap-3 w-full">
                <button
                  onClick={() => setShowLogoutModal(false)}
                  className="flex-1 px-3 py-2 lg:px-4 lg:py-2.5 bg-[#2d2d44] hover:bg-[#3d3d5c] text-white font-medium rounded-lg transition-colors text-sm"
                >
                  Cancelar
                </button>
                <button
                  onClick={handleLogoutConfirm}
                  className="flex-1 px-3 py-2 lg:px-4 lg:py-2.5 bg-gradient-to-r from-red-500 to-red-600 hover:from-red-600 hover:to-red-700 text-white font-semibold rounded-lg transition-all shadow-lg shadow-red-500/20 text-sm"
                >
                  Salir
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </>
  );
}