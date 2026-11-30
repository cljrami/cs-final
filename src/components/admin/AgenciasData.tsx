// src/components/admin/AgenciasData.tsx
import { useState, useEffect, useRef } from 'react';
import { getAdminRol, esAdminOSuperior } from '../../lib/adminRole';
import { Skeleton } from '../ui/Skeleton';
import StatCard from '../ui/StatCard';
import DataTable from '../ui/DataTable';
import type { Column, ActionItem } from '../ui/DataTable';
import ConfirmModal from '../ui/ConfirmModal';
import SearchFilters from './SearchFilters';

interface Agencia {
  id: number;
  nombre: string;
  slug: string;
  email: string;
  telefono: string | null;
  whatsapp: string | null;
  descripcion: string | null;
  logo_url: string | null;
  sitio_web: string | null;
  redes_sociales: string | null;
  activa: number;
  eliminada: number;
  cuenta_aprobada: number;
  creado_en: string;
  actualizado_en: string;
}

interface Pagination {
  page: number;
  limit: number;
  total: number;
  pages: number;
  hasMore: boolean;
}

const API_URL = '/api/admin/agencias-listar.php';

function getAuthHeaders(): Record<string, string> {
  const token = localStorage.getItem('admin_token') || '';
  return { 'Content-Type': 'application/json', 'Authorization': `Bearer ${token}` };
}

const estadoConfig: Record<string, { bg: string; text: string; icon: string; label: string }> = {
  aprobada: { bg: '#1a3d2e', text: '#10b981', icon: 'fa-check-circle', label: 'Aprobada' },
  pendiente: { bg: '#3d3d1a', text: '#fbbf24', icon: 'fa-clock', label: 'Pendiente' },
  rechazada: { bg: '#2a1a1a', text: '#ef4444', icon: 'fa-times-circle', label: 'Rechazada' },
};

