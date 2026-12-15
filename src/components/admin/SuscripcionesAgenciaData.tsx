import { useState, useEffect, useCallback } from 'react';
import { esAdminOSuperior } from '../../lib/adminRole';
import ComprobanteThumb from '../ui/ComprobanteThumb';
import { Skeleton } from '../ui/Skeleton';
import ActionMenu from '../ui/ActionMenu';
import type { ActionItem } from '../ui/ActionMenu';
import SearchFilters from './SearchFilters';
import StatCard from '../ui/StatCard';

interface Suscripcion {
  suscripcion_id: number;
  sin_plan: boolean;
  agencia_id: number;
  agencia_nombre: string;
  agencia_email: string;
  agencia_telefono: string | null;
  agencia_activa: number;
  foto_principal: string | null;
  plan_id: number;
  plan_nombre: string;
  plan_slug: string;
  plan_tipo: string;
  duracion_dias: number;
  plan_precio: string;
  plan_badge: string | null;
  color_badge: string;
  uso_unico: number;
  permite_vip: number;
  permite_destacado: number;
  fecha_inicio: string | null;
  fecha_aprobacion: string | null;
  fecha_fin: string | null;
  fecha_pausa: string | null;
  fecha_reactivacion: string | null;
  fecha_rechazo: string | null;
  estado: string;
  precio_pagado: string;
  moneda: string;
  dias_pausados: number;
  contador_pausas: number;
  max_pausas_permitidas: number;
  comprobante_pago: string | null;
  notas_admin: string | null;
  aprobado_por: number | null;
  rechazado_por: number | null;
  aprobado_por_nombre: string | null;
  rechazado_por_nombre: string | null;
  creado_en: string;
  estado_calculado: string;
  dias_restantes_calculados: number | null;
}

interface Stats {
  total: number;
  pendientes: number;
  activas: number;
  pausadas: number;
  expiradas: number;
  rechazadas: number;
  canceladas: number;
  vencen_hoy: number;
}

interface HistorialPausa {
  id: number;
  accion: string;
  fecha_accion: string;
  dias_acumulados_pausa: number;
  notas: string | null;
  realizado_por_nombre: string | null;
}

interface ExtraInfo {
  suscripcion_id: number;
  plan_nombre: string;
  plan_slug: string;
  extra_tipo: string;
  plan_badge: string | null;
  color_badge: string;
  fecha_inicio: string | null;
  fecha_fin: string | null;
  precio_pagado: string;
  moneda: string;
  estado: string;
  estado_calculado: string;
}

interface SuscripcionDetalle extends Suscripcion {
  historial_pausas: HistorialPausa[];
  dias_activo: number | null;
  dias_restantes: number | null;
  extras: ExtraInfo[];
}

interface Pagination {
  page: number;
  limit: number;
  total: number;
  pages: number;
  hasMore: boolean;
}

const API_BASE = '/api/admin/suscripciones-agencia.php';

function getAdminToken(): string {
  return localStorage.getItem('admin_token') || '';
}

function formatDate(date: string | null): string {
  if (!date) return '-';
  const d = date.includes(' ') ? date.split(' ')[0] : date;
  return new Date(d + 'T12:00:00').toLocaleDateString('es-CL');
}

function formatMoney(amount: string | number | null | undefined): string {
  if (amount == null) return '$0';
  const num = typeof amount === 'string' ? parseFloat(amount) : amount;
  if (isNaN(num)) return '$0';
  return '$' + num.toLocaleString('es-CL');
}

const statConfig = [
  { key: 'total' as keyof Stats, icon: 'fa-layer-group', label: 'Total', color: '#3b82f6', bgColor: '#1e3a5f' },
  { key: 'pendientes' as keyof Stats, icon: 'fa-clock', label: 'Pendientes', color: '#f59e0b', bgColor: '#3d3d1a' },
  { key: 'activas' as keyof Stats, icon: 'fa-check-circle', label: 'Activas', color: '#10b981', bgColor: '#1a3d2e' },
  { key: 'vencen_hoy' as keyof Stats, icon: 'fa-hourglass-half', label: 'Vencen hoy', color: '#f97316', bgColor: '#3d2f1a' },
  { key: 'expiradas' as keyof Stats, icon: 'fa-times-circle', label: 'Expiradas', color: '#ef4444', bgColor: '#3d1a1a' },
];

export default function SuscripcionesAgenciaData() {
  const [suscripciones, setSuscripciones] = useState<Suscripcion[]>([]);
  const [stats, setStats] = useState<Stats | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');
  const [filterEstado, setFilterEstado] = useState('todos');
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(false);
  const [actionLoading, setActionLoading] = useState<number | null>(null);

  // Leer parámetros de la URL al montar
  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    const estadoParam = params.get('estado');
    if (estadoParam) {
      const estadoMapUrl: Record<string, string> = {
        pendiente: 'pendientes',
        activa: 'activas',
        pausada: 'pausadas',
        expirada: 'expiradas',
        rechazada: 'rechazadas',
        cancelada: 'canceladas',
      };
      if (estadoMapUrl[estadoParam]) {
        setFilterEstado(estadoMapUrl[estadoParam]);
      }
    }
  }, []);
  
  const [detalleModal, setDetalleModal] = useState<SuscripcionDetalle | null>(null);
  const [detalleLoading, setDetalleLoading] = useState(false);
  const [rechazarModal, setRechazarModal] = useState<Suscripcion | null>(null);
  const [motivoRechazo, setMotivoRechazo] = useState('');
  const [aprobarModal, setAprobarModal] = useState<Suscripcion | null>(null);
  const [renovarModal, setRenovarModal] = useState<Suscripcion | null>(null);
  const [renovarDias, setRenovarDias] = useState('30');
  const [renovarPermanente, setRenovarPermanente] = useState(false);


  const transformData = (items: any[]): Suscripcion[] => {
    return items.map((s: any) => ({
      suscripcion_id: s.suscripcion_id ?? 0,
      sin_plan: s.sin_plan === true,
      agencia_id: s.agencia?.id ?? 0,
      agencia_nombre: s.agencia?.nombre ?? '',
      agencia_email: s.agencia?.email ?? '',
      agencia_telefono: s.agencia?.telefono ?? null,
      agencia_activa: s.agencia?.activa ?? 1,
      foto_principal: s.agencia?.logo_url ?? null,
      plan_id: s.plan?.id ?? 0,
      plan_nombre: s.plan?.nombre ?? '',
      plan_slug: s.plan?.slug ?? '',
      plan_tipo: s.plan?.tipo ?? 'agencia',
      duracion_dias: s.plan?.duracion_dias ?? 0,
      plan_precio: s.plan?.precio ?? 0,
      plan_badge: s.plan?.badge ?? null,
      color_badge: s.plan?.color ?? '#6b7280',
      uso_unico: 0,
      permite_vip: s.plan?.permite_vip ? 1 : 0,
      permite_destacado: s.plan?.permite_destacado ? 1 : 0,
      fecha_inicio: s.suscripcion?.fecha_inicio ?? null,
      fecha_aprobacion: s.suscripcion?.fecha_aprobacion ?? null,
      fecha_fin: s.suscripcion?.fecha_fin ?? null,
      fecha_pausa: null,
      fecha_reactivacion: null,
      fecha_rechazo: s.suscripcion?.fecha_rechazo ?? null,
      estado: s.suscripcion?.estado_raw ?? '',
      precio_pagado: s.suscripcion?.precio_pagado ?? 0,
      moneda: s.suscripcion?.moneda ?? 'CLP',
      dias_pausados: 0,
      contador_pausas: s.suscripcion?.contador_pausas ?? 0,
      max_pausas_permitidas: 0,
      comprobante_pago: s.suscripcion?.comprobante_pago ?? null,
      notas_admin: s.suscripcion?.notas_admin ?? null,
      aprobado_por: null,
      rechazado_por: null,
      aprobado_por_nombre: s.suscripcion?.aprobado_por ?? null,
      rechazado_por_nombre: s.suscripcion?.rechazado_por ?? null,
      creado_en: s.suscripcion?.creado_en ?? '',
      estado_calculado: s.suscripcion?.estado ?? '',
      dias_restantes_calculados: s.suscripcion?.dias_restantes ?? null,
    }));
  };

  const fetchData = useCallback(async (pageNum: number, append: boolean) => {
    setLoading(true);
    setError('');
    try {
      const params = new URLSearchParams({
        page: String(pageNum),
        limit: '20',
        estado: filterEstado,
        search: search,
      });
      const res = await fetch(`${API_BASE}?${params.toString()}`, {
        headers: { Authorization: `Bearer ${getAdminToken()}` },
      });
      const data = await res.json();
      if (data.success) {
        const flat = transformData(data.suscripciones ?? []);
        if (append) {
          setSuscripciones(prev => [...prev, ...flat]);
        } else {
          setSuscripciones(flat);
        }
        const c = data.counts ?? {};
        setStats({
          total: c.todos ?? 0,
          pendientes: c.pendientes ?? 0,
          activas: c.activas ?? 0,
          pausadas: c.pausadas ?? 0,
          expiradas: c.expiradas ?? 0,
          rechazadas: c.rechazadas ?? 0,
          canceladas: c.canceladas ?? 0,
          vencen_hoy: c.vencen_hoy ?? 0,
        });
        setHasMore(data.pagination?.hasMore ?? data.pagination?.page < data.pagination?.total_pages);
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
        const base = transformData([data.suscripcion])[0];
        setDetalleModal({
          ...base,
          historial_pausas: [],
          dias_activo: data.suscripcion.dias_activo ?? 0,
          dias_restantes: data.suscripcion.suscripcion?.dias_restantes ?? null,
          extras: [],
        });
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
      const res = await fetch('/api/admin/agencia-plan-aprobar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${getAdminToken()}` },
        body: JSON.stringify({ id, aprobar: true }),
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
    setActionLoading(rechazarModal.suscripcion_id);
    try {
      const res = await fetch('/api/admin/agencia-plan-aprobar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${getAdminToken()}` },
        body: JSON.stringify({ id: rechazarModal.suscripcion_id, aprobar: false, motivo: motivoRechazo }),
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

  const handleRenovar = async () => {
    if (!renovarModal) return;
    const dias = parseInt(renovarDias, 10);
    if (!renovarPermanente && (!dias || dias < 1)) {
      setError('Indica una cantidad de días válida');
      return;
    }
    setActionLoading(renovarModal.suscripcion_id);
    try {
      const res = await fetch('/api/admin/agencia-suscripcion-renovar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${getAdminToken()}` },
        body: JSON.stringify({
          suscripcion_id: renovarModal.suscripcion_id,
          dias: renovarPermanente ? 0 : dias,
          permanente: renovarPermanente,
        }),
      });
      const data = await res.json();
      if (data.success) {
        setRenovarModal(null);
        setRenovarDias('30');
        setRenovarPermanente(false);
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

  const getEstadoBadge = (estado: string) => {
    const styles: Record<string, string> = {
      pendiente_aprobacion: 'bg-yellow-900/40 text-yellow-400 border-yellow-800/50',
      activa: 'bg-emerald-900/40 text-emerald-400 border-emerald-800/50',
      pausada: 'bg-orange-900/40 text-orange-400 border-orange-800/50',
      expirada: 'bg-red-900/40 text-red-400 border-red-800/50',
      cancelada: 'bg-amber-900/40 text-amber-400 border-amber-800/50',
      rechazada: 'bg-rose-900/60 text-rose-300 border-rose-600/60 font-semibold',
      sin_plan: 'bg-gray-900/40 text-gray-500 border-gray-700/50',
    };
    const textos: Record<string, string> = {
      pendiente_aprobacion: 'Pendiente', activa: 'Activo', pausada: 'Pausado',
      expirada: 'Expirado', cancelada: 'Cancelado', rechazada: 'Rechazado',
      sin_plan: 'Sin plan',
    };
    return (
      <span className={`px-2 py-0.5 rounded-full text-xs font-medium border ${styles[estado] || styles.expirada}`}>
        {textos[estado] || estado}
      </span>
    );
  };

  const getEstadoIcon = (estado: string) => {
    const icons: Record<string, string> = {
      pendiente_aprobacion: 'fa-clock', activa: 'fa-check-circle', pausada: 'fa-pause-circle',
      expirada: 'fa-times-circle', cancelada: 'fa-ban', rechazada: 'fa-times-circle',
      sin_plan: 'fa-question-circle',
    };
    return icons[estado] || 'fa-question-circle';
  };

  if (error) {
    return (
      <div className="bg-red-500/10 border border-red-500/20 rounded-xl p-6 text-red-400">
        <i className="fas fa-exclamation-circle mr-2"></i>{error}
      </div>
    );
  }

  const isAdminOsuperior = esAdminOSuperior();

  const getRowActions = (s: Suscripcion): ActionItem[] => {
    const acts: ActionItem[] = [];
    if (!s.sin_plan) {
      acts.push({ label: 'Ver detalle', icon: 'fa-eye', onClick: () => fetchDetalle(s.suscripcion_id) });
    }
    if (isAdminOsuperior && s.estado_calculado === 'pendiente_aprobacion') {
      acts.push({ label: 'Aprobar', icon: 'fa-check', onClick: () => setAprobarModal(s), disabled: actionLoading === s.suscripcion_id });
      acts.push({ label: 'Rechazar', icon: 'fa-times', danger: true, onClick: () => { setRechazarModal(s); setMotivoRechazo(''); }, disabled: actionLoading === s.suscripcion_id });
    }
    if (isAdminOsuperior && !s.sin_plan) {
      acts.push({
        label: 'Renovar / Extender',
        icon: 'fa-calendar-plus',
        onClick: () => { setRenovarModal(s); setRenovarDias('30'); setRenovarPermanente(false); },
        disabled: actionLoading === s.suscripcion_id,
      });
    }
    return acts;
  };

  return (
      <div className="space-y-6">
        <div>
          <h1 className="text-2xl md:text-3xl font-extrabold bg-gradient-to-r from-amber-300 to-amber-500 bg-clip-text text-transparent mb-2">Gestión de Suscripciones de Agencia</h1>
          <p className="text-gray-400 mb-8">Administra las suscripciones de agencias: aprueba o rechaza planes y pagos</p>
        </div>

        <div className="grid grid-cols-2 md:grid-cols-5 gap-4 mb-8">
          {statConfig.map((stat) => (
            <StatCard key={stat.key} icon={stat.icon} value={stats?.[stat.key] ?? 0} label={stat.label} color={stat.color} loading={loading} />
          ))}
        </div>

        <SearchFilters
          search={search}
          onSearch={setSearch}
          placeholder="Buscar agencia, email o plan..."
          filters={[
            { key: 'todos', label: 'Todos' },
            { key: 'pendientes', label: 'Pendientes' },
            { key: 'activas', label: 'Activas' },
            { key: 'pausadas', label: 'Pausadas' },
            { key: 'vencen_hoy', label: 'Vencen hoy' },
            { key: 'expiradas', label: 'Expiradas' },
            { key: 'rechazadas', label: 'Rechazadas' },
            { key: 'canceladas', label: 'Canceladas' },
          ]}
          activeFilter={filterEstado}
          onFilterChange={setFilterEstado}
        />
        {/* Table */}
        <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl overflow-hidden">
          {loading ? (
            <div className="overflow-x-auto">
              <table className="w-full" style={{ minWidth: 1100 }}>
                <thead>
                  <tr className="border-b border-[#2a2a3e] text-left text-xs text-gray-400 uppercase">
                    <th className="px-4 py-3">Agencia</th>
                    <th className="px-4 py-3">Plan</th>
                      <th className="px-4 py-3">Estado</th>
                      <th className="px-4 py-3">Pago</th>
                      <th className="px-4 py-3">Comprobante</th>
                      <th className="px-4 py-3">Vence</th>
                      <th className="px-4 py-3 text-right">Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  {[...Array(5)].map((_, i) => (
                    <tr key={i} className="border-b border-[#2a2a3e]">

                      <td className="px-4 py-3">
                        <div className="flex items-center gap-3">
                          <Skeleton width={40} height={40} circle />
                          <div className="flex-1">
                            <Skeleton width={150} height={20} className="mb-2" />
                            <Skeleton width={100} height={14} />
                          </div>
                        </div>
                      </td>
                      <td className="px-4 py-3"><Skeleton width={120} height={20} /></td>
                      <td className="px-4 py-3"><Skeleton width={80} height={20} /></td>
                      <td className="px-4 py-3"><Skeleton width={100} height={20} /></td>
                      <td className="px-4 py-3"><Skeleton width={80} height={20} /></td>
                      <td className="px-4 py-3"><Skeleton width={60} height={32} /></td>
                      <td className="px-4 py-3"></td>
                       </tr>
                     ))}
                   </tbody>
                 </table>
            </div>
          ) : suscripciones.length === 0 ? (
            <div className="p-12 text-center">
              <i className="fas fa-credit-card text-4xl text-gray-600 mb-4"></i>
              <p className="text-gray-400 mb-4">No hay suscripciones</p>
            </div>
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full" style={{ minWidth: 1100 }}>
                  <thead>
                    <tr className="border-b border-[#2a2a3e] text-left text-xs text-gray-400 uppercase">
                      <th className="px-4 py-3">Agencia</th>
                      <th className="px-4 py-3">Plan</th>
                      <th className="px-4 py-3">Estado</th>

                      <th className="px-4 py-3">Pago</th>
                      <th className="px-4 py-3">Comprobante</th>
                      <th className="px-4 py-3">Vence</th>
                      <th className="px-4 py-3 text-right">Acciones</th>
                    </tr>
                  </thead>
                    <tbody>
                      {suscripciones.map((s) => (
                          <tr key={s.suscripcion_id ? `s${s.suscripcion_id}` : `np${s.agencia_id}`} className="border-b border-[#2a2a3e] last:border-0 hover:bg-[#252538] transition-colors">

                         <td className="px-4 py-3 whitespace-nowrap">
                          <div className="flex items-center gap-3">
                            <div className="w-9 h-9 rounded-full bg-[#2a2a3e] flex items-center justify-center text-gray-400 overflow-hidden flex-shrink-0">
                              {s.foto_principal ? (
                                <img src={s.foto_principal} alt="" className="w-full h-full object-cover" />
                              ) : (
                                <i className="fas fa-user text-xs" />
                              )}
                            </div>
                            <div>
                              <div className="text-white font-medium text-sm">{s.agencia_nombre}</div>
                              <div className="text-gray-500 text-xs">{s.agencia_email}</div>
                              {s.agencia_activa === 0 && (
                                <span className="inline-block mt-0.5 px-1.5 py-0.5 bg-red-900/40 text-red-400 text-[10px] rounded">Inactiva</span>
                              )}
                            </div>
                          </div>
                        </td>
                        <td className="px-4 py-3 whitespace-nowrap">
                          <div className="flex items-center gap-2">
                            <div className="w-7 h-7 rounded-md flex items-center justify-center text-white font-bold text-[10px] flex-shrink-0" style={{ backgroundColor: s.color_badge }}>
                              {s.plan_badge ? s.plan_badge.charAt(0) : 'P'}
                            </div>
                            <div>
                              <div className="text-white text-sm">{s.plan_nombre}</div>
                              <div className="text-gray-500 text-xs">{s.duracion_dias}d · {formatMoney(s.plan_precio)}</div>
                              {s.uso_unico === 1 && <span className="inline-block mt-0.5 px-1 py-0.5 bg-purple-900/40 text-purple-300 text-[9px] rounded">Único</span>}
                            </div>
                          </div>
                        </td>
                        <td className="px-4 py-3 whitespace-nowrap">
                          <div className="flex flex-col gap-1">
                            <div className="flex items-center gap-1.5">
                              <i className={`fas ${getEstadoIcon(s.estado_calculado)} text-[10px] ${s.estado_calculado === 'activa' ? 'text-emerald-400' : s.estado_calculado === 'pendiente_aprobacion' ? 'text-yellow-400' : s.estado_calculado === 'pausada' ? 'text-orange-400' : s.estado_calculado === 'rechazada' ? 'text-rose-400' : 'text-red-400'}`} />
                              {getEstadoBadge(s.estado_calculado)}
                            </div>
                            {s.dias_restantes_calculados !== null && s.estado_calculado === 'activa' && (
                              <span className="text-[11px] text-emerald-400 font-medium">{s.dias_restantes_calculados} días rest.</span>
                            )}

                          </div>
                        </td>

                        <td className="px-4 py-3 whitespace-nowrap">
                          <div className="text-sm text-white font-medium">{formatMoney(s.precio_pagado)}</div>
                          <div className="text-xs text-gray-500">{s.moneda}</div>
                        </td>
                        <td className="px-4 py-3 whitespace-nowrap">
                          {s.comprobante_pago ? (
                            <ComprobanteThumb url={s.comprobante_pago} scope="admin" group="susc-comprobante" />
                          ) : (
                            <span className="text-gray-600 text-xs">—</span>
                          )}
                        </td>
                        <td className="px-4 py-3 whitespace-nowrap">
                          {(() => {
                            const ven = s.fecha_fin ? new Date(s.fecha_fin + 'T12:00:00') : null;
                            const hoy = new Date();
                            hoy.setHours(12, 0, 0, 0);
                            const diff = ven ? Math.round((ven.getTime() - hoy.getTime()) / 86400000) : null;
                            const hoyClass = diff === 0 ? 'text-red-400 font-bold' : diff !== null && diff <= 7 ? 'text-amber-400 font-semibold' : 'text-white';
                            return (
                              <>
                                <div className={`text-sm ${hoyClass}`}>{formatDate(s.fecha_fin)}</div>
                                <div className="text-[11px] text-gray-500">Vence</div>
                              </>
                            );
                          })()}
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
                  <i className="fas fa-eye mr-2"></i>
                  {detalleModal.agencia_nombre}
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
                      <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Agencia</h4>
                      <div className="flex items-center gap-3">
                        <div className="w-12 h-12 rounded-full bg-[#2a2a3e] flex items-center justify-center overflow-hidden">
                          {detalleModal.foto_principal ? <img src={detalleModal.foto_principal} alt="" className="w-full h-full object-cover" /> : <i className="fas fa-user text-gray-400" />}
                        </div>
                        <div>
                          <div className="text-white font-medium">{detalleModal.agencia_nombre}</div>
                          <div className="text-sm text-gray-500">{detalleModal.agencia_email}</div>
                          {detalleModal.agencia_telefono && <div className="text-sm text-gray-500">{detalleModal.agencia_telefono}</div>}
                        </div>
                      </div>
                    </div>

                    <div className="bg-[#252538] rounded-lg p-4">
                      <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Plan</h4>
                      <div className="flex items-center gap-3">
                        <div className="w-10 h-10 rounded-lg flex items-center justify-center text-white font-bold" style={{ backgroundColor: detalleModal.color_badge }}>
                          {detalleModal.plan_badge?.charAt(0) || 'P'}
                        </div>
                        <div>
                          <div className="text-white font-medium">{detalleModal.plan_nombre}</div>
                          <div className="text-sm text-gray-500">{detalleModal.duracion_dias} días · {formatMoney(detalleModal.plan_precio)} {detalleModal.moneda}</div>
                          <div className="flex gap-2 mt-1">
                            {detalleModal.permite_vip === 1 && <span className="text-xs text-amber-400">VIP</span>}
                            {detalleModal.permite_destacado === 1 && <span className="text-xs text-purple-400">Destacado</span>}
                            {detalleModal.uso_unico === 1 && <span className="text-xs text-blue-400">Único uso</span>}
                          </div>
                        </div>
                      </div>
                    </div>

                    <div className="bg-[#252538] rounded-lg p-4">
                      <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Estado</h4>
                      <div className="space-y-2">
                        <div className="flex items-center gap-2">
                          {getEstadoBadge(detalleModal.estado_calculado)}
                        </div>
                        <div className="grid grid-cols-2 gap-2 text-sm">
                          <div className="text-gray-500">Creada: <span className="text-gray-300">{formatDate(detalleModal.creado_en)}</span></div>
                          <div className="text-gray-500">Aprobada: <span className="text-gray-300">{formatDate(detalleModal.fecha_aprobacion)}</span></div>
                          <div className="text-gray-500">Inicio: <span className="text-gray-300">{formatDate(detalleModal.fecha_inicio)}</span></div>
                          <div className="text-gray-500">Vence: <span className="text-gray-300">{formatDate(detalleModal.fecha_fin)}</span></div>
                          <div className="text-gray-500">Rechazo: <span className="text-rose-400">{formatDate(detalleModal.fecha_rechazo)}</span></div>
                        </div>
                        <div className="flex flex-wrap gap-4 mt-3 pt-3 border-t border-[#2a2a3e]">
                          <div className="flex items-center gap-2">
                            <i className="fas fa-calendar-alt text-emerald-400 text-xs" />
                            <span className="text-gray-500 text-xs">Días activo:</span>
                            <span className="text-emerald-400 font-medium text-sm">
                              {detalleModal.dias_activo ?? '-'}
                            </span>
                          </div>
                          <div className="flex items-center gap-2">
                            <i className="fas fa-hourglass-half text-amber-400 text-xs" />
                            <span className="text-gray-500 text-xs">Días restantes:</span>
                            <span className="text-amber-400 font-medium text-sm">
                              {detalleModal.dias_restantes !== null ? detalleModal.dias_restantes : '-'}
                            </span>
                          </div>
                          <div className="flex items-center gap-2">
                            <i className="fas fa-pause-circle text-orange-400 text-xs" />
                            <span className="text-gray-500 text-xs">Pausas:</span>
                            <span className="text-orange-400 font-medium text-sm">{detalleModal.contador_pausas}</span>
                          </div>
                        </div>
                      </div>
                    </div>

                    <div className="bg-[#252538] rounded-lg p-4">
                      <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Pago</h4>
                      <div className="text-sm">
                        <div className="text-white font-medium">{formatMoney(detalleModal.precio_pagado)} {detalleModal.moneda}</div>
                        {detalleModal.comprobante_pago && (
                          <div className="mt-2 max-w-[220px]">
                            <ComprobanteThumb url={detalleModal.comprobante_pago} scope="admin" variant="preview" />
                          </div>
                        )}
                      </div>
                    </div>

                    <div className="bg-[#252538] rounded-lg p-4">
                      <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Pausas</h4>
                      <div className="flex items-center gap-3 text-sm mb-3">
                        <div className="bg-[#1a1a2e] rounded-lg px-3 py-2">
                          <span className="text-white font-medium">{detalleModal.contador_pausas}</span>
                          <span className="text-gray-500"> / {detalleModal.max_pausas_permitidas}</span>
                          <span className="text-gray-500 text-xs ml-1">usadas</span>
                        </div>
                        {detalleModal.dias_pausados > 0 && (
                          <div className="bg-[#1a1a2e] rounded-lg px-3 py-2">
                            <span className="text-orange-400 font-medium">{detalleModal.dias_pausados}</span>
                            <span className="text-gray-500 text-xs ml-1">días pausados acumulados</span>
                          </div>
                        )}
                      </div>
                      {detalleModal.historial_pausas && detalleModal.historial_pausas.length > 0 && (
                        <div className="overflow-x-auto">
                          <table className="w-full text-sm">
                            <thead>
                              <tr className="border-b border-[#2a2a3e] text-xs text-gray-500 uppercase">
                                <th className="py-2 pr-3 text-left">Acción</th>
                                <th className="py-2 pr-3 text-left">Fecha</th>
                                <th className="py-2 pr-3 text-right">Días acum.</th>
                                <th className="py-2 text-right">Realizado por</th>
                              </tr>
                            </thead>
                            <tbody>
                              {detalleModal.historial_pausas.map((h) => (
                                <tr key={h.id} className="border-b border-[#2a2a3e]/50 last:border-0 hover:bg-[#1a1a2e]/50 transition-colors">
                                  <td className="py-2 pr-3">
                                    <div className="flex items-center gap-2">
                                      <i className={`fas ${h.accion === 'pausa' ? 'fa-pause text-orange-400' : 'fa-play text-green-400'} text-[10px]`} />
                                      <span className={`font-medium capitalize ${h.accion === 'pausa' ? 'text-orange-300' : 'text-green-300'}`}>
                                        {h.accion}
                                      </span>
                                    </div>
                                  </td>
                                  <td className="py-2 pr-3 text-gray-400">{formatDate(h.fecha_accion)}</td>
                                  <td className="py-2 pr-3 text-right text-gray-400">{h.dias_acumulados_pausa}</td>
                                  <td className="py-2 text-right text-gray-500">{h.realizado_por_nombre || 'Admin'}</td>
                                </tr>
                              ))}
                            </tbody>
                          </table>
                        </div>
                      )}
                    </div>

                    {detalleModal.extras && detalleModal.extras.length > 0 && (
                      <div className="bg-[#252538] rounded-lg p-4">
                        <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">
                          <i className="fas fa-star text-purple-400 mr-2" />
                          Planes Extra
                        </h4>
                        <div className="overflow-x-auto">
                          <table className="w-full text-sm">
                            <thead>
                              <tr className="border-b border-[#2a2a3e] text-xs text-gray-500 uppercase">
                                <th className="py-2 pr-3 text-left">Plan</th>
                                <th className="py-2 pr-3 text-left">Tipo</th>
                                <th className="py-2 pr-3 text-left">Estado</th>
                                <th className="py-2 pr-3 text-left">Inicio</th>
                                <th className="py-2 pr-3 text-left">Vence</th>
                                <th className="py-2 text-right">Pago</th>
                              </tr>
                            </thead>
                            <tbody>
                              {detalleModal.extras.map((ex) => (
                                <tr key={ex.suscripcion_id} className="border-b border-[#2a2a3e]/50 last:border-0 hover:bg-[#1a1a2e]/50 transition-colors">
                                  <td className="py-2 pr-3">
                                    <div className="flex items-center gap-2">
                                      <div className="w-6 h-6 rounded flex items-center justify-center text-white font-bold text-[9px] flex-shrink-0" style={{ backgroundColor: ex.color_badge }}>
                                        {ex.plan_badge?.charAt(0) || 'E'}
                                      </div>
                                      <span className="text-gray-200 font-medium">{ex.plan_nombre}</span>
                                    </div>
                                  </td>
                                  <td className="py-2 pr-3 text-gray-400 capitalize">{ex.extra_tipo || 'Extra'}</td>
                                  <td className="py-2 pr-3">
                                    <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium border ${
                                      ex.estado_calculado === 'activa' ? 'bg-emerald-900/40 text-emerald-400 border-emerald-800/50' :
                                      ex.estado_calculado === 'pendiente_aprobacion' ? 'bg-yellow-900/40 text-yellow-400 border-yellow-800/50' :
                                      ex.estado_calculado === 'pausada' ? 'bg-orange-900/40 text-orange-400 border-orange-800/50' :
                                      'bg-gray-900/40 text-gray-400 border-gray-700/50'
                                    }`}>
                                      {ex.estado_calculado === 'activa' ? 'Activo' :
                                       ex.estado_calculado === 'pendiente_aprobacion' ? 'Pendiente' :
                                       ex.estado_calculado === 'pausada' ? 'Pausado' : 'Finalizado'}
                                    </span>
                                  </td>
                                  <td className="py-2 pr-3 text-gray-400">{formatDate(ex.fecha_inicio)}</td>
                                  <td className="py-2 pr-3 text-gray-400">{formatDate(ex.fecha_fin)}</td>
                                  <td className="py-2 text-right">
                                    <div className="text-gray-300 font-medium">{formatMoney(ex.precio_pagado)}</div>
                                    <div className="text-gray-500 text-[10px]">{ex.moneda}</div>
                                  </td>
                                </tr>
                              ))}
                            </tbody>
                          </table>
                        </div>
                      </div>
                    )}

                    {detalleModal.notas_admin && (
                      <div className="bg-[#252538] rounded-lg p-4">
                        <h4 className="text-sm font-bold text-gray-400 uppercase mb-3">Notas Admin</h4>
                        <pre className="text-sm text-gray-300 whitespace-pre-wrap">{detalleModal.notas_admin}</pre>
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
                <h3 className="text-lg font-semibold text-white"><i className="fas fa-times-circle mr-2 text-rose-400"></i>Rechazar Suscripción</h3>
                <button onClick={() => setRechazarModal(null)} className="text-gray-400 hover:text-white transition-colors"><i className="fas fa-times"></i></button>
              </div>
              <div className="p-6 space-y-4">
                <p className="text-sm text-gray-400">{rechazarModal.agencia_nombre} - {rechazarModal.plan_nombre}</p>
                <div>
                  <label className="block text-sm text-gray-400 mb-1">Motivo del rechazo (opcional)</label>
                  <textarea value={motivoRechazo} onChange={(e) => setMotivoRechazo(e.target.value)} rows={3}
                    className="w-full bg-[#252538] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-blue-500 resize-none"
                    placeholder="Ej: Pago no verificado, datos incorrectos, etc." />
                </div>
                <div className="flex justify-end gap-3 pt-2">
                  <button onClick={() => setRechazarModal(null)} className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">Cancelar</button>
                  <button onClick={handleRechazar} disabled={actionLoading !== null}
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
                    <h3 className="text-white font-semibold text-sm">¿Aprobar suscripción?</h3>
                    <p className="text-gray-400 text-sm leading-relaxed mt-0.5">
                      Agencia: <strong className="text-white">{aprobarModal.agencia_nombre}</strong>
                      <span className="mx-1">·</span>
                      Plan: <strong className="text-white">{aprobarModal.plan_nombre}</strong>
                    </p>
                  </div>
                </div>

                <div className="mb-4">
                  <label className="block text-sm text-gray-400 mb-2">Comprobante subido por la agencia</label>
                  {aprobarModal.comprobante_pago ? (
                    <div className="max-w-[240px]">
                      <ComprobanteThumb url={aprobarModal.comprobante_pago} scope="admin" variant="preview" group="susc-agencia-comprobante" />
                    </div>
                  ) : (
                    <div className="bg-[#252538] rounded-lg p-4 text-center text-sm text-gray-500">
                      <i className="fas fa-file-circle-xmark mr-2"></i>Sin comprobante
                    </div>
                  )}
                </div>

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

        {/* Modal: Renovar / Extender */}
        {renovarModal && (
          <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setRenovarModal(null)}>
            <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-md" onClick={(e) => e.stopPropagation()}>
              <div className="flex items-center justify-between p-6 border-b border-[#2a2a3e]">
                <h3 className="text-lg font-semibold text-white"><i className="fas fa-calendar-plus mr-2 text-emerald-400"></i>Renovar / Extender Plan</h3>
                <button onClick={() => setRenovarModal(null)} className="text-gray-400 hover:text-white transition-colors"><i className="fas fa-times"></i></button>
              </div>
              <div className="p-6 space-y-4">
                <p className="text-sm text-gray-400">{renovarModal.agencia_nombre} - {renovarModal.plan_nombre}</p>
                <p className="text-xs text-gray-500">Vence actualmente: <span className="text-gray-300">{formatDate(renovarModal.fecha_fin)}</span></p>

                <div>
                  <label className="block text-sm text-gray-400 mb-1">Días a extender</label>
                  <input
                    type="number"
                    min={1}
                    max={3650}
                    value={renovarDias}
                    onChange={(e) => setRenovarDias(e.target.value)}
                    disabled={renovarPermanente}
                    className="w-full bg-[#252538] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-blue-500 disabled:opacity-50"
                  />
                  <div className="flex flex-wrap gap-2 mt-2">
                    {[7, 15, 30, 90].map((d) => (
                      <button
                        key={d}
                        type="button"
                        onClick={() => { setRenovarDias(String(d)); setRenovarPermanente(false); }}
                        className={`px-3 py-1 rounded-lg text-xs font-medium border transition-colors ${renovarDias === String(d) && !renovarPermanente ? 'bg-blue-500/20 border-blue-500/50 text-blue-300' : 'bg-[#2a2a3e] border-[#2a2a3e] text-gray-400 hover:text-white'}`}
                      >
                        +{d} días
                      </button>
                    ))}
                  </div>
                </div>

                <label className="flex items-center gap-2 text-sm text-gray-300 cursor-pointer select-none">
                  <input
                    type="checkbox"
                    checked={renovarPermanente}
                    onChange={(e) => setRenovarPermanente(e.target.checked)}
                    className="accent-emerald-500"
                  />
                  Permanente (no vence)
                </label>

                {renovarPermanente && (
                  <p className="text-xs text-amber-400/80 bg-amber-500/10 border border-amber-500/20 rounded-lg px-3 py-2">
                    La suscripción quedará activa sin fecha de vencimiento.
                  </p>
                )}

                <div className="flex justify-end gap-3 pt-2">
                  <button onClick={() => setRenovarModal(null)} className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">Cancelar</button>
                  <button
                    onClick={handleRenovar}
                    disabled={actionLoading !== null}
                    className="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white rounded-lg text-sm font-medium flex items-center gap-2 transition-colors"
                  >
                    {actionLoading !== null && <i className="fas fa-spinner fa-spin"></i>}
                    {renovarPermanente ? 'Marcar permanente' : 'Extender'}
                  </button>
                </div>
              </div>
            </div>
          </div>
        )}

      </div>
  );
}
