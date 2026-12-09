import { useState, useEffect, useCallback } from 'react';
import { showToast } from '../ui/Toast';
import ConfirmModal from '../ui/ConfirmModal';

interface Aviso {
  id: number;
  nombre_artistico: string;
  ciudad: string;
  estado: string;
  foto_principal: string;
  edad?: number | null;
  precio?: number | null;
  descripcion_corta?: string;
}

interface StatusData {
  success?: boolean;
  agencia?: { slug?: string };
  avisos_totales?: number;
  avisos_activos?: number;
  avisos_pendientes?: number;
  cupo_disponible?: number;
  max_avisos?: number;
  max_fotos_por_aviso?: number;
  es_ilimitado?: boolean;
  puede_crear_avisos?: boolean;
}

export default function AvisoManager() {
  const [avisos, setAvisos] = useState<Aviso[]>([]);
  const [status, setStatus] = useState<StatusData | null>(null);
const [agenciaSlug, setAgenciaSlug] = useState<string>('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [deleteId, setDeleteId] = useState<number | null>(null);

  const authHeaders = useCallback((): Record<string, string> => {
    const token = localStorage.getItem('agencia_token') || '';
    return { Authorization: `Bearer ${token}` };
  }, []);

  const jsonHeaders = useCallback((): Record<string, string> => ({
    ...authHeaders(),
    'Content-Type': 'application/json',
  }), [authHeaders]);

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const [resStatus, resAvisos] = await Promise.all([
        fetch('/api/agencias/micuenta-status.php', { headers: authHeaders() }),
        fetch('/api/agencias/avisos.php', { headers: authHeaders() }),
      ]);

      if (resStatus.status === 401 || resAvisos.status === 401) {
        localStorage.removeItem('agencia_token');
        window.location.href = '/login-agencia';
        return;
      }

      const statusJson = await resStatus.json();
      const avisosJson = await resAvisos.json();

      if (statusJson.success) {
        setStatus(statusJson);
        if (statusJson.agencia?.slug) setAgenciaSlug(statusJson.agencia.slug);
      }

      if (!avisosJson.success) {
        setError(avisosJson.error || 'No se pudieron cargar tus avisos');
        return;
      }

      setAvisos((avisosJson.avisos || []).map((a: any) => ({
        id: Number(a.id),
        nombre_artistico: a.nombre_artistico || '',
        ciudad: a.ciudad || '',
        estado: a.estado || 'pendiente_aprobacion',
        foto_principal: a.foto_principal || '',
        edad: a.edad != null ? Number(a.edad) : null,
        precio: a.precio != null ? Number(a.precio) : null,
        descripcion_corta: a.descripcion_corta || '',
      })));
    } catch {
      setError('No se pudo conectar con el servidor');
    } finally {
      setLoading(false);
    }
  }, [authHeaders]);

  useEffect(() => {
    load();
  }, [load]);

  const cupoDisponible = status?.es_ilimitado ? null : (status?.cupo_disponible ?? 0);
  const puedeCrear = status?.puede_crear_avisos !== false;
  const esIlimitado = status?.es_ilimitado === true;

  const emptySlotsCount = useCallback((): number => {
    if (!puedeCrear) return 0;
    if (esIlimitado) return 1;
    return Math.max(0, cupoDisponible ?? 0);
  }, [puedeCrear, esIlimitado, cupoDisponible]);

  const estadoConfig: Record<string, { label: string; bg: string; color: string }> = {
    pendiente_aprobacion: { label: 'Pendiente', bg: 'bg-amber-500/10', color: 'text-amber-400' },
    activo: { label: 'Activo', bg: 'bg-green-500/10', color: 'text-green-400' },
    pausado: { label: 'Pausado', bg: 'bg-gray-500/10', color: 'text-gray-400' },
    expirado: { label: 'Expirado', bg: 'bg-red-500/10', color: 'text-red-400' },
    cancelado: { label: 'Cancelado', bg: 'bg-red-500/10', color: 'text-red-400' },
  };

  const pausarAviso = async (id: number) => {
    try {
      const res = await fetch('/api/agencias/avisos/estado.php', {
        method: 'POST',
        headers: jsonHeaders(),
        body: JSON.stringify({ id, estado: 'pausado' }),
      });
      const data = await res.json();
      if (!data.success) {
        showToast(data.error || 'No se pudo pausar el aviso', 'error');
        return;
      }
      load();
    } catch {
      showToast('Error de conexión', 'error');
    }
  };

  const reactivarAviso = async (id: number) => {
    try {
      const res = await fetch('/api/agencias/avisos/estado.php', {
        method: 'POST',
        headers: jsonHeaders(),
        body: JSON.stringify({ id, estado: 'activo' }),
      });
      const data = await res.json();
      if (!data.success) {
        showToast(data.error || 'No se pudo reactivar el aviso', 'error');
        return;
      }
      load();
    } catch {
      showToast('Error de conexión', 'error');
    }
  };

  const eliminarAviso = async (id: number) => {
    setDeleteId(id);
  };

  const confirmDelete = async () => {
    if (!deleteId) return;
    try {
      const res = await fetch(`/api/agencias/avisos/eliminar.php?id=${deleteId}`, {
        method: 'DELETE',
        headers: authHeaders(),
      });
      const data = await res.json();
      if (!data.success) {
        showToast(data.error || 'No se pudo eliminar el aviso', 'error');
        setDeleteId(null);
        return;
      }
      setDeleteId(null);
      load();
    } catch {
      showToast('Error de conexión', 'error');
      setDeleteId(null);
    }
  };

  const emptySlots = Array.from({ length: emptySlotsCount() }, (_, i) => i);

  if (loading) {
    return (
      <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-2xl p-12 text-center text-gray-400">
        <i className="fas fa-circle-notch fa-spin text-amber-400 text-2xl mb-3"></i>
        <p>Cargando avisos...</p>
      </div>
    );
  }

  return (
    <div className="w-full max-w-full">
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3 mb-6">
        <div>
          <p class="text-amber-400 text-xs font-bold uppercase tracking-[0.2em] mb-1">Panel de agencia</p>
          <h1 class="text-2xl font-bold text-agencia-text">Mis Avisos</h1>
          <p class="text-agencia-muted text-sm mt-1">Gestiona los avisos de escort de tu agencia.</p>
        </div>
{ puedeCrear && (
          <a href="/mi-agencia/avisos/nuevo" class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-gradient-to-r from-amber-500 to-orange-600 hover:from-amber-400 hover:to-orange-500 text-white font-semibold rounded-xl transition-all shadow-lg shadow-amber-500/20">
            <i class="fas fa-plus"></i>
            Nuevo Aviso
          </a>
        )}
      </div>

      {status && (
        <div id="cupoBanner" class="mb-6 rounded-2xl border border-amber-500/20 bg-amber-500/5 px-5 py-4 text-sm text-amber-300">
          <i class="fas fa-info-circle mr-2"></i>
          <span id="cupoTexto">
            {status.es_ilimitado
              ? 'Tu plan es ilimitado: puedes crear todos los avisos que necesites.'
              : status.puede_crear_avisos === false
                ? 'Necesitas un plan activo con cupo disponible para crear nuevos avisos.'
                : `Cupo de avisos: ${status.cupo_disponible ?? 0} disponibles de ${status.max_avisos ?? 0}.`}
          </span>
        </div>
      )}

      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 mb-6">
        <div className="bg-agencia-card border border-agencia-border rounded-2xl p-5">
          <div className="flex items-center justify-between mb-3">
            <span className="text-xs text-agencia-muted uppercase tracking-wider">Total avisos</span>
            <i className="fas fa-file-alt text-amber-400"></i>
          </div>
          <p className="text-3xl font-bold text-agencia-text">{status?.avisos_totales ?? avisos.length}</p>
        </div>
        <div className="bg-agencia-card border border-agencia-border rounded-2xl p-5">
          <div className="flex items-center justify-between mb-3">
            <span className="text-xs text-agencia-muted uppercase tracking-wider">Activos</span>
            <i className="fas fa-circle-check text-green-400"></i>
          </div>
          <p className="text-3xl font-bold text-green-400">{status?.avisos_activos ?? 0}</p>
        </div>
        <div className="bg-agencia-card border border-agencia-border rounded-2xl p-5">
          <div className="flex items-center justify-between mb-3">
            <span className="text-xs text-agencia-muted uppercase tracking-wider">Pendientes</span>
            <i className="fas fa-hourglass-half text-amber-400"></i>
          </div>
          <p className="text-3xl font-bold text-amber-400">{status?.avisos_pendientes ?? 0}</p>
        </div>
        <div className="bg-agencia-card border border-agencia-border rounded-2xl p-5">
          <div className="flex items-center justify-between mb-3">
            <span className="text-xs text-agencia-muted uppercase tracking-wider">Cupo disponible</span>
            <i className="fas fa-layer-group text-blue-400"></i>
          </div>
          <p className="text-3xl font-bold text-blue-400">{esIlimitado ? '∞' : status?.cupo_disponible ?? 0}</p>
        </div>
      </div>

      {error && (
        <div id="error" className="mb-6 text-red-400 text-sm bg-red-500/10 border border-red-500/20 rounded-xl p-4">
          <i className="fas fa-exclamation-circle mr-2"></i><span id="errorText">{error}</span>
        </div>
      )}

      <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
        {avisos.map((aviso) => {
          const estado = estadoConfig[aviso.estado] || estadoConfig.pendiente_aprobacion;
          const foto = aviso.foto_principal
            ? `<img src="${aviso.foto_principal}" alt="${aviso.nombre_artistico}" className="w-full h-full object-cover" />`
            : null;
          return (
            <article
              key={aviso.id}
              className="bg-agencia-card border border-agencia-border rounded-2xl overflow-hidden hover:border-amber-500/40 transition-colors group"
            >
              <div className="relative aspect-4/3 overflow-hidden bg-[#1a1a24]">
                {aviso.foto_principal ? (
                  <img src={aviso.foto_principal} alt={aviso.nombre_artistico} className="w-full h-full object-cover" />
                ) : (
                  <div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-[#252538] to-[#1a1a2e]">
                    <i className="fas fa-user text-5xl text-agencia-border"></i>
                  </div>
                )}
                {/* Overlay con iconos de accion sobre la imagen */}
                <div className="absolute inset-0 bg-black/60 opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center gap-4">
                  <a
                    href={agenciaSlug ? `/agencias/${agenciaSlug}/escort-${aviso.id}` : `/agencia-aviso/${aviso.id}`}
                    className="w-11 h-11 rounded-full bg-white/20 hover:bg-amber-500/80 text-white flex items-center justify-center transition-all"
                    title="Ver"
                  >
                    <i className="fas fa-eye text-lg"></i>
                  </a>
                  <a
                    href={`/mi-agencia/avisos/editar/${aviso.id}`}
                    className="w-11 h-11 rounded-full bg-white/20 hover:bg-amber-500/80 text-white flex items-center justify-center transition-all"
                    title="Editar"
                  >
                    <i className="fas fa-edit text-lg"></i>
                  </a>
                  <button
                    onClick={() => eliminarAviso(aviso.id)}
                    className="w-11 h-11 rounded-full bg-white/20 hover:bg-red-500/80 text-white flex items-center justify-center transition-all"
                    title="Eliminar"
                  >
                    <i className="fas fa-trash text-lg"></i>
                  </button>
                </div>
                <div className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/90 to-transparent p-4 pt-10">
                  <h3 className="text-lg font-bold text-white">{aviso.nombre_artistico}</h3>
                </div>
              </div>
            </article>
          );
        })}
        {emptySlots.map((i) => (
          <article
            key={`empty-${i}`}
            className="bg-[#0f0f1a] border-2 border-dashed border-[#2a2a3e] rounded-2xl overflow-hidden flex flex-col items-center justify-center aspect-[4/3] cursor-pointer hover:border-amber-500 hover:bg-[#161626] transition-colors group"
            onClick={() => window.location.href = '/mi-agencia/avisos/nuevo'}
          >
            <div className="w-14 h-14 rounded-full bg-amber-500/10 border border-amber-500/20 flex items-center justify-center mb-3 group-hover:bg-amber-500/20 transition-colors">
              <i className="fas fa-plus text-amber-400 text-xl"></i>
            </div>
            <p className="text-xs text-amber-400 font-semibold">Agregar aviso</p>
            <p className="text-[10px] text-gray-500 mt-0.5">Cupo disponible</p>
          </article>
        ))}
        {avisos.length === 0 && emptySlots.length === 0 && (
          <div className="col-span-full bg-agencia-card border border-agencia-border rounded-2xl text-center py-14">
            <div className="w-16 h-16 mx-auto mb-4 rounded-full bg-amber-500/10 flex items-center justify-center">
              <i className="fas fa-file-alt text-amber-400 text-2xl"></i>
            </div>
            <h3 className="text-agencia-text font-semibold mb-2">Todavía no tienes avisos</h3>
            <p className="text-agencia-muted text-sm mb-4">Crea tu primer aviso con el mismo flujo de una escort.</p>
{puedeCrear && (
              <a href="/mi-agencia/avisos/nuevo" class="inline-flex items-center gap-2 text-amber-400 hover:text-amber-300 font-semibold">
                <i className="fas fa-plus"></i> Crear aviso
              </a>
            )}
          </div>
        )}
      </div>

      <ConfirmModal
        isOpen={deleteId !== null}
        title="Eliminar aviso"
        message="¿Eliminar este aviso permanentemente? Esta acción no se puede deshacer."
        confirmText="Eliminar"
        cancelText="Cancelar"
        variant="danger"
        onConfirm={confirmDelete}
        onCancel={() => setDeleteId(null)}
      />
    </div>
  );
}
