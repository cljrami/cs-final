import { useState, useEffect, useRef } from 'react';
import StatCard from '../ui/StatCard';
import DataTable from '../ui/DataTable';
import ActionMenu from '../ui/ActionMenu';
import ConfirmModal from '../ui/ConfirmModal';
import type { ActionItem } from '../ui/ActionMenu';

export default function DirectorioAdminListado() {
  const [anuncios, setAnuncios] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [filtroEstado, setFiltroEstado] = useState('');
  const [busqueda, setBusqueda] = useState('');
  const [stats, setStats] = useState<any>({});
  const [error, setError] = useState('');
  const filtroRef = useRef(filtroEstado);
  const busquedaRef = useRef(busqueda);

  /* Modales de confirmación */
  const [aprobarId, setAprobarId] = useState<number | null>(null);
  const [rechazarId, setRechazarId] = useState<number | null>(null);
  const [rechazarMotivo, setRechazarMotivo] = useState('');
  const [aprobarPlanId, setAprobarPlanId] = useState<number | null>(null);
  const [rechazarPlanId, setRechazarPlanId] = useState<number | null>(null);
  const [rechazarPlanMotivo, setRechazarPlanMotivo] = useState('');
  const [eliminarId, setEliminarId] = useState<number | null>(null);
  const [eliminarPermanente, setEliminarPermanente] = useState(false);
  const [restaurarId, setRestaurarId] = useState<number | null>(null);

  useEffect(() => {
    filtroRef.current = filtroEstado;
    busquedaRef.current = busqueda;
  }, [filtroEstado, busqueda]);

  useEffect(() => {
    cargarAnuncios();
    cargarStats();
  }, [filtroEstado]);

  useEffect(() => {
    const timer = setTimeout(() => {
      cargarAnuncios();
    }, 400);
    return () => clearTimeout(timer);
  }, [busqueda]);

  const cargarAnuncios = async () => {
    setLoading(true);
    const params = new URLSearchParams();
    if (filtroRef.current) params.append('estado', filtroRef.current);
    if (busquedaRef.current) params.append('buscar', busquedaRef.current);
    try {
      const res = await fetch('/api/admin/directorio-listado.php?' + params.toString(), {
        headers: { 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') }
      });
      const data = await res.json();
      if (data.success) setAnuncios(data.anuncios || []);
    } catch {
      // silencioso
    } finally {
      setLoading(false);
    }
  };

  const cargarStats = async () => {
    try {
      const estados = ['pendiente', 'aprobado', 'rechazado', 'expirado'];
      const results: any = {};
      await Promise.all(estados.map(async (e) => {
        const res = await fetch('/api/admin/directorio-listado.php?estado=' + e + '&limit=1', {
          headers: { 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') }
        });
        const data = await res.json();
        if (data.success) results[e] = data.pagination?.total || 0;
      }));
      // Total sin filtro de estado
      const resTotal = await fetch('/api/admin/directorio-listado.php?limit=1', {
        headers: { 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') }
      });
      const dataTotal = await resTotal.json();
      if (dataTotal.success) results.total = dataTotal.pagination?.total || 0;
      setStats(results);
    } catch {
      // silencioso
    }
  };

  const cambiarEstado = async (id: number, estado: 'aprobado' | 'rechazado', motivo: string = '') => {
    if (estado === 'rechazado' && !motivo) { setError('Debes indicar el motivo del rechazo'); return; }
    try {
      const res = await fetch('/api/admin/directorio-aprobar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') },
        body: JSON.stringify({ id, estado, motivo_rechazo: motivo }),
      });
      const data = await res.json();
      if (data.success) {
        setError('');
        cargarAnuncios();
        cargarStats();
      } else {
        setError(data.error || 'Error al actualizar');
      }
    } catch {
      setError('Error de conexión');
    }
  };

  const cambiarEstadoPlan = async (usuarioId: number, accion: 'aprobar' | 'rechazar', motivo: string = '') => {
    if (accion === 'rechazar' && !motivo) { setError('Debes indicar el motivo del rechazo'); return; }
    try {
      const res = await fetch('/api/admin/directorio-aprobar-plan.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') },
        body: JSON.stringify({ id: usuarioId, accion, motivo }),
      });
      const data = await res.json();
      if (data.success) {
        setError('');
        cargarAnuncios();
        cargarStats();
      } else {
        setError(data.error || 'Error al actualizar plan');
      }
    } catch {
      setError('Error de conexión');
    }
  };

  const statsItems = [
    { key: 'total' as const, label: 'Total', icon: 'fa-list', color: '#3b82f6' },
    { key: 'pendiente' as const, label: 'Pendientes', icon: 'fa-clock', color: '#f59e0b' },
    { key: 'aprobado' as const, label: 'Activos', icon: 'fa-check-circle', color: '#22c55e' },
    { key: 'rechazado' as const, label: 'Rechazadas', icon: 'fa-times-circle', color: '#ef4444' },
  ];

  const filterChips = [
    { label: 'Todo', value: '' },
    { label: 'Pendientes', value: 'pendiente' },
    { label: 'Activos', value: 'aprobado' },
    { label: 'Rechazados', value: 'rechazado' },
    { label: 'Papelera', value: 'eliminado' },
  ];

  const columns = [
    {
      key: 'id',
      header: 'ID',
      width: '60px',
      render: (a: any) => <span className="text-sm text-gray-500 font-mono">#{a.id}</span>,
    },
    {
      key: 'nombre',
      header: 'Negocio',
      width: '200px',
      render: (a: any) => (
        <div className="flex items-center gap-3">
          <div className="w-8 h-8 rounded-lg overflow-hidden bg-[#2a2a3e] shrink-0 flex items-center justify-center">
            {a.logo_url ? (
              <img src={a.logo_url} alt={a.nombre_negocio} className="w-full h-full object-cover" />
            ) : (
              <div className="w-full h-full bg-gradient-to-r from-red-500 to-red-600 flex items-center justify-center text-white text-xs font-bold">
                {(a.nombre_negocio || '?').charAt(0).toUpperCase()}
              </div>
            )}
          </div>
          <div className="min-w-0">
            <p className="text-sm font-medium text-white whitespace-nowrap overflow-hidden text-ellipsis">{a.nombre_negocio}</p>
            <p className="text-xs text-gray-500">{a.slug}</p>
          </div>
        </div>
      ),
    },
    {
      key: 'categoria',
      header: 'Categoría',
      width: '150px',
      render: (a: any) => (
        <span className="text-xs px-2 py-1 rounded bg-[#2a2a3e] text-gray-300 uppercase">{a.categoria}</span>
      ),
    },
    {
      key: 'ciudad',
      header: 'Ciudad',
      width: '150px',
      render: (a: any) => (
        <span className="text-sm text-gray-300">{a.ciudad || '-'}</span>
      ),
    },
    {
      key: 'estado',
      header: 'Estado',
      width: '120px',
      render: (a: any) => (
        <span className={'px-2 py-1 rounded text-xs font-bold ' + (
          a.estado === 'aprobado' ? 'bg-green-500/10 text-green-400 border border-green-500/30' :
          a.estado === 'pendiente' ? 'bg-yellow-500/10 text-yellow-400 border border-yellow-500/30' :
          a.estado === 'rechazado' ? 'bg-red-500/10 text-red-400 border border-red-500/30' :
          'bg-gray-500/10 text-gray-400 border border-gray-500/30'
        )}>
          {(a.estado || '').charAt(0).toUpperCase() + (a.estado || '').slice(1)}
        </span>
      ),
    },
    {
      key: 'plan',
      header: 'Plan Base',
      width: '150px',
      render: (a: any) => (
        <span className="text-xs uppercase tracking-wider">{a.plan?.nombre || '-'}</span>
      ),
    },
    {
      key: 'plan_estado_pago',
      header: 'Estado Pago',
      width: '140px',
      render: (a: any) => {
        const ep = a.plan_estado_pago || '-';
        return (
          <span className={'px-2 py-1 rounded text-xs font-bold ' + (
            ep === 'aprobado' ? 'bg-green-500/10 text-green-400 border border-green-500/30' :
            ep === 'rechazado' ? 'bg-red-500/10 text-red-400 border border-red-500/30' :
            ep === 'comprobante_subido' ? 'bg-blue-500/10 text-blue-400 border border-blue-500/30' :
            ep === 'pendiente_comprobante' ? 'bg-yellow-500/10 text-yellow-400 border border-yellow-500/30' :
            'bg-gray-500/10 text-gray-400 border border-gray-500/30'
          )}>
            {ep === 'pendiente_comprobante' ? 'Pendiente comprobante' : ep === 'comprobante_subido' ? 'Comprobante subido' : (ep.charAt(0).toUpperCase() + ep.slice(1))}
          </span>
        );
      },
    },
  ];

  const eliminarAnuncio = async (id: number, permanente: boolean) => {
    try {
      if (permanente) {
        const res = await fetch('/api/admin/directorio.php?id=' + id, {
          method: 'DELETE',
          headers: { 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') }
        });
        const data = await res.json();
        if (!data.success) throw new Error(data.error || 'Error al eliminar definitivamente');
      } else {
        const res = await fetch('/api/admin/directorio-eliminar.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') },
          body: JSON.stringify({ id, permanente: false }),
        });
        const data = await res.json();
        if (!data.success) throw new Error(data.error || 'Error al enviar a la papelera');
      }
      setError('');
      cargarAnuncios();
      cargarStats();
    } catch (err: any) {
      setError(err.message || 'Error al eliminar');
    }
  };

  const restaurarAnuncio = async (id: number) => {
    try {
      const res = await fetch('/api/admin/directorio-restaurar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') },
        body: JSON.stringify({ id }),
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al restaurar');
      setError('');
      cargarAnuncios();
      cargarStats();
    } catch (err: any) {
      setError(err.message || 'Error al restaurar');
    }
  };

  const getActions = (a: any): ActionItem[] => {
    const actions: ActionItem[] = [];
    const enPapelera = a.estado === 'eliminado';

    if (a.estado === 'pendiente') {
      actions.push({
        label: 'Aprobar',
        icon: 'fa-check',
        color: '#22c55e',
        onClick: () => setAprobarId(a.id),
      });
      actions.push({
        label: 'Rechazar',
        icon: 'fa-times',
        color: '#ef4444',
        onClick: () => { setRechazarId(a.id); setRechazarMotivo(''); },
      });
    }

    // Plan approve/reject actions
    const planEp = a.plan_estado_pago || null;
    if (planEp === 'pendiente_comprobante' || planEp === 'comprobante_subido') {
      actions.push({
        label: 'Aprobar plan',
        icon: 'fa-check',
        color: '#22c55e',
        onClick: () => setAprobarPlanId(a.usuario?.id),
      });
      actions.push({
        label: 'Rechazar plan',
        icon: 'fa-times',
        color: '#ef4444',
        onClick: () => { setRechazarPlanId(a.usuario?.id); setRechazarPlanMotivo(''); },
      });
    }

    if (enPapelera) {
      actions.push({
        label: 'Restaurar',
        icon: 'fa-undo',
        color: '#22c55e',
        onClick: () => setRestaurarId(a.id),
      });
    }

    actions.push({
      label: enPapelera ? 'Eliminar definitivamente' : 'Eliminar',
      icon: 'fa-trash-alt',
      color: '#ef4444',
      danger: true,
      onClick: () => { setEliminarId(a.id); setEliminarPermanente(enPapelera); },
    });

    actions.push({
      label: 'Ver',
      icon: 'fa-eye',
      color: '#3b82f6',
      onClick: () => {
        window.location.href = '/admin/directorio/detalle?slug=' + encodeURIComponent(a.slug || '');
      },
    });

    return actions;
  };

  return (
    <>
      <div className="max-w-7xl mx-auto px-4 py-8">
        {/* Título de sección */}
        <div className="flex items-center justify-between mb-6">
          <div>
            <h1 className="text-2xl font-bold text-white flex items-center gap-2">
              <i className="fas fa-building text-amber-400"></i> Avisos de Directorio
            </h1>
            <p className="text-gray-400 text-sm mt-1">Gestiona los anuncios publicados por negocios</p>
          </div>
        </div>

        {/* Stats Cards */}
        <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 mb-8">
          {statsItems.map((stat) => (
            <StatCard key={stat.key} icon={stat.icon} value={stats[stat.key] ?? 0} label={stat.label} color={stat.color} />
          ))}
        </div>

        {error && (
          <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl flex items-center gap-2 mb-6">
            <i className="fas fa-exclamation-circle" /> {error}
          </div>
        )}

        {/* Buscador */}
        <div className="relative mb-8">
          <i className="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-sm" />
          <input
            type="text"
            placeholder="Buscar por nombre, ciudad o email..."
            value={busqueda}
            onChange={(e) => setBusqueda(e.target.value)}
            className="w-full bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl px-4 py-2.5 pl-10 text-white text-sm focus:outline-none focus:border-red-500 transition-colors"
          />
        </div>

        {/* Tabs */}
        <div className="flex flex-wrap gap-2 mb-8">
          {filterChips.map((chip) => (
            <button
              key={chip.label}
              onClick={() => setFiltroEstado(chip.value)}
              className={`px-4 py-2 rounded-lg text-sm font-medium transition-all ${
                filtroEstado === chip.value
                  ? 'bg-red-600 text-white shadow-lg shadow-red-500/25'
                  : 'bg-[#1a1a2e] border border-[#2a2a3e] text-gray-400 hover:border-red-500 hover:text-white'
              }`}
            >
              {chip.label}
            </button>
          ))}
        </div>

        {/* DataTable */}
        <div className="overflow-hidden rounded-2xl border border-[#2a2a3e] bg-[#1a1a2e] shadow-lg">
          <DataTable
            columns={columns}
            data={anuncios}
            loading={loading}
            getRowKey={(a) => a.id}
            getActions={getActions}
          />
        </div>
      </div>

      {/* Confirmar aprobar */}
      <ConfirmModal
        isOpen={aprobarId !== null}
        title="Aprobar anuncio"
        message="¿Estás seguro de aprobar este anuncio? Pasará a estado Activo y será visible públicamente."
        confirmText="Aprobar"
        cancelText="Cancelar"
        variant="info"
        onConfirm={() => { cambiarEstado(aprobarId!, 'aprobado'); setAprobarId(null); }}
        onCancel={() => setAprobarId(null)}
      />

      {/* Rechazar anuncio (con motivo) */}
      {rechazarId !== null && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setRechazarId(null)}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-sm" onClick={(e) => e.stopPropagation()}>
            <div className="p-6">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-10 h-10 rounded-full bg-yellow-500/20 flex items-center justify-center flex-shrink-0">
                  <i className="fas fa-exclamation-circle text-yellow-400 text-lg" />
                </div>
                <div>
                  <h3 className="text-white font-semibold text-sm">Rechazar anuncio</h3>
                  <p className="text-gray-400 text-sm leading-relaxed mt-0.5">Indica el motivo del rechazo</p>
                </div>
              </div>
              <textarea
                value={rechazarMotivo}
                onChange={(e) => setRechazarMotivo(e.target.value)}
                placeholder="Motivo del rechazo..."
                rows={3}
                className="w-full bg-[#0f0f23] border border-gray-700 rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors mb-4"
              />
              <div className="flex justify-end gap-3">
                <button
                  onClick={() => { setRechazarId(null); setRechazarMotivo(''); }}
                  className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors"
                >
                  Cancelar
                </button>
                <button
                  onClick={() => { cambiarEstado(rechazarId!, 'rechazado', rechazarMotivo); setRechazarId(null); setRechazarMotivo(''); }}
                  disabled={!rechazarMotivo.trim()}
                  className="px-4 py-2 disabled:opacity-50 disabled:cursor-not-allowed bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors"
                >
                  Rechazar
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Confirmar eliminar */}
      <ConfirmModal
        isOpen={eliminarId !== null}
        title={eliminarPermanente ? 'Eliminar definitivamente' : 'Enviar a la papelera'}
        message={eliminarPermanente
          ? 'Se eliminará el negocio completo: todos sus avisos, fotos, suscripciones, pagos, comprobantes y la cuenta de acceso. Esta acción no se puede deshacer.'
          : '¿Estás seguro de enviar este anuncio a la papelera?'}
        confirmText={eliminarPermanente ? 'Eliminar definitivamente' : 'Enviar a papelera'}
        cancelText="Cancelar"
        variant="danger"
        onConfirm={() => { eliminarAnuncio(eliminarId!, eliminarPermanente); setEliminarId(null); setEliminarPermanente(false); }}
        onCancel={() => { setEliminarId(null); setEliminarPermanente(false); }}
      />

      {/* Confirmar restaurar */}
      <ConfirmModal
        isOpen={restaurarId !== null}
        title="Restaurar anuncio"
        message="¿Restaurar este anuncio desde la papelera? Volverá con su estado anterior y conservará todas sus fotos y datos."
        confirmText="Restaurar"
        cancelText="Cancelar"
        variant="info"
        onConfirm={() => { restaurarAnuncio(restaurarId!); setRestaurarId(null); }}
        onCancel={() => setRestaurarId(null)}
      />

      {/* Aprobar plan */}
      <ConfirmModal
        isOpen={aprobarPlanId !== null}
        title="Aprobar plan de negocio"
        message="¿Estás seguro de aprobar el plan de este negocio? El negocio podrá crear y gestionar su anuncio."
        confirmText="Aprobar plan"
        cancelText="Cancelar"
        variant="info"
        onConfirm={() => { cambiarEstadoPlan(aprobarPlanId!, 'aprobar'); setAprobarPlanId(null); }}
        onCancel={() => setAprobarPlanId(null)}
      />

      {/* Rechazar plan (con motivo) */}
      {rechazarPlanId !== null && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setRechazarPlanId(null)}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-sm" onClick={(e) => e.stopPropagation()}>
            <div className="p-6">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-10 h-10 rounded-full bg-yellow-500/20 flex items-center justify-center flex-shrink-0">
                  <i className="fas fa-exclamation-circle text-yellow-400 text-lg" />
                </div>
                <div>
                  <h3 className="text-white font-semibold text-sm">Rechazar plan de negocio</h3>
                  <p className="text-gray-400 text-sm leading-relaxed mt-0.5">Indica el motivo del rechazo</p>
                </div>
              </div>
              <textarea
                value={rechazarPlanMotivo}
                onChange={(e) => setRechazarPlanMotivo(e.target.value)}
                placeholder="Motivo del rechazo..."
                rows={3}
                className="w-full bg-[#0f0f23] border border-gray-700 rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors mb-4"
              />
              <div className="flex justify-end gap-3">
                <button
                  onClick={() => { setRechazarPlanId(null); setRechazarPlanMotivo(''); }}
                  className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors"
                >
                  Cancelar
                </button>
                <button
                  onClick={() => { cambiarEstadoPlan(rechazarPlanId!, 'rechazar', rechazarPlanMotivo); setRechazarPlanId(null); setRechazarPlanMotivo(''); }}
                  disabled={!rechazarPlanMotivo.trim()}
                  className="px-4 py-2 disabled:opacity-50 disabled:cursor-not-allowed bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors"
                >
                  Rechazar plan
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </>
  );
}