export default function AgenciasData() {
  const [items, setItems] = useState<Agencia[]>([]);
  const [stats, setStats] = useState({ total: 0, activas: 0, pendientes: 0, rechazadas: 0 });
  const [pagination, setPagination] = useState<Pagination>({ page: 1, limit: 50, total: 0, pages: 1, hasMore: false });
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');
  const [successMsg, setSuccessMsg] = useState('');
  const [filter, setFilter] = useState('todos');
  const [search, setSearch] = useState('');

  const [deleteConfirm, setDeleteConfirm] = useState<Agencia | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [restoreConfirm, setRestoreConfirm] = useState<Agencia | null>(null);
  const [restoring, setRestoring] = useState(false);
  const [permanentDeleteConfirm, setPermanentDeleteConfirm] = useState<Agencia | null>(null);
  const [permanentDeleting, setPermanentDeleting] = useState(false);
  const [approveConfirm, setApproveConfirm] = useState<Agencia | null>(null);
  const [rejectConfirm, setRejectConfirm] = useState<Agencia | null>(null);
  const [actionLoading, setActionLoading] = useState<number | null>(null);

  const paramsRef = useRef({ filter: 'todos', search: '', page: 1, limit: 50 });

  const showNotification = (msg: string) => { setSuccessMsg(msg); setTimeout(() => setSuccessMsg(''), 3000); };

  const fetchItems = async (f: string, s: string, p: number, l: number) => {
    setIsLoading(true);
    setError('');
    try {
      const qs = new URLSearchParams({ estado: f, search: s, page: p.toString(), limit: l.toString() });
      const res = await fetch(`${API_URL}?${qs}`, { headers: getAuthHeaders() });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al cargar');
      setItems(data.agencias || []);
      setStats(data.stats || { total: 0, activas: 0, pendientes: 0, rechazadas: 0 });
      if (data.pagination) {
        setPagination(data.pagination);
      }
    } catch (err: any) {
      setError(err.message);
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    paramsRef.current = { filter, search, page: pagination.page, limit: pagination.limit };
    fetchItems(filter, search, pagination.page, pagination.limit);
  }, [filter, pagination.page, pagination.limit]);

  useEffect(() => {
    const timer = setTimeout(() => {
      setPagination(prev => {
        if (prev.page !== 1) return { ...prev, page: 1 };
        fetchItems(filter, search, 1, prev.limit);
        return prev;
      });
    }, 400);
    return () => clearTimeout(timer);
  }, [search]);

  const refetch = () => {
    const p = paramsRef.current;
    fetchItems(p.filter, p.search, p.page, p.limit);
  };

  const callApi = async (endpoint: string, body: object, optimisticUpdate: (items: Agencia[]) => Agencia[], successMsg?: string) => {
    setActionLoading(body.id as number);
    setError('');

    setItems(prev => optimisticUpdate(prev));

    try {
      const res = await fetch(`/api/admin/${endpoint}`, {
        method: 'POST', headers: getAuthHeaders(), body: JSON.stringify(body),
      });
      const data = await res.json();
      if (data.success) {
        if (successMsg) showNotification(successMsg);
        refetch();
        window.dispatchEvent(new Event('counts-refresh'));
      } else {
        setError(data.error || 'Error del servidor');
        refetch();
      }
    } catch {
      setError('Error de conexión');
      refetch();
    } finally {
      setActionLoading(null);
    }
  };

  const handleApprove = (item: Agencia) =>
    callApi('agencia-aprobar', { id: item.id, aprobar: true }, (prev) => prev.map(e => e.id === item.id ? { ...e, cuenta_aprobada: 1 } : e), 'Agencia aprobada correctamente');

  const handleReject = (item: Agencia) =>
    callApi('agencia-aprobar', { id: item.id, aprobar: false }, (prev) => prev.map(e => e.id === item.id ? { ...e, cuenta_aprobada: 0 } : e), 'Agencia rechazada correctamente');

  const handleDelete = async () => {
    if (!deleteConfirm) return;
    setDeleting(true);
    try {
      const res = await fetch('/api/admin/agencia-eliminar', {
        method: 'POST', headers: getAuthHeaders(), body: JSON.stringify({ id: deleteConfirm.id }),
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al eliminar');
      showNotification('Agencia enviada a la papelera');
      setDeleteConfirm(null);
      refetch();
      window.dispatchEvent(new Event('counts-refresh'));
    } catch (err: any) {
      setError(err.message);
    } finally {
      setDeleting(false);
    }
  };

  const handleRestore = async () => {
    if (!restoreConfirm) return;
    setRestoring(true);
    try {
      const res = await fetch('/api/admin/agencia-restaurar', {
        method: 'POST', headers: getAuthHeaders(), body: JSON.stringify({ id: restoreConfirm.id }),
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al restaurar');
      showNotification('Agencia restaurada correctamente');
      setRestoreConfirm(null);
      refetch();
      window.dispatchEvent(new Event('counts-refresh'));
    } catch (err: any) {
      setError(err.message);
    } finally {
      setRestoring(false);
    }
  };

  const handlePermanentDelete = async () => {
    if (!permanentDeleteConfirm) return;
    setPermanentDeleting(true);
    try {
      const res = await fetch('/api/admin/agencia-eliminar-definitivo', {
        method: 'POST', headers: getAuthHeaders(), body: JSON.stringify({ id: permanentDeleteConfirm.id }),
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al eliminar definitivamente');
      showNotification('Agencia eliminada permanentemente');
      setPermanentDeleteConfirm(null);
      refetch();
      window.dispatchEvent(new Event('counts-refresh'));
    } catch (err: any) {
      setError(err.message);
    } finally {
      setPermanentDeleting(false);
    }
  };

  const getActions = (item: Agencia): ActionItem[] => {
    const isInTrash = item.eliminada === 1;
    if (isInTrash) {
      return [
        { label: 'Restaurar', icon: 'fa-undo', onClick: () => setRestoreConfirm(item) },
        { label: 'Eliminar definitivamente', icon: 'fa-trash-can', danger: true, onClick: () => setPermanentDeleteConfirm(item) },
      ];
    }
    return [
      ...(item.cuenta_aprobada === 0 ? [
        { label: 'Aprobar', icon: 'fa-check', onClick: () => setApproveConfirm(item) },
      ] : []),
      ...(item.cuenta_aprobada === 1 ? [
        { label: 'Rechazar', icon: 'fa-times', danger: true, onClick: () => setRejectConfirm(item) },
      ] : []),
      { label: 'Eliminar', icon: 'fa-trash-alt', danger: true, onClick: () => setDeleteConfirm(item) },
      { label: 'Ver perfil', icon: 'fa-eye', onClick: () => { window.open(`/agencias/${item.slug}`, '_blank'); } },
    ].filter(Boolean) as ActionItem[];
  };

  const columns: Column<Agencia>[] = [
    {
      key: 'id', header: 'ID', width: '60', align: 'center',
      render: (item: Agencia) => (
        <span className="text-gray-400 text-sm font-mono">#{item.id}</span>
      ),
    },
    {
      key: 'nombre', header: 'Agencia', width: '200',
      render: (item: Agencia) => (
        <div className="flex items-center gap-3">
          <div className="w-10 h-10 min-w-[40px] rounded-lg overflow-hidden bg-[#2a2a3e] shrink-0">
            {item.logo_url ? (
              <img src={item.logo_url} className="w-full h-full object-cover" />
            ) : (
              <div className="w-full h-full bg-gradient-to-br from-yellow-400 to-yellow-600 flex items-center justify-center">
                <i className="fas fa-building text-black"></i>
              </div>
            )}
          </div>
          <div className="min-w-0">
            <div className="font-medium whitespace-nowrap text-sm">{item.nombre}</div>
            <div className="text-xs text-admin-muted">{item.email}</div>
          </div>
        </div>
      ),
    },
    {
      key: 'estado', header: 'Estado', width: '120',
      render: (item: Agencia) => {
        const cfg = item.cuenta_aprobada === 1 ? estadoConfig.aprobada : estadoConfig.pendiente;
        return (
          <span 
            className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium whitespace-nowrap"
            style={{ backgroundColor: cfg.bg, color: cfg.text }}
          >
            <i className={`fas ${cfg.icon} text-[0.6rem]`}></i>
            {cfg.label}
          </span>
        );
      },
    },
    {
      key: 'activa', header: 'Activa', width: '80', align: 'center',
      render: (item: Agencia) => (
        item.activa === 1 ? (
          <i className="fas fa-check-circle text-green-500" title="Activa"></i>
        ) : (
          <i className="fas fa-clock text-yellow-400" title="Inactiva"></i>
        )
      ),
    },
    {
      key: 'creado_en', header: 'Fecha registro', width: '140',
      render: (item: Agencia) => (
        <span className="text-gray-400 text-sm">{item.creado_en ? item.creado_en.substring(0, 10) : '-'}</span>
      ),
    },
  ];

  const statCards = [
    { label: 'Total Agencias', value: stats.total, icon: 'fa-building', color: '#f59e0b' },
    { label: 'Aprobadas', value: stats.activas, icon: 'fa-check-circle', color: '#22c55e' },
    { label: 'Pendientes', value: stats.pendientes, icon: 'fa-clock', color: '#fbbf24' },
    { label: 'Rechazadas', value: stats.rechazadas, icon: 'fa-times-circle', color: '#ef4444' },
  ];

  const handlePageChange = (newPage: number) => {
    if (newPage < 1 || newPage > pagination.pages) return;
    setPagination(prev => ({ ...prev, page: newPage }));
  };

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-white flex items-center gap-2">
            <i className="fas fa-building text-amber-400"></i> Agencias
          </h1>
          <p className="text-gray-400 mt-1">Administra las agencias registradas en la plataforma</p>
        </div>
      </div>

      <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
        {statCards.map(s => (
          <StatCard key={s.label} label={s.label} value={s.value} icon={s.icon} color={s.color} loading={isLoading} />
        ))}
      </div>

      {error && (
        <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl flex items-center gap-2">
          <i className="fas fa-exclamation-triangle"></i>
          {error}
        </div>
      )}

      {successMsg && (
        <div className="bg-green-500/10 border border-green-500/30 text-green-400 px-4 py-3 rounded-xl flex items-center gap-2">
          <i className="fas fa-check-circle"></i>
          {successMsg}
        </div>
      )}

      <SearchFilters
        search={search}
        onSearch={setSearch}
        placeholder="Buscar por nombre, email o ciudad..."
        filters={[
          { key: 'todos', label: 'Todas' },
          { key: 'aprobadas', label: 'Aprobadas' },
          { key: 'pendientes', label: 'Pendientes' },
          { key: 'rechazadas', label: 'Rechazadas' },
          { key: 'activas', label: 'Activas' },
          { key: 'inactivas', label: 'Inactivas' },
          { key: 'eliminadas', label: 'Eliminadas' },
        ]}
        activeFilter={filter}
        onFilterChange={(key) => { setFilter(key); setPagination(prev => ({ ...prev, page: 1 })); }}
      />

      {isLoading ? (
        <div className="space-y-3">
          {Array.from({ length: 8 }).map((_, i) => (
            <Skeleton key={i} className="h-4 w-full" />
          ))}
        </div>
      ) : items.length === 0 ? (
        <div className="bg-admin-card border border-admin-border rounded-2xl p-8 text-center">
          <i className="fas fa-building text-4xl mb-3 text-gray-600"></i>
          <p className="text-gray-400">No hay agencias para mostrar</p>
        </div>
      ) : (
        <DataTable
          columns={columns}
          data={items}
          loading={false}
          skeletonRows={10}
          emptyMessage={search ? 'No se encontraron agencias' : 'No hay agencias registradas'}
          emptyIcon="fa-building"
          getRowKey={(item) => item.id}
          selectable={false}
          getActions={getActions}
        />
      )}

      {pagination.pages > 1 && (
        <div className="bg-admin-card border border-admin-border rounded-xl px-6 py-4 flex items-center justify-between">
          <p className="text-sm text-gray-400">
            Mostrando <span className="text-white font-medium">{((pagination.page - 1) * pagination.limit) + 1}</span> - <span className="text-white font-medium">{Math.min(pagination.page * pagination.limit, pagination.total)}</span> de <span className="text-white font-medium">{pagination.total}</span>
          </p>
          <div className="flex items-center gap-2">
            <button onClick={() => handlePageChange(pagination.page - 1)} disabled={pagination.page === 1} className="p-2 rounded-lg bg-admin-border text-gray-300 hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
              <i className="fas fa-chevron-left"></i>
            </button>
            {Array.from({ length: Math.min(pagination.pages, 10) }, (_, i) => {
              const start = Math.max(1, pagination.page - 5);
              const page = start + i;
              if (page > pagination.pages) return null;
              return (
                <button key={page} onClick={() => handlePageChange(page)} className={`w-10 h-10 rounded-lg font-medium text-sm transition-all ${pagination.page === page ? 'bg-gradient-to-r from-red-500 to-red-600 text-white shadow-lg shadow-red-500/20' : 'bg-admin-border text-gray-300 hover:bg-gray-700'}`}>
                  {page}
                </button>
              );
            })}
            <button onClick={() => handlePageChange(pagination.page + 1)} disabled={!pagination.hasMore} className="p-2 rounded-lg bg-admin-border text-gray-300 hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
              <i className="fas fa-chevron-right"></i>
            </button>
          </div>
        </div>
      )}

      {/* Approve modal */}
      <ConfirmModal
        isOpen={approveConfirm !== null}
        title="Aprobar Agencia"
        message={approveConfirm ? `¿Aprobar la agencia "${approveConfirm.nombre}"?` : ''}
        confirmText="Aprobar"
        variant="info"
        onConfirm={() => { if (approveConfirm) { const item = approveConfirm; setApproveConfirm(null); handleApprove(item); } }}
        onCancel={() => setApproveConfirm(null)}
      />

      {/* Reject modal */}
      <ConfirmModal
        isOpen={rejectConfirm !== null}
        title="Rechazar Agencia"
        message={rejectConfirm ? `¿Rechazar la agencia "${rejectConfirm.nombre}"?` : ''}
        confirmText="Rechazar"
        variant="danger"
        onConfirm={() => { if (rejectConfirm) { const item = rejectConfirm; setRejectConfirm(null); handleReject(item); } }}
        onCancel={() => setRejectConfirm(null)}
      />

      {/* Delete modal */}
      <ConfirmModal
        isOpen={deleteConfirm !== null}
        title="Eliminar Agencia"
        message={deleteConfirm ? `¿Enviar a ${deleteConfirm.nombre} a la papelera? Podrá restaurarla después.` : ''}
        confirmText="Eliminar"
        variant="danger"
        onConfirm={handleDelete}
        onCancel={() => setDeleteConfirm(null)}
      />

      {/* Restore modal */}
      <ConfirmModal
        isOpen={restoreConfirm !== null}
        title="Restaurar Agencia"
        message={restoreConfirm ? `¿Restaurar a ${restoreConfirm.nombre} desde la papelera? Se conservarán todos sus datos.` : ''}
        confirmText="Restaurar"
        variant="info"
        onConfirm={handleRestore}
        onCancel={() => setRestoreConfirm(null)}
      />

      {/* Permanent delete modal */}
      <ConfirmModal
        isOpen={permanentDeleteConfirm !== null}
        title="Eliminar definitivamente"
        message={permanentDeleteConfirm ? `¿Eliminar a ${permanentDeleteConfirm.nombre} de forma permanente? Esta acción no se puede deshacer.` : ''}
        confirmText={permanentDeleting ? 'Eliminando...' : 'Eliminar definitivamente'}
        variant="danger"
        confirmDisabled={permanentDeleting}
        onConfirm={handlePermanentDelete}
        onCancel={() => setPermanentDeleteConfirm(null)}
      />
    </div>
  );
}
