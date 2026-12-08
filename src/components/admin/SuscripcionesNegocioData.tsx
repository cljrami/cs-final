import { useState, useEffect, useCallback } from 'react';
import { esAdminOSuperior } from '../../lib/adminRole';
import ComprobanteThumb from '../ui/ComprobanteThumb';
import { Skeleton } from '../ui/Skeleton';
import ActionMenu from '../ui/ActionMenu';
import type { ActionItem } from '../ui/ActionMenu';
import SearchFilters from './SearchFilters';
import StatCard from '../ui/StatCard';

interface NegocioInfo {
  id: number;
  nombre: string;
  email: string;
  telefono: string | null;
  activo?: number;
}

interface PlanInfo {
  id: number;
  nombre: string;
  duracion_dias: number;
  precio: number;
  destacada: number;
}

interface AnuncioInfo {
  id: number;
  slug: string | null;
  nombre_negocio: string | null;
  estado: string | null;
  url: string | null;
}

interface SuscripcionInfo {
  estado: string;
  estado_calculado: string;
  estado_pago: string | null;
  fecha_solicitud: string | null;
  fecha_aprobacion: string | null;
  fecha_fin: string | null;
  precio_pagado: number;
  moneda: string;
  comprobante_pago: string | null;
  motivo_rechazo: string | null;
  notas_admin: string | null;
  aprobado_por_nombre?: string | null;
  rechazado_por_nombre?: string | null;
  creado_en: string;
  dias_restantes: number;
}

interface PagoInfo {
  id: number | null;
  monto: number;
  moneda: string;
  estado_pago: string | null;
  comprobante_url: string | null;
}

interface HistorialItem {
  suscripcion_id: number;
  plan_negocio_id: number;
  plan_nombre: string | null;
  duracion_dias: number;
  precio: number;
  estado: string;
  fecha_solicitud: string | null;
  fecha_aprobacion: string | null;
  fecha_fin: string | null;
  comprobante_url: string | null;
  motivo_rechazo: string | null;
  notas_admin: string | null;
  creado_en: string;
}

interface SuscripcionNegocio {
  suscripcion_id: number;
  usuario_negocio_id: number;
  negocio: NegocioInfo;
  plan: PlanInfo;
  anuncio: AnuncioInfo | null;
  suscripcion: SuscripcionInfo;
  pago: PagoInfo;
  historial?: HistorialItem[];
}

interface Stats {
  total: number;
  pendientes: number;
  aprobadas: number;
  rechazadas: number;
  canceladas: number;
  expiradas: number;
}

const API_BASE = '/api/admin/suscripciones-negocio.php';
const API_ACCION = '/api/admin/suscripciones-negocio-aprobar.php';

function getAdminToken(): string {
  return localStorage.getItem('admin_token') || '';
}

function formatDate(date: string | null): string {
  if (!date) return '-';
  const d = date.includes(' ') ? date.split(' ')[0] : date;
  return new Date(d + 'T12:00:00').toLocaleDateString('es-CL');
}

function formatMoney(amount: number | string | null | undefined): string {
  if (amount == null) return '$0';
  const num = typeof amount === 'string' ? parseFloat(amount) : amount;
  if (isNaN(num)) return '$0';
  return '$' + num.toLocaleString('es-CL');
}

const statConfig = [
  { key: 'total' as keyof Stats, icon: 'fa-layer-group', label: 'Total', color: '#3b82f6' },
  { key: 'pendientes' as keyof Stats, icon: 'fa-clock', label: 'Pendientes', color: '#f59e0b' },
  { key: 'aprobadas' as keyof Stats, icon: 'fa-check-circle', label: 'Aprobadas', color: '#10b981' },
  { key: 'rechazadas' as keyof Stats, icon: 'fa-times-circle', label: 'Rechazadas', color: '#ef4444' },
  { key: 'expiradas' as keyof Stats, icon: 'fa-hourglass-end', label: 'Expiradas', color: '#f97316' },
];

export default function SuscripcionesNegocioData() {
  const [suscripciones, setSuscripciones] = useState<SuscripcionNegocio[]>([]);
  const [stats, setStats] = useState<Stats | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');
  const [filterEstado, setFilterEstado] = useState('todos');
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(false);
  const [actionLoading, setActionLoading] = useState<number | null>(null);

  const [detalleModal, setDetalleModal] = useState<SuscripcionNegocio | null>(null);
  const [detalleLoading, setDetalleLoading] = useState(false);
  const [rechazarModal, setRechazarModal] = useState<SuscripcionNegocio | null>(null);
  const [motivoRechazo, setMotivoRechazo] = useState('');
  const [aprobarModal, setAprobarModal] = useState<SuscripcionNegocio | null>(null);
  const [eliminarModal, setEliminarModal] = useState<SuscripcionNegocio | null>(null);
  const [eliminarLoading, setEliminarLoading] = useState(false);

  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    const estadoParam = params.get('estado');
    const estadoMapUrl: Record<string, string> = {
      pendiente: 'pendiente_comprobante',
      comprobante_subido: 'comprobante_subido',
      aprobado: 'aprobado',
      rechazado: 'rechazado',
      cancelado: 'cancelado',
      expirado: 'expirado',
    };
    if (estadoParam && estadoMapUrl[estadoParam]) {
      setFilterEstado(estadoMapUrl[estadoParam]);
    }
  }, []);

  const fetchData = useCallback(async (pageNum: number, append: boolean) => {
    setLoading(true);
    setError('');
    try {
      const params = new URLSearchParams({
        page: String(pageNum),
        limit: '20',
        estado: filterEstado,
        buscar: search,
      });
      const res = await fetch(`${API_BASE}?${params.toString()}`, {
        headers: { Authorization: `Bearer ${getAdminToken()}` },
      });
      const data = await res.json();
      if (data.success) {
        const items: SuscripcionNegocio[] = data.suscripciones ?? [];
        if (append) {
          setSuscripciones(prev => [...prev, ...items]);
        } else {
          setSuscripciones(items);
        }
        const c = data.counts ?? {};
        setStats({
          total: c.todos ?? 0,
          pendientes: c.pendientes ?? 0,
          aprobadas: c.aprobadas ?? 0,
          rechazadas: c.rechazadas ?? 0,
          canceladas: c.canceladas ?? 0,
          expiradas: c.expiradas ?? 0,
        });
        setHasMore(data.pagination?.hasMore ?? false);
      } else {
        setError(data.error || 'Error cargando datos');
      }
    } catch {
      setError('Error de conexión con el servidor');
    } finally {
      setLoading(false);
    }
  }, [filterEstado, search]);

  useEffect(() => {
    setPage(1);
    fetchData(1, false);
  }, [filterEstado, search]);

  const fetchDetalle = async (id: number) => {
    setDetalleLoading(true);
    try {
      const res = await fetch(`${API_BASE}?id=${id}`, {
        headers: { Authorization: `Bearer ${getAdminToken()}` },
      });
      const data = await res.json();
      if (data.success) {
        setDetalleModal(data.suscripcion);
      } else {
        setError(data.error);
      }
    } catch {
      setError('Error cargando detalle');
    } finally {
      setDetalleLoading(false);
    }
  };

  const handleAprobar = async (id: number) => {
    setActionLoading(id);
    try {
      const res = await fetch(API_ACCION, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${getAdminToken()}` },
        body: JSON.stringify({ id, accion: 'aprobar' }),
      });
      const data = await res.json();
      if (data.success) {
        setAprobarModal(null);
        fetchData(1, false);
        setPage(1);
        window.dispatchEvent(new Event('counts-refresh'));
      } else {
        setError(data.error);
      }
    } catch {
      setError('Error de conexión');
    } finally {
      setActionLoading(null);
    }
  };

  const handleRechazar = async () => {
    if (!rechazarModal) return;
    if (!motivoRechazo.trim()) {
      setError('Debes indicar el motivo del rechazo');
      return;
    }
    setActionLoading(rechazarModal.suscripcion_id);
    try {
      const res = await fetch(API_ACCION, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${getAdminToken()}` },
        body: JSON.stringify({ id: rechazarModal.suscripcion_id, accion: 'rechazar', motivo: motivoRechazo.trim() }),
      });
      const data = await res.json();
      if (data.success) {
        setRechazarModal(null);
        setMotivoRechazo('');
        fetchData(1, false);
        setPage(1);
        window.dispatchEvent(new Event('counts-refresh'));
      } else {
        setError(data.error);
      }
    } catch {
      setError('Error de conexión');
    } finally {
      setActionLoading(null);
    }
  };

  const handleEliminarNegocio = async () => {
    if (!eliminarModal) return;
    setEliminarLoading(true);
    try {
      const res = await fetch('/api/admin/directorio-negocio-eliminar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${getAdminToken()}` },
        body: JSON.stringify({ usuario_negocio_id: eliminarModal.usuario_negocio_id }),
      });
      const data = await res.json();
      if (data.success) {
        setEliminarModal(null);
        setPage(1);
        fetchData(1, false);
        window.dispatchEvent(new Event('counts-refresh'));
      } else {
        setError(data.error || 'No se pudo eliminar el negocio');
      }
    } catch {
      setError('Error de conexión');
    } finally {
      setEliminarLoading(false);
    }
  };

  const getEstadoBadge = (estado: string) => {
    const styles: Record<string, string> = {
      pendiente_aprobacion: 'bg-yellow-900/40 text-yellow-400 border-yellow-800/50',
      activa: 'bg-emerald-900/40 text-emerald-400 border-emerald-800/50',
      expirada: 'bg-red-900/40 text-red-400 border-red-800/50',
      cancelada: 'bg-amber-900/40 text-amber-400 border-amber-800/50',
      rechazada: 'bg-rose-900/60 text-rose-300 border-rose-600/60 font-semibold',
    };
    const textos: Record<string, string> = {
      pendiente_aprobacion: 'Pendiente', activa: 'Activa', expirada: 'Expirada',
      cancelada: 'Cancelada', rechazada: 'Rechazada',
    };
    return (
      <span className={`px-2 py-0.5 rounded-full text-xs font-medium border ${styles[estado] || styles.expirada}`}>
        {textos[estado] || estado}
      </span>
    );
  };

  const getEstadoIcon = (estado: string) => {
    const icons: Record<string, string> = {
      pendiente_aprobacion: 'fa-clock', activa: 'fa-check-circle',
      expirada: 'fa-times-circle', cancelada: 'fa-ban', rechazada: 'fa-times-circle',
    };
    return icons[estado] || 'fa-question-circle';
  };

  const getEstadoPagoBadge = (estado: string | null) => {
    if (!estado) return <span className="text-gray-600 text-xs">—</span>;
    const styles: Record<string, string> = {
      pendiente_comprobante: 'bg-yellow-900/40 text-yellow-400 border-yellow-800/50',
      comprobante_subido: 'bg-blue-900/40 text-blue-400 border-blue-800/50',
      pendiente: 'bg-yellow-900/40 text-yellow-400 border-yellow-800/50',
      verificado: 'bg-emerald-900/40 text-emerald-400 border-emerald-800/50',
      aprobado: 'bg-emerald-900/40 text-emerald-400 border-emerald-800/50',
      rechazado: 'bg-rose-900/60 text-rose-300 border-rose-600/60',
    };
    const textos: Record<string, string> = {
      pendiente_comprobante: 'Sin comprobante', comprobante_subido: 'Comprobante subido',
      pendiente: 'Pendiente', verificado: 'Verificado', aprobado: 'Aprobado', rechazado: 'Rechazado',
    };
    return (
      <span className={`px-2 py-0.5 rounded-full text-[10px] font-medium border ${styles[estado] || 'bg-gray-900/40 text-gray-400 border-gray-700/50'}`}>
        {textos[estado] || estado}
      </span>
    );
  };

  const isAdminOsuperior = esAdminOSuperior();

  const puedeResolver = (s: SuscripcionNegocio) =>
    s.suscripcion.estado_calculado === 'pendiente_aprobacion' || s.suscripcion.estado_calculado === 'rechazada';

  const getRowActions = (s: SuscripcionNegocio): ActionItem[] => {
    const acts: ActionItem[] = [];
    acts.push({ label: 'Ver detalle', icon: 'fa-eye', onClick: () => fetchDetalle(s.suscripcion_id) });
    if (isAdminOsuperior && puedeResolver(s)) {
      if (s.suscripcion.estado_calculado !== 'activa') {
        acts.push({ label: 'Aprobar plan', icon: 'fa-check', onClick: () => setAprobarModal(s), disabled: actionLoading === s.suscripcion_id });
        acts.push({ label: 'Rechazar plan', icon: 'fa-times', danger: true, onClick: () => { setRechazarModal(s); setMotivoRechazo(''); }, disabled: actionLoading === s.suscripcion_id });
      }
    }
    if (isAdminOsuperior && (!s.anuncio || s.anuncio.estado === 'eliminado')) {
      acts.push({
        label: 'Eliminar negocio',
        icon: 'fa-trash',
        danger: true,
        onClick: () => setEliminarModal(s),
        disabled: actionLoading === s.suscripcion_id || eliminarLoading,
      });
    }
    return acts;
  };

  if (error && suscripciones.length === 0 && !detalleModal) {
    return (
      <div className="bg-red-500/10 border border-red-500/20 rounded-xl p-6 text-red-400">
        <i className="fas fa-exclamation-circle mr-2"></i>{error}
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl md:text-3xl font-extrabold bg-gradient-to-r from-amber-300 to-amber-500 bg-clip-text text-transparent mb-2">Suscripciones de Negocio</h1>
        <p className="text-gray-400 mb-8">Aprueba o rechaza los planes y pagos de los negocios del directorio</p>
      </div>

      {error && (
        <div className="bg-red-500/10 border border-red-500/20 rounded-lg px-4 py-3 text-red-400 text-sm flex items-center justify-between">
          <span><i className="fas fa-exclamation-circle mr-2"></i>{error}</span>
          <button onClick={() => setError('')} className="text-red-300 hover:text-white"><i className="fas fa-times"></i></button>
        </div>
      )}

      <div className="grid grid-cols-2 md:grid-cols-5 gap-4 mb-8">
        {statConfig.map((stat) => (
          <StatCard key={stat.key} icon={stat.icon} value={stats?.[stat.key] ?? 0} label={stat.label} color={stat.color} loading={loading} />
        ))}
      </div>

      <SearchFilters
        search={search}
        onSearch={setSearch}
        placeholder="Buscar negocio, email, teléfono o plan..."
        filters={[
          { key: 'todos', label: 'Todos' },
          { key: 'pendiente_comprobante', label: 'Sin comprobante' },
          { key: 'comprobante_subido', label: 'Comprobante subido' },
          { key: 'aprobado', label: 'Aprobadas' },
          { key: 'rechazado', label: 'Rechazadas' },
          { key: 'expirado', label: 'Expiradas' },
          { key: 'cancelado', label: 'Canceladas' },
        ]}
        activeFilter={filterEstado}
        onFilterChange={setFilterEstado}
      />

      <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl overflow-hidden">
        {loading ? (
          <div className="overflow-x-auto">
            <table className="w-full" style={{ minWidth: 1200 }}>
              <thead>
                <tr className="border-b border-[#2a2a3e] text-left text-xs text-gray-400 uppercase">
                  <th className="px-4 py-3">Negocio</th>
                  <th className="px-4 py-3">Plan</th>
                  <th className="px-4 py-3">Estado</th>
                  <th className="px-4 py-3">Pago</th>
                  <th className="px-4 py-3">Comprobante</th>
                  <th className="px-4 py-3">Solicitado</th>
                  <th className="px-4 py-3">Vence</th>
                  <th className="px-4 py-3">Anuncio</th>
                  <th className="px-4 py-3 text-right">Acciones</th>
                </tr>
              </thead>
              <tbody>
                {[...Array(5)].map((_, i) => (
                  <tr key={i} className="border-b border-[#2a2a3e]">
                    <td className="px-4 py-3">
                      <div className="flex items-center gap-3">
                        <Skeleton width={36} height={36} circle />
                        <div className="flex-1">
                          <Skeleton width={150} height={18} className="mb-2" />
                          <Skeleton width={100} height={12} />
                        </div>
                      </div>
                    </td>
                    <td className="px-4 py-3"><Skeleton width={120} height={18} /></td>
                    <td className="px-4 py-3"><Skeleton width={90} height={18} /></td>
                    <td className="px-4 py-3"><Skeleton width={90} height={18} /></td>
                    <td className="px-4 py-3"><Skeleton width={64} height={48} /></td>
                    <td className="px-4 py-3"><Skeleton width={80} height={18} /></td>
                    <td className="px-4 py-3"><Skeleton width={80} height={18} /></td>
                    <td className="px-4 py-3"><Skeleton width={80} height={18} /></td>
                    <td className="px-4 py-3"></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : suscripciones.length === 0 ? (
          <div className="p-12 text-center">
            <i className="fas fa-store text-4xl text-gray-600 mb-4"></i>
            <p className="text-gray-400 mb-4">No hay suscripciones de negocio</p>
          </div>
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full" style={{ minWidth: 1200 }}>
                <thead>
                  <tr className="border-b border-[#2a2a3e] text-left text-xs text-gray-400 uppercase">
                    <th className="px-4 py-3">Negocio</th>
                    <th className="px-4 py-3">Plan</th>
                    <th className="px-4 py-3">Estado</th>
                    <th className="px-4 py-3">Pago</th>
                    <th className="px-4 py-3">Comprobante</th>
                    <th className="px-4 py-3">Solicitado</th>
                    <th className="px-4 py-3">Vence</th>
                    <th className="px-4 py-3">Anuncio</th>
                    <th className="px-4 py-3 text-right">Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  {suscripciones.map((s) => (
                    <tr key={s.suscripcion_id} className="border-b border-[#2a2a3e] last:border-0 hover:bg-[#252538] transition-colors">
                      <td className="px-4 py-3 whitespace-nowrap">
                        <div className="flex items-center gap-3">
                          <div className="w-9 h-9 rounded-full bg-[#2a2a3e] flex items-center justify-center text-gray-400 flex-shrink-0">
                            <i className="fas fa-store text-xs" />
                          </div>
                          <div>
                            <div className="text-white font-medium text-sm">{s.negocio.nombre || '—'}</div>
                            <div className="text-gray-500 text-xs">{s.negocio.email || '—'}</div>
                            {s.negocio.telefono && <div className="text-gray-500 text-[11px]">{s.negocio.telefono}</div>}
                            {s.negocio.activo === 0 && (
                              <span className="inline-block mt-0.5 px-1.5 py-0.5 bg-red-900/40 text-red-400 text-[10px] rounded">Inactivo</span>
                            )}
                          </div>
                        </div>
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap">
                        <div className="text-white text-sm">{s.plan.nombre || '—'}</div>
                        <div className="text-gray-500 text-xs">
                          {s.plan.duracion_dias ? `${s.plan.duracion_dias}d · ` : ''}{formatMoney(s.plan.precio)}
                        </div>
                        {s.plan.destacada === 1 && (
                          <span className="inline-block mt-0.5 px-1.5 py-0.5 bg-purple-900/40 text-purple-300 text-[10px] rounded">Destacado</span>
                        )}
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap">
                        <div className="flex flex-col gap-1">
                          <div className="flex items-center gap-1.5">
                            <i className={`fas ${getEstadoIcon(s.suscripcion.estado_calculado)} text-[10px] ${
                              s.suscripcion.estado_calculado === 'activa' ? 'text-emerald-400'
                              : s.suscripcion.estado_calculado === 'pendiente_aprobacion' ? 'text-yellow-400'
                              : s.suscripcion.estado_calculado === 'rechazada' ? 'text-rose-400'
                              : 'text-red-400'
                            }`} />
                            {getEstadoBadge(s.suscripcion.estado_calculado)}
                          </div>
                          {s.suscripcion.estado_calculado === 'activa' && (
                            <span className="text-[11px] text-emerald-400 font-medium">{s.suscripcion.dias_restantes} días rest.</span>
                          )}
                          {s.suscripcion.motivo_rechazo && s.suscripcion.estado_calculado === 'rechazada' && (
                            <span className="text-[10px] text-rose-300 max-w-[180px] truncate" title={s.suscripcion.motivo_rechazo}>{s.suscripcion.motivo_rechazo}</span>
                          )}
                        </div>
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap">
                        <div className="text-sm text-white font-medium">{formatMoney(s.suscripcion.precio_pagado)}</div>
                        <div className="mt-1">{getEstadoPagoBadge(s.suscripcion.estado_pago)}</div>
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap">
                        {s.suscripcion.comprobante_pago ? (
                          <ComprobanteThumb url={s.suscripcion.comprobante_pago} scope="admin" group="susc-negocio-comprobante" />
                        ) : (
                          <span className="text-gray-600 text-xs">—</span>
                        )}
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap">
                        <div className="text-sm text-gray-300">{formatDate(s.suscripcion.fecha_solicitud)}</div>
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap">
                        {s.suscripcion.fecha_fin ? (
                          <>
                            <div className={`text-sm ${s.suscripcion.estado_calculado === 'activa' && s.suscripcion.dias_restantes <= 7 ? 'text-amber-400 font-semibold' : 'text-white'}`}>
                              {formatDate(s.suscripcion.fecha_fin)}
                            </div>
                            <div className="text-[11px] text-gray-500">Vence</div>
                          </>
                        ) : (
                          <span className="text-gray-600 text-xs">—</span>
                        )}
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap">
                        {s.anuncio?.url ? (
                          <a href={s.anuncio.url} target="_blank" rel="noopener noreferrer" className="text-blue-400 hover:text-blue-300 text-xs inline-flex items-center gap-1">
                            <i className="fas fa-external-link-alt text-[10px]" />
                            Ver anuncio
                          </a>
                        ) : (
                          <span className="text-gray-600 text-xs">Sin anuncio</span>
                        )}
                      </td>
                      <td className="px-4 py-3 text-right">
                        <ActionMenu actions={getRowActions(s)} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            {hasMore && (
              <div className="p-4 text-center border-t border-[#2a2a3e]">
                <button onClick={() => { const nextPage = page + 1; setPage(nextPage); fetchData(nextPage, true); }} disabled={loading}
                  className="px-6 py-2 bg-[#2a2a3e] hover:bg-[#3d3d5c] text-white rounded-lg text-sm font-medium transition-colors disabled:opacity-50">
                  {loading ? <i className="fas fa-circle-notch fa-spin mr-2" /> : <i className="fas fa-chevron-down mr-2" />}
                  Cargar más
                </button>
              </div>
            )}
          </>
        )}
      </div>

      {/* Modal: Detalle */}
      {detalleModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setDetalleModal(null)}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto" onClick={(e) => e.stopPropagation()}>
            <div className="flex items-center justify-between p-6 border-b border-[#2a2a3e]">
              <h3 className="text-lg font-semibold text-white">
                <i className="fas fa-store mr-2"></i>
                {detalleModal.negocio.nombre}
              </h3>
              <button onClick={() => setDetalleModal(null)} className="text-gray-400 hover:text-white transition-colors">
                <i className="fas fa-times"></i>
              </button>
            </div>

            <div className="p-6 space-y-6">
              {detalleLoading ? (
                <div className="text-center py-8"><i className="fas fa-circle-notch fa-spin text-2xl text-gray-400" /></div>
              ) : (
                <>
                  <div className="bg-[#252538] rounded-lg p-4">
                    <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Negocio</h4>
                    <div className="flex items-center gap-3">
                      <div className="w-12 h-12 rounded-full bg-[#2a2a3e] flex items-center justify-center">
                        <i className="fas fa-store text-gray-400" />
                      </div>
                      <div>
                        <div className="text-white font-medium">{detalleModal.negocio.nombre}</div>
                        <div className="text-sm text-gray-500">{detalleModal.negocio.email}</div>
                        {detalleModal.negocio.telefono && <div className="text-sm text-gray-500">{detalleModal.negocio.telefono}</div>}
                      </div>
                    </div>
                  </div>

                  <div className="bg-[#252538] rounded-lg p-4">
                    <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Plan</h4>
                    <div className="flex items-center gap-3">
                      <div className="w-10 h-10 rounded-lg bg-amber-500/20 flex items-center justify-center">
                        <i className="fas fa-crown text-amber-400" />
                      </div>
                      <div>
                        <div className="text-white font-medium">{detalleModal.plan.nombre}</div>
                        <div className="text-sm text-gray-500">{detalleModal.plan.duracion_dias} días · {formatMoney(detalleModal.plan.precio)} {detalleModal.suscripcion.moneda}</div>
                        {detalleModal.plan.destacada === 1 && <span className="text-xs text-purple-400">Destacado</span>}
                      </div>
                    </div>
                  </div>

                  <div className="bg-[#252538] rounded-lg p-4">
                    <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Estado</h4>
                    <div className="space-y-2">
                      <div className="flex items-center gap-2">
                        {getEstadoBadge(detalleModal.suscripcion.estado_calculado)}
                        {getEstadoPagoBadge(detalleModal.suscripcion.estado_pago)}
                      </div>
                      <div className="grid grid-cols-2 gap-2 text-sm">
                        <div className="text-gray-500">Solicitado: <span className="text-gray-300">{formatDate(detalleModal.suscripcion.fecha_solicitud)}</span></div>
                        <div className="text-gray-500">Aprobado: <span className="text-gray-300">{formatDate(detalleModal.suscripcion.fecha_aprobacion)}</span></div>
                        <div className="text-gray-500">Vence: <span className="text-gray-300">{formatDate(detalleModal.suscripcion.fecha_fin)}</span></div>
                        <div className="text-gray-500">Días restantes: <span className="text-amber-400 font-medium">{detalleModal.suscripcion.dias_restantes}</span></div>
                        {detalleModal.suscripcion.aprobado_por_nombre && (
                          <div className="text-gray-500">Aprobado por: <span className="text-gray-300">{detalleModal.suscripcion.aprobado_por_nombre}</span></div>
                        )}
                        {detalleModal.suscripcion.rechazado_por_nombre && (
                          <div className="text-gray-500">Rechazado por: <span className="text-gray-300">{detalleModal.suscripcion.rechazado_por_nombre}</span></div>
                        )}
                      </div>
                      {detalleModal.suscripcion.motivo_rechazo && (
                        <div className="mt-2 bg-rose-900/20 border border-rose-800/40 rounded-lg p-3">
                          <div className="text-xs text-rose-300 font-semibold mb-1">Motivo del rechazo</div>
                          <div className="text-sm text-rose-200">{detalleModal.suscripcion.motivo_rechazo}</div>
                        </div>
                      )}
                    </div>
                  </div>

                  <div className="bg-[#252538] rounded-lg p-4">
                    <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Pago</h4>
                    <div className="text-sm">
                      <div className="text-white font-medium">{formatMoney(detalleModal.pago?.monto ?? detalleModal.suscripcion.precio_pagado)} {detalleModal.pago?.moneda || detalleModal.suscripcion.moneda}</div>
                      <div className="mt-1">{getEstadoPagoBadge(detalleModal.pago?.estado_pago ?? detalleModal.suscripcion.estado_pago)}</div>
                      {detalleModal.suscripcion.comprobante_pago && (
                        <div className="mt-3 max-w-[240px]">
                          <ComprobanteThumb url={detalleModal.suscripcion.comprobante_pago} scope="admin" variant="preview" group="susc-negocio-detalle" />
                        </div>
                      )}
                    </div>
                  </div>

                  <div className="bg-[#252538] rounded-lg p-4">
                    <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Anuncio</h4>
                    {detalleModal.anuncio ? (
                      <div className="text-sm">
                        <div className="text-white font-medium">{detalleModal.anuncio.nombre_negocio || 'Anuncio'}</div>
                        <div className="text-gray-500 text-xs mt-0.5">Estado: <span className="text-gray-300">{detalleModal.anuncio.estado || '—'}</span></div>
                        {detalleModal.anuncio.url && (
                          <a href={detalleModal.anuncio.url} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-blue-400 hover:text-blue-300 text-xs mt-2">
                            <i className="fas fa-external-link-alt text-[10px]" /> Ver en el directorio
                          </a>
                        )}
                      </div>
                    ) : (
                      <div className="text-sm text-gray-500">
                        <i className="fas fa-info-circle mr-1"></i>El negocio aún no ha creado su anuncio
                      </div>
                    )}
                  </div>

                  {detalleModal.historial && detalleModal.historial.length > 1 && (
                    <div className="bg-[#252538] rounded-lg p-4">
                      <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Historial de suscripciones</h4>
                      <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                          <thead>
                            <tr className="border-b border-[#2a2a3e] text-xs text-gray-500 uppercase">
                              <th className="py-2 pr-3 text-left">Plan</th>
                              <th className="py-2 pr-3 text-left">Estado</th>
                              <th className="py-2 pr-3 text-left">Solicitado</th>
                              <th className="py-2 pr-3 text-left">Aprobado</th>
                              <th className="py-2 text-right">Vence</th>
                            </tr>
                          </thead>
                          <tbody>
                            {detalleModal.historial.map((h) => (
                              <tr key={h.suscripcion_id} className="border-b border-[#2a2a3e]/50 last:border-0">
                                <td className="py-2 pr-3 text-gray-200">{h.plan_nombre || '—'}</td>
                                <td className="py-2 pr-3">
                                  <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium border ${
                                    h.estado === 'aprobado' ? 'bg-emerald-900/40 text-emerald-400 border-emerald-800/50'
                                    : h.estado === 'rechazado' ? 'bg-rose-900/40 text-rose-300 border-rose-800/50'
                                    : 'bg-yellow-900/40 text-yellow-400 border-yellow-800/50'
                                  }`}>
                                    {h.estado === 'aprobado' ? 'Aprobado' : h.estado === 'rechazado' ? 'Rechazado' : 'Pendiente'}
                                  </span>
                                </td>
                                <td className="py-2 pr-3 text-gray-400">{formatDate(h.fecha_solicitud)}</td>
                                <td className="py-2 pr-3 text-gray-400">{formatDate(h.fecha_aprobacion)}</td>
                                <td className="py-2 text-right text-gray-400">{formatDate(h.fecha_fin)}</td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      </div>
                    </div>
                  )}

                  {detalleModal.suscripcion.notas_admin && (
                    <div className="bg-[#252538] rounded-lg p-4">
                      <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Notas Admin</h4>
                      <pre className="text-sm text-gray-300 whitespace-pre-wrap font-sans">{detalleModal.suscripcion.notas_admin}</pre>
                    </div>
                  )}
                </>
              )}
            </div>
          </div>
        </div>
      )}

      {/* Modal: Rechazar */}
      {rechazarModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setRechazarModal(null)}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-md" onClick={(e) => e.stopPropagation()}>
            <div className="flex items-center justify-between p-6 border-b border-[#2a2a3e]">
              <h3 className="text-lg font-semibold text-white"><i className="fas fa-times-circle mr-2 text-rose-400"></i>Rechazar Plan</h3>
              <button onClick={() => setRechazarModal(null)} className="text-gray-400 hover:text-white transition-colors"><i className="fas fa-times"></i></button>
            </div>
            <div className="p-6 space-y-4">
              <p className="text-sm text-gray-400">{rechazarModal.negocio.nombre} - {rechazarModal.plan.nombre}</p>
              <div>
                <label className="block text-sm text-gray-400 mb-1">Motivo del rechazo <span className="text-rose-400">*</span></label>
                <textarea value={motivoRechazo} onChange={(e) => setMotivoRechazo(e.target.value)} rows={3}
                  className="w-full bg-[#252538] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-blue-500 resize-none"
                  placeholder="Ej: Comprobante ilegible, pago no verificado, datos incorrectos..." />
              </div>
              <div className="flex justify-end gap-3 pt-2">
                <button onClick={() => setRechazarModal(null)} className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">Cancelar</button>
                <button onClick={handleRechazar} disabled={actionLoading !== null || !motivoRechazo.trim()}
                  className="px-4 py-2 bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white rounded-lg text-sm font-medium flex items-center gap-2 transition-colors">
                  {actionLoading !== null && <i className="fas fa-spinner fa-spin"></i>} Rechazar
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Modal: Aprobar */}
      {aprobarModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setAprobarModal(null)}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-md" onClick={(e) => e.stopPropagation()}>
            <div className="p-6">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-10 h-10 rounded-full bg-emerald-500/20 flex items-center justify-center flex-shrink-0">
                  <i className="fas fa-check text-emerald-400 text-lg"></i>
                </div>
                <div>
                  <h3 className="text-white font-semibold text-sm">¿Aprobar plan?</h3>
                  <p className="text-gray-400 text-sm leading-relaxed mt-0.5">
                    Negocio: <strong className="text-white">{aprobarModal.negocio.nombre}</strong>
                    <span className="mx-1">·</span>
                    Plan: <strong className="text-white">{aprobarModal.plan.nombre}</strong>
                  </p>
                </div>
              </div>

              <div className="mb-4">
                <label className="block text-sm text-gray-400 mb-2">Comprobante subido por el negocio</label>
                {aprobarModal.suscripcion.comprobante_pago ? (
                  <div className="max-w-[240px]">
                    <ComprobanteThumb url={aprobarModal.suscripcion.comprobante_pago} scope="admin" variant="preview" group="susc-negocio-comprobante" />
                  </div>
                ) : (
                  <div className="bg-[#252538] rounded-lg p-4 text-center text-sm text-gray-500">
                    <i className="fas fa-file-circle-xmark mr-2"></i>Sin comprobante
                  </div>
                )}
              </div>

              <p className="text-xs text-gray-500 mb-4">
                Al aprobar, la suscripción quedará activa por {aprobarModal.plan.duracion_dias} días y el negocio podrá crear su anuncio.
              </p>

              <div className="flex gap-3">
                <button onClick={() => setAprobarModal(null)}
                  className="flex-1 px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">
                  Cancelar
                </button>
                <button onClick={() => handleAprobar(aprobarModal.suscripcion_id)} disabled={actionLoading !== null}
                  className="flex-1 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white rounded-lg text-sm font-medium transition-colors flex items-center justify-center gap-2">
                  {actionLoading !== null && <i className="fas fa-spinner fa-spin"></i>}
                  Aprobar
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Modal: Eliminar negocio */}
      {eliminarModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => { if (!eliminarLoading) setEliminarModal(null); }}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-md" onClick={(e) => e.stopPropagation()}>
            <div className="p-6">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-10 h-10 rounded-full bg-rose-500/20 flex items-center justify-center flex-shrink-0">
                  <i className="fas fa-trash text-rose-400 text-lg"></i>
                </div>
                <div>
                  <h3 className="text-white font-semibold text-sm">¿Eliminar negocio definitivamente?</h3>
                  <p className="text-gray-400 text-sm leading-relaxed mt-0.5">
                    Negocio: <strong className="text-white">{eliminarModal.negocio.nombre || '—'}</strong>
                    <span className="mx-1">·</span>
                    Plan: <strong className="text-white">{eliminarModal.plan.nombre || '—'}</strong>
                  </p>
                </div>
              </div>

              <div className="bg-rose-500/10 border border-rose-500/20 rounded-lg px-4 py-3 text-rose-300 text-sm mb-4">
                <i className="fas fa-exclamation-triangle mr-2"></i>
                Se eliminará la cuenta de acceso, suscripciones, pagos, anuncios, fotos, comprobantes y logo. Esta acción no se puede deshacer.
              </div>

              <div className="flex gap-3">
                <button onClick={() => setEliminarModal(null)} disabled={eliminarLoading}
                  className="flex-1 px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors disabled:opacity-50">
                  Cancelar
                </button>
                <button onClick={handleEliminarNegocio} disabled={eliminarLoading}
                  className="flex-1 px-4 py-2 bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white rounded-lg text-sm font-medium transition-colors flex items-center justify-center gap-2">
                  {eliminarLoading && <i className="fas fa-spinner fa-spin"></i>}
                  Eliminar
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
