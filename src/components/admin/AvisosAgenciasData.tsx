import { useState, useEffect, useCallback, useRef } from 'react';
import { showToast } from '../ui/Toast';
import ActionMenu, { type ActionItem } from '../ui/ActionMenu';
import StatCard from '../ui/StatCard';
import SearchFilters from './SearchFilters';
import { Skeleton } from '../ui/Skeleton';
import ConfirmModal from '../ui/ConfirmModal';

function formatDate(dateStr: string): string {
  if (!dateStr) return '-';
  const date = new Date(dateStr);
  if (isNaN(date.getTime())) return '-';
  return date.toLocaleDateString('es-ES', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

interface Aviso {
  id: number;
  agencia_nombre: string;
  agencia_slug: string;
  agencia_logo_url: string | null;
  nombre_artistico: string;
  ciudad: string;
  edad?: number | null;
  precio?: number | null;
  estado: string;
  foto_principal: string | null;
  creado_en: string;
  motivo_rechazo?: string | null;
  aprobado_en?: string | null;
  agencia_cuenta_aprobada: boolean;
  eliminada?: boolean;
}

interface StatusData {
  success?: boolean;
  avisos_totales?: number;
  avisos_pendientes?: number;
  avisos_activos?: number;
  avisos_rechazados?: number;
  avisos_pausados?: number;
}

export default function AvisosAgenciasData() {
  const [avisos, setAvisos] = useState<Aviso[]>([]);
  const [status, setStatus] = useState<StatusData | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');
  const [filterEstado, setFilterEstado] = useState<'todos' | 'pendiente_aprobacion' | 'activo' | 'rechazada' | 'eliminada' | 'pausado'>('todos');
  const filterRef = useRef(filterEstado);
  const searchRef = useRef(search);

  useEffect(() => {
    filterRef.current = filterEstado;
    searchRef.current = search;
  }, [filterEstado, search]);

  // Modals
  const [approveId, setApproveId] = useState<number | null>(null);
  const [rejectId, setRejectId] = useState<number | null>(null);
  const [rejectMotivo, setRejectMotivo] = useState('');
  const [deleteConfirm, setDeleteConfirm] = useState<Aviso | null>(null);
  const [deleting, setDeleting] = useState(false);

  const authHeaders = useCallback((): Record<string, string> => {
    const token = localStorage.getItem('admin_token') || '';
    return { Authorization: `Bearer ${token}` };
  }, []);

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const [resStatus, resAvisos] = await Promise.all([
        fetch('/api/admin/counts.php', { headers: authHeaders() }),
        fetch(`/api/admin/avisos-agencias.php?estado=${filterEstado}&search=${search}`, {
          headers: authHeaders(),
        }),
      ]);

      if (resStatus.status === 401) {
        localStorage.removeItem('admin_token');
        localStorage.removeItem('admin_user');
        window.location.href = '/admin/login';
        return;
      }

      const statusJson = await resStatus.json();
      const avisosJson = await resAvisos.json();

      if (statusJson.success && statusJson.counts) {
        setStatus({
          avisos_totales: statusJson.counts.avisos_totales ?? 0,
          avisos_pendientes: statusJson.counts.avisos_pendientes ?? 0,
          avisos_activos: statusJson.counts.avisos_activos ?? 0,
          avisos_rechazados: statusJson.counts.avisos_rechazados ?? 0,
          avisos_pausados: statusJson.counts.avisos_pausados ?? 0,
        });
      }

      if (!avisosJson.success) {
        setError(avisosJson.error || 'No se pudieron cargar los avisos');
        return;
      }

      setAvisos((avisosJson.avisos || []).map((a: any) => ({
        id: Number(a.id),
        agencia_nombre: a.agencia_nombre || '',
        agencia_slug: a.agencia_slug || '',
        agencia_logo_url: a.agencia_logo_url || null,
        nombre_artistico: a.nombre_artistico || '',
        ciudad: a.agencia_ciudad || '',
        edad: a.edad != null ? Number(a.edad) : null,
        precio: a.precio != null ? Number(a.precio) : null,
        estado: a.estado || 'pendiente_aprobacion',
        foto_principal: a.foto_principal || null,
        creado_en: a.creado_en || '',
        motivo_rechazo: a.motivo_rechazo,
        aprobado_en: a.aprobado_en,
        agencia_cuenta_aprobada: a.agencia_cuenta_aprobada === 1,
        eliminada: a.eliminado ?? false,
      })));
    } catch (err) {
      setError('No se pudo conectar con el servidor');
    } finally {
      setLoading(false);
    }
  }, [filterEstado, search, authHeaders]);

  // Búsqueda por debounce: solo avisos, sin stats, sin overlay de pantalla
  const loadAvisosOnly = useCallback(async () => {
    setError('');
    try {
      const resAvisos = await fetch(`/api/admin/avisos-agencias.php?estado=${filterRef.current}&search=${searchRef.current}`, {
        headers: authHeaders(),
      });
      const avisosJson = await resAvisos.json();
      if (!avisosJson.success) {
        setError(avisosJson.error || 'No se pudieron cargar los avisos');
        return;
      }
      setAvisos((avisosJson.avisos || []).map((a: any) => ({
        id: Number(a.id),
        agencia_nombre: a.agencia_nombre || '',
        agencia_slug: a.agencia_slug || '',
        agencia_logo_url: a.agencia_logo_url || null,
        nombre_artistico: a.nombre_artistico || '',
        ciudad: a.agencia_ciudad || '',
        edad: a.edad != null ? Number(a.edad) : null,
        precio: a.precio != null ? Number(a.precio) : null,
        estado: a.estado || 'pendiente_aprobacion',
        foto_principal: a.foto_principal || null,
        creado_en: a.creado_en || '',
        motivo_rechazo: a.motivo_rechazo,
        aprobado_en: a.aprobado_en,
        agencia_cuenta_aprobada: a.agencia_cuenta_aprobada === 1,
        eliminada: a.eliminado ?? false,
      })));
    } catch (err) {
      setError('No se pudo conectar con el servidor');
    }
  }, [authHeaders]);

  // Cambio de estado/filtro: carga inmediata + stats
  useEffect(() => {
    filterRef.current = filterEstado;
    searchRef.current = search;
    load();
  }, [filterEstado]);

  // Debounce de búsqueda (no recarga stats, no desmonta vista)
  useEffect(() => {
    searchRef.current = search;
    const timer = setTimeout(() => {
      loadAvisosOnly();
    }, 400);
    return () => clearTimeout(timer);
  }, [search]);

  const pausarAviso = async (id: number) => {
    try {
      const res = await fetch('/api/admin/aviso-agencia-aprobar.php', {
        method: 'POST',
        headers: { ...authHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, accion: 'pausar' }),
      });
      const data = await res.json();
      if (!data.success) {
        showToast(data.error || 'No se pudo pausar el aviso', 'error');
        return;
      }
      showToast('Aviso pausado');
      load();
    } catch {
      showToast('Error de conexión', 'error');
    }
  };

  const reactivarAviso = async (id: number) => {
    try {
      const res = await fetch('/api/admin/aviso-agencia-aprobar.php', {
        method: 'POST',
        headers: { ...authHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, accion: 'aprobar' }),
      });
      const data = await res.json();
      if (!data.success) {
        showToast(data.error || 'No se pudo reactivar el aviso', 'error');
        return;
      }
      showToast('Aviso reactivado');
      load();
    } catch {
      showToast('Error de conexión', 'error');
    }
  };

  const verAviso = (id: number, agenciaSlug: string) => {
    window.open(`https://www.consexvip.cl/agencias/${agenciaSlug}/escort-${id}`, '_blank');
  };

  const handleDelete = async () => {
    if (!deleteConfirm) return;
    setDeleting(true);
    try {
      const res = await fetch('/api/admin/aviso-agencia-eliminar.php', {
        method: 'POST',
        headers: { ...authHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: deleteConfirm.id, permanente: deleteConfirm.eliminada }),
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al eliminar');
      showToast(deleteConfirm.eliminada ? 'Aviso eliminado definitivamente' : 'Aviso enviado a la papelera');
      setDeleteConfirm(null);
      load();
    } catch (err: any) {
      setError(err.message);
    } finally {
      setDeleting(false);
    }
  };

  const handleAprobar = async () => {
    if (!approveId) return;
    try {
      const res = await fetch('/api/admin/aviso-agencia-aprobar.php', {
        method: 'POST',
        headers: { ...authHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: approveId, accion: 'aprobar' }),
      });
      const data = await res.json();
      if (!data.success) {
        showToast(data.error || 'Error al aprobar', 'error');
        return;
      }
      showToast('Aviso aprobado correctamente');
      setApproveId(null);
      load();
    } catch {
      showToast('Error de conexión', 'error');
    }
  };

  const handleRechazar = async () => {
    if (!rejectId) return;
    try {
      const res = await fetch('/api/admin/aviso-agencia-aprobar.php', {
        method: 'POST',
        headers: { ...authHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: rejectId, accion: 'rechazar', motivo: rejectMotivo.trim() }),
      });
      const data = await res.json();
      if (!data.success) {
        showToast(data.error || 'Error al rechazar', 'error');
        return;
      }
      showToast('Aviso rechazado');
      setRejectId(null);
      setRejectMotivo('');
      load();
    } catch {
      showToast('Error de conexión', 'error');
    }
  };

  const estadoConfig: Record<string, { label: string; bg: string; color: string }> = {
    pendiente_aprobacion: { label: 'Pendiente', bg: 'bg-amber-500/10', color: 'text-amber-400' },
    activo: { label: 'Activo', bg: 'bg-green-500/10', color: 'text-green-400' },
    rechazada: { label: 'Rechazada', bg: 'bg-rose-500/10', color: 'text-rose-400' },
    pausado: { label: 'Pausado', bg: 'bg-gray-500/10', color: 'text-gray-400' },
  };

  const getActions = (aviso: Aviso): ActionItem[] => {
    const actions: ActionItem[] = [];
    if (aviso.estado === 'pendiente_aprobacion') {
      actions.push({ label: 'Aprobar', icon: 'fa-check', onClick: () => setApproveId(aviso.id) });
      actions.push({ label: 'Rechazar', icon: 'fa-times', onClick: () => setRejectId(aviso.id), danger: true });
    }
    if (aviso.estado === 'activo') {
      actions.push({ label: 'Ver Aviso', icon: 'fa-eye', onClick: () => verAviso(aviso.id, aviso.agencia_slug) });
    } else if (aviso.estado === 'pausado' || aviso.estado === 'rechazada') {
      actions.push({ label: 'Reactivar', icon: 'fa-play', onClick: () => reactivarAviso(aviso.id) });
    }
    actions.push({ label: 'Eliminar Aviso', icon: 'fa-trash-alt', onClick: () => setDeleteConfirm(aviso), danger: true });
    if (aviso.eliminada) {
      actions.push({ label: 'Eliminar definitivamente', icon: 'fa-trash-alt', onClick: () => setDeleteConfirm(aviso), danger: true });
    }
    return actions;
  };

  const filteredAvisos = avisos.filter(a =>
    a.nombre_artistico.toLowerCase().includes(search.toLowerCase()) ||
    a.agencia_nombre.toLowerCase().includes(search.toLowerCase()) ||
    a.ciudad.toLowerCase().includes(search.toLowerCase())
  );

  if (error) {
    return (
      <div className="bg-red-500/10 border border-red-500/30 rounded-2xl p-6 text-red-400">
        <i className="fas fa-exclamation-triangle mr-2"></i>
        <span className="font-semibold">Error: </span>{error}
        <button onClick={load} className="ml-4 px-3 py-1 bg-red-500/20 hover:bg-red-500/30 rounded-lg text-sm">
          Reintentar
        </button>
      </div>
    );
  }

    return (
    <div className="w-full">
      {/* Título de sección */}
      <div className="flex items-center justify-between mb-6">
        <div>
          <h1 className="text-2xl font-bold text-white flex items-center gap-2">
            <i className="fas fa-bullhorn text-amber-400"></i> Avisos de Agencias
          </h1>
          <p className="text-gray-400 text-sm mt-1">Administra los avisos de agencias registradas en la plataforma</p>
        </div>
      </div>

      {/* Stats cards */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <StatCard icon="fa-file-alt" value={status?.avisos_totales ?? avisos.length} label="Total avisos" color="#f59e0b" loading={loading} />
        <StatCard icon="fa-hourglass-half" value={status?.avisos_pendientes ?? 0} label="Pendientes" color="#f59e0b" loading={loading} />
        <StatCard icon="fa-circle-check" value={status?.avisos_activos ?? 0} label="Activos" color="#10b981" loading={loading} />
        <StatCard icon="fa-times-circle" value={status?.avisos_rechazados ?? 0} label="Rechazadas" color="#ef4444" loading={loading} />
      </div>

      {/* Search and filters */}
      <div className="space-y-2 mb-4">
        {/* Buscador arriba */}
        <div className="flex items-center bg-admin-card border border-admin-border rounded-lg px-4">
          <i className="fas fa-search text-gray-500"></i>
          <input
            type="text"
            placeholder="Buscar aviso o agencia..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="bg-transparent border-none text-white px-3 py-2.5 outline-none text-sm min-w-[150px] placeholder-gray-600"
          />
        </div>
        {/* Pestañas debajo con scroll horizontal */}
        <div className="overflow-x-auto pb-2">
          <div className="flex gap-2">
            {[
              { key: 'todos', label: 'Todo' },
              { key: 'pendiente_aprobacion', label: 'Pendientes' },
              { key: 'activo', label: 'Activos' },
              { key: 'rechazada', label: 'Rechazados' },
              { key: 'eliminada', label: 'Eliminados' },
              { key: 'pausado', label: 'Pausados' },
            ].map(f => (
              <button
                key={f.key}
                onClick={() => setFilterEstado(f.key as any)}
                className={`px-4 py-2 rounded-lg font-medium text-sm transition-all whitespace-nowrap flex-shrink-0 ${
                  filterEstado === f.key
                    ? 'bg-gradient-to-r from-red-500 to-red-600 text-white shadow-lg shadow-red-500/20'
                    : 'bg-admin-card text-admin-muted hover:text-white hover:bg-[#252538]'
                }`}
              >
                {f.label}
              </button>
            ))}
          </div>
        </div>
      </div>

      {/* Table */}
      <div className="bg-admin-card border border-admin-border rounded-2xl overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full border-collapse">
            <thead>
              <tr className="border-b border-admin-border bg-[#1a1a2e]">
                <th className="p-4 text-left text-xs text-admin-muted uppercase tracking-wider" style={{ width: '60px' }}>Foto</th>
                <th className="p-4 text-left text-xs text-admin-muted uppercase tracking-wider">Nombre artístico</th>
                <th className="p-4 text-left text-xs text-admin-muted uppercase tracking-wider">Agencia</th>
                <th className="p-4 text-left text-xs text-admin-muted uppercase tracking-wider">Ciudad</th>
                <th className="p-4 text-left text-xs text-admin-muted uppercase tracking-wider">Edad</th>
                <th className="p-4 text-left text-xs text-admin-muted uppercase tracking-wider">Precio</th>
                <th className="p-4 text-left text-xs text-admin-muted uppercase tracking-wider">Estado</th>
                <th className="p-4 text-left text-xs text-admin-muted uppercase tracking-wider">Creado</th>
                <th className="p-4 text-right text-xs text-admin-muted uppercase tracking-wider">Acciones</th>
              </tr>
            </thead>
            <tbody>
              {loading ? (
                Array.from({ length: 5 }).map((_, i) => (
                  <tr key={i} className="border-b border-admin-border">
                    <td className="p-4"><Skeleton width={40} height={40} /></td>
                    <td className="p-4"><Skeleton height={16} width="80%" /></td>
                    <td className="p-4"><Skeleton height={16} width="60%" /></td>
                    <td className="p-4"><Skeleton height={16} width="50%" /></td>
                    <td className="p-4"><Skeleton height={16} width="30%" /></td>
                    <td className="p-4"><Skeleton height={16} width="40%" /></td>
                    <td className="p-4"><Skeleton height={20} width="60%" /></td>
                    <td className="p-4"><Skeleton height={16} width="50%" /></td>
                    <td className="p-4"><Skeleton height={24} width="60%" className="ml-auto" /></td>
                  </tr>
                ))
              ) : filteredAvisos.length === 0 ? (
                <tr>
                  <td colSpan={9} className="p-12 text-center text-admin-muted">
                    <i className="fas fa-inbox text-3xl mb-3 block"></i>
                    <p className="text-sm">No hay avisos con el filtro aplicado</p>
                  </td>
                </tr>
              ) : (
                filteredAvisos.map((aviso) => {
                  const estado = estadoConfig[aviso.estado] || estadoConfig.pendiente_aprobacion;
                  const actions = getActions(aviso);
                  return (
                    <tr key={aviso.id} className="border-b border-admin-border hover:bg-[#1a1a2e] transition-colors">
                      <td className="p-4">
                        {aviso.foto_principal ? (
                          <img src={aviso.foto_principal} alt={aviso.nombre_artistico} className="w-10 h-10 object-cover rounded-lg" />
                        ) : (
                          <div className="w-10 h-10 rounded-lg bg-gradient-to-br from-[#252538] to-[#1a1a2e] flex items-center justify-center">
                            <i className="fas fa-user text-gray-500 text-sm"></i>
                          </div>
                        )}
                      </td>
                      <td className="p-4">
                        <div className="font-semibold text-admin-text text-sm">{aviso.nombre_artistico}</div>
                        <div className="text-xs text-admin-muted">#{aviso.id}</div>
                      </td>
                      <td className="p-4 text-sm text-admin-muted">{aviso.agencia_nombre}</td>
                      <td className="p-4 text-sm text-admin-muted">{aviso.ciudad || '-'}</td>
                      <td className="p-4 text-sm text-admin-muted">{aviso.edad ?? '-'}</td>
                      <td className="p-4 text-sm text-admin-muted">{aviso.precio != null ? aviso.precio : '-'}</td>
                      <td className="p-4">
                        <span className={`text-xs font-semibold px-2.5 py-1 rounded-full ${estado.bg} ${estado.color}`}>{estado.label}</span>
                      </td>
                      <td className="p-4 text-sm text-admin-muted">{formatDate(aviso.creado_en)}</td>
                      <td className="p-4">
                        <div className="flex items-center justify-end">
                          <ActionMenu actions={actions} />
                        </div>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      </div>

{/* Modals */}
      <ConfirmModal
        isOpen={approveId !== null}
        title="Aprobar aviso"
        message="¿Estás seguro de aprobar este aviso? Se cambiará a estado Activo y será visible en el listing público."
        confirmText="Aprobar"
        cancelText="Cancelar"
        variant="info"
        onConfirm={handleAprobar}
        onCancel={() => setApproveId(null)}
      />

      {rejectId !== null && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => { setRejectId(null); setRejectMotivo(''); }}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-md" onClick={(e) => e.stopPropagation()}>
            <div className="p-6">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-10 h-10 rounded-full bg-red-500/20 flex items-center justify-center flex-shrink-0">
                  <i className="fas fa-exclamation-triangle text-red-400 text-lg"></i>
                </div>
                <div>
                  <h3 className="text-white font-semibold text-sm">Rechazar aviso</h3>
                  <p className="text-gray-400 text-sm leading-relaxed mt-0.5">Motivo del rechazo (opcional):</p>
                </div>
              </div>
              <textarea
                value={rejectMotivo}
                onChange={(e) => setRejectMotivo(e.target.value)}
                placeholder="Motivo del rechazo..."
                className="w-full bg-[#252538] border border-admin-border rounded-lg p-3 text-white text-sm placeholder-gray-500 focus:outline-none focus:border-red-500/60 resize-none"
                rows={3}
              />
              <div className="flex justify-end gap-3 mt-4">
                <button
                  onClick={() => { setRejectId(null); setRejectMotivo(''); }}
                  className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors"
                >
                  Cancelar
                </button>
                <button
                  onClick={handleRechazar}
                  className="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors"
                >
                  Rechazar
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Delete aviso modal */}
      {deleteConfirm !== null && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setDeleteConfirm(null)}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-md" onClick={(e) => e.stopPropagation()}>
            <div className="p-6">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-10 h-10 rounded-full bg-red-500/20 flex items-center justify-center flex-shrink-0">
                  <i className="fas fa-exclamation-triangle text-red-400 text-lg"></i>
                </div>
                <div>
                  <h3 className="text-white font-semibold text-sm">{deleteConfirm.eliminada ? 'Eliminar definitivamente' : 'Eliminar Aviso'}</h3>
                  <p className="text-gray-400 text-sm leading-relaxed mt-0.5">{deleteConfirm.eliminada ? '¿Está seguro de eliminar este aviso permanentemente? Esta acción no se puede deshacer.' : '¿Está seguro de enviar este aviso a la papelera? Esta acción no se puede deshacer.'}</p>
                </div>
              </div>
              <div className="flex justify-end gap-3">
                <button
                  onClick={() => setDeleteConfirm(null)}
                  className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors"
                >
                  Cancelar
                </button>
                <button
                  onClick={handleDelete}
                  disabled={deleting}
                  className={`px-4 py-2 disabled:opacity-50 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors`}
                >
                  {deleting ? 'Eliminando...' : deleteConfirm.eliminada ? 'Eliminar definitivamente' : 'Eliminar Aviso'}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}