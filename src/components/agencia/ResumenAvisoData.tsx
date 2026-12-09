// src/components/agencia/ResumenAvisoData.tsx
import { useState, useEffect } from 'react';
import { Skeleton } from '../ui/Skeleton';
import { showToast } from '../ui/Toast';
import { sanitizeHtml } from '../../lib/sanitize';

interface ServicioRef {
  id: number;
  incluido: number;
}

interface Servicio {
  id: number;
  nombre: string;
  grupo: string;
  color: string;
  icono: string;
}

interface Foto {
  id: number;
  url: string;
  es_portada: number;
  orden: number;
}

interface OtroAviso {
  id: number;
  nombre_artistico: string;
  foto_principal: string | null;
  ciudad: string | null;
  estado: string;
}

interface AvisoData {
  id: number;
  nombre_artistico: string;
  edad: number | null;
  altura: number | null;
  peso: number | null;
  medidas: string | null;
  ciudad: string | null;
  nacionalidad: string | null;
  etnia: string | null;
  color_ojos: string | null;
  color_pelo: string | null;
  orientacion: string | null;
  estilo: string | null;
  whatsapp: string | null;
  telefono: string | null;
  descripcion_corta: string | null;
  descripcion_larga: string | null;
  servicios: ServicioRef[] | null;
  foto_principal: string | null;
  precio: number | string;
  estado: string;
  en_gira: number;
  gira_fecha_inicio: string | null;
  gira_fecha_fin: string | null;
  idiomas: unknown;
  privacidad: unknown;
  visitas_perfil: number;
  contactos_whatsapp: number;
  contactos_llamar: number;
  perfil_completo: number;
  creado_en: string | null;
  actualizado_en: string | null;
  motivo_rechazo: string | null;
  agencia: {
    id: number | null;
    nombre: string;
    slug: string;
    logo_url: string | null;
    descripcion: string | null;
    telefono: string | null;
    whatsapp: string | null;
    sitio_web: string | null;
    redes_sociales: string | null;
  };
  fotos: Foto[];
  otros_avisos: OtroAviso[];
}

interface AgenciaStatus {
  plan_nombre: string | null;
  plan_estado: string | null;
  cuenta_aprobada: number;
}

const ESTADO_META: Record<string, { label: string; className: string; icon: string }> = {
  activo: { label: 'Activo', className: 'bg-green-500/10 text-green-400 border-green-500/20', icon: 'fa-check-circle' },
  pausado: { label: 'Pausado', className: 'bg-blue-500/10 text-blue-400 border-blue-500/20', icon: 'fa-pause-circle' },
  pendiente_aprobacion: { label: 'Pendiente', className: 'bg-amber-500/10 text-amber-400 border-amber-500/20', icon: 'fa-clock' },
  rechazada: { label: 'Rechazado', className: 'bg-red-500/10 text-red-400 border-red-500/20', icon: 'fa-times-circle' },
  expirado: { label: 'Expirado', className: 'bg-red-500/10 text-red-400 border-red-500/20', icon: 'fa-exclamation-triangle' },
  cancelado: { label: 'Cancelado', className: 'bg-gray-500/10 text-gray-400 border-gray-500/20', icon: 'fa-ban' },
};

function formatPrecio(precio: number | string): string {
  const n = Number(precio);
  if (!Number.isFinite(n) || n <= 0) return '—';
  return '$' + n.toLocaleString('es-CL');
}

function formatFecha(fecha: string | null): string {
  if (!fecha) return '—';
  const d = new Date(fecha.replace(' ', 'T'));
  if (isNaN(d.getTime())) return '—';
  return d.toLocaleDateString('es-CL', { day: '2-digit', month: 'short', year: 'numeric' });
}

function getAvisoId(): number {
  if (typeof window === 'undefined') return 0;
  const match = window.location.pathname.match(/\/mi-agencia\/avisos\/resumen\/(\d+)/);
  if (match) return Number(match[1]);
  const queryId = new URLSearchParams(window.location.search).get('id');
  if (queryId && /^\d+$/.test(queryId)) return Number(queryId);
  return 0;
}

export default function ResumenAvisoData() {
  const [aviso, setAviso] = useState<AvisoData | null>(null);
  const [agenciaStatus, setAgenciaStatus] = useState<AgenciaStatus | null>(null);
  const [serviciosCatalogo, setServiciosCatalogo] = useState<Servicio[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [togglingEstado, setTogglingEstado] = useState(false);

  useEffect(() => {
    const id = getAvisoId();
    if (!id) {
      setError('Aviso no válido');
      setLoading(false);
      return;
    }

    const token = localStorage.getItem('agencia_token');
    if (!token) {
      window.location.href = '/login-agencia';
      return;
    }
    const headers = { 'Authorization': `Bearer ${token}` };

    Promise.all([
      fetch(`/api/agencias/aviso-individual.php?id=${id}`, { headers, cache: 'no-store' })
        .then(r => r.json())
        .catch(() => null),
      fetch('/api/agencias/micuenta-status.php', { headers, cache: 'no-store' })
        .then(r => r.json())
        .catch(() => null),
      fetch('/api/servicios.php?activos=1')
        .then(r => r.json())
        .catch(() => null),
    ])
      .then(([avisoRes, statusRes, serviciosRes]) => {
        if (avisoRes?.success && avisoRes.aviso) {
          setAviso(avisoRes.aviso);
        } else {
          setError(avisoRes?.error || 'No se pudo cargar el aviso');
        }
        if (statusRes?.success) {
          setAgenciaStatus({
            plan_nombre: statusRes.plan_nombre || null,
            plan_estado: statusRes.plan_estado || null,
            cuenta_aprobada: statusRes.agencia?.cuenta_aprobada ?? 0,
          });
        }
        if (serviciosRes?.success) {
          setServiciosCatalogo(serviciosRes.servicios || []);
        }
      })
      .finally(() => setLoading(false));
  }, []);

  const toggleEstado = async () => {
    if (!aviso || togglingEstado) return;
    if (aviso.estado !== 'activo' && aviso.estado !== 'pausado') return;
    setTogglingEstado(true);
    try {
      const nuevo = aviso.estado === 'activo' ? 'pausado' : 'activo';
      const token = localStorage.getItem('agencia_token') || '';
      const res = await fetch('/api/agencias/avisos/estado.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': `Bearer ${token}` },
        body: JSON.stringify({ id: aviso.id, estado: nuevo }),
      });
      const d = await res.json();
      if (d.success) {
        setAviso(prev => prev ? { ...prev, estado: nuevo } : prev);
        showToast(nuevo === 'activo' ? 'Aviso activado' : 'Aviso pausado', 'success');
      } else {
        showToast(d.error || 'Error al actualizar el estado', 'error');
      }
    } catch {
      showToast('Error de conexión', 'error');
    }
    setTogglingEstado(false);
  };

  const servicios = (aviso?.servicios || [])
    .map(ref => {
      const cat = serviciosCatalogo.find(s => s.id === ref.id);
      return cat ? { ...cat, incluido: ref.incluido } : null;
    })
    .filter((s): s is Servicio & { incluido: number } => !!s);
  const serviciosIncluidos = servicios.filter(s => s.incluido === 1);
  const serviciosAdicionales = servicios.filter(s => s.incluido === 0);

  if (error) {
    return (
      <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-10 text-center">
        <i className="fas fa-exclamation-triangle text-red-500 text-3xl mb-3"></i>
        <h2 className="text-white font-bold mb-1">No se pudo cargar el aviso</h2>
        <p className="text-gray-400 text-sm mb-5">{error}</p>
        <a href="/mi-agencia/avisos" className="inline-block px-6 py-2.5 bg-amber-500 hover:bg-amber-600 text-white rounded-xl font-medium transition-all">
          Volver a mis avisos
        </a>
      </div>
    );
  }

  const estadoMeta = aviso ? (ESTADO_META[aviso.estado] || ESTADO_META.pendiente_aprobacion) : null;
  const verAvisoHref = aviso ? `/agencias/${aviso.agencia.slug}/escort-${aviso.id}` : '#';
  const editarHref = aviso ? `/mi-agencia/avisos/editar/${aviso.id}` : '#';

  return (
    <div className="space-y-8">
      {/* Header */}
      <div className="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
        <div className="min-w-0">
          <p className="text-gray-500 text-xs uppercase tracking-widest mb-1">Resumen del aviso</p>
          <h1 className="text-3xl font-bold text-white flex items-center gap-2">
            {loading ? <Skeleton width={220} height={32} /> : (aviso?.nombre_artistico || 'Aviso')}
          </h1>
          {loading ? (
            <div className="flex items-center gap-3 mt-2">
              <Skeleton width={100} height={26} borderRadius={999} />
              <Skeleton width={120} height={14} />
            </div>
          ) : (
            <div className="flex flex-wrap items-center gap-3 mt-2">
              {estadoMeta && (
                <span className={`px-3 py-1 rounded-full text-sm font-medium border ${estadoMeta.className}`}>
                  <i className={`fas ${estadoMeta.icon} mr-1`}></i>{estadoMeta.label}
                </span>
              )}
              {aviso?.ciudad && (
                <span className="text-gray-500 text-sm"><i className="fas fa-map-marker-alt mr-1"></i>{aviso.ciudad}</span>
              )}
              <span className="text-gray-500 text-sm"><i className="fas fa-calendar-alt mr-1"></i>Creado {formatFecha(aviso?.creado_en ?? null)}</span>
            </div>
          )}
        </div>
        <div className="flex flex-wrap gap-3 flex-shrink-0">
          <a
            href={editarHref}
            className="inline-flex items-center gap-2 px-4 py-2.5 bg-[#252538] border border-gray-800 hover:border-amber-500/50 text-white rounded-xl text-sm font-medium transition-colors"
          >
            <i className="fas fa-user-edit text-amber-400"></i> Editar aviso
          </a>
          <a
            href={verAvisoHref}
            target="_blank"
            rel="noopener"
            className="inline-flex items-center gap-2 px-4 py-2.5 bg-gradient-to-r from-amber-500 to-orange-600 hover:from-amber-400 hover:to-orange-500 text-white rounded-xl text-sm font-medium shadow-lg shadow-amber-500/20 transition-all"
          >
            <i className="fas fa-external-link-alt"></i> Ver aviso público
          </a>
        </div>
      </div>

      {/* Badges */}
      <div className="flex flex-wrap items-center gap-3">
        {loading ? (
          <>
            <Skeleton width={120} height={24} borderRadius={8} />
            <Skeleton width={90} height={24} borderRadius={8} />
          </>
        ) : (
          <>
            {agenciaStatus?.plan_nombre && (
              <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-emerald-500/10 text-emerald-400 text-xs font-medium border border-emerald-500/20">
                <i className="fas fa-check-circle"></i> Plan agencia: {agenciaStatus.plan_nombre}
              </span>
            )}
            {agenciaStatus && (
              <span className={`inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-medium border ${
                agenciaStatus.cuenta_aprobada
                  ? 'bg-green-500/10 text-green-400 border-green-500/20'
                  : 'bg-amber-500/10 text-amber-400 border-amber-500/20'
              }`}>
                <i className="fas fa-building"></i> Cuenta {agenciaStatus.cuenta_aprobada ? 'aprobada' : 'pendiente'}
              </span>
            )}
            {aviso?.en_gira === 1 && (
              <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-purple-500/10 text-purple-400 text-xs font-medium border border-purple-500/20">
                <i className="fas fa-plane"></i> En gira
              </span>
            )}
            {aviso?.motivo_rechazo && (
              <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-red-500/10 text-red-400 text-xs font-medium border border-red-500/20">
                <i className="fas fa-info-circle"></i> Motivo: {aviso.motivo_rechazo}
              </span>
            )}
          </>
        )}
      </div>

      {/* Toggle activo/pausado */}
      {!loading && aviso && (aviso.estado === 'activo' || aviso.estado === 'pausado') && (
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5 flex items-center justify-between">
          <div className="flex items-center gap-3">
            <div className={`w-12 h-12 rounded-xl flex items-center justify-center text-xl transition-all duration-300 ${
              aviso.estado === 'activo' ? 'bg-green-500/20 text-green-400' : 'bg-gray-800 text-gray-600'
            }`}>
              <i className={`fas fa-eye${aviso.estado === 'activo' ? '' : '-slash'}`}></i>
            </div>
            <div>
              <p className="text-white font-semibold text-sm">Aviso visible</p>
              <p className="text-gray-500 text-xs mt-0.5">Muestra u oculta este aviso en el directorio</p>
            </div>
          </div>
          <button
            onClick={toggleEstado}
            disabled={togglingEstado}
            className="inline-flex items-center justify-center disabled:opacity-60"
            title={aviso.estado === 'activo' ? 'Pausar aviso' : 'Activar aviso'}
          >
            <i className={`fas text-3xl transition-colors ${
              aviso.estado === 'activo' ? 'fa-toggle-on text-green-400 hover:text-green-300' : 'fa-toggle-off text-gray-600 hover:text-gray-400'
            }`}></i>
          </button>
        </div>
      )}

      {/* Perfil completado */}
      {!loading && aviso && (
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
          <div className="flex items-center justify-between mb-2">
            <span className="text-gray-400 text-sm font-medium">Perfil completado</span>
            <span className="text-white text-sm font-bold">{aviso.perfil_completo}%</span>
          </div>
          <div className="h-2.5 bg-[#1a1a24] rounded-full overflow-hidden">
            <div className="h-full bg-gradient-to-r from-amber-600 to-amber-400 rounded-full transition-all duration-700" style={{ width: `${aviso.perfil_completo}%` }} />
          </div>
          {aviso.perfil_completo < 100 && (
            <p className="text-gray-600 text-xs mt-2"><i className="fas fa-info-circle mr-1"></i>Completa el perfil del aviso para aparecer mejor en el directorio</p>
          )}
        </div>
      )}

      {/* Stats grid */}
      <div className="grid grid-cols-2 sm:grid-cols-5 gap-4">
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
          <div className="flex items-center gap-2 mb-2">
            <i className="fas fa-eye text-blue-400"></i>
            <span className="text-gray-500 text-xs uppercase tracking-wider">Visitas</span>
          </div>
          <p className="text-2xl font-bold text-white">{loading ? <Skeleton width={60} height={28} /> : (aviso?.visitas_perfil || 0).toLocaleString()}</p>
          <p className="text-gray-600 text-xs mt-1">al perfil del aviso</p>
        </div>
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
          <div className="flex items-center gap-2 mb-2">
            <i className="fas fa-star text-yellow-400"></i>
            <span className="text-gray-500 text-xs uppercase tracking-wider">Valorización</span>
          </div>
          <p className="text-2xl font-bold text-white">{loading ? <Skeleton width={50} height={28} /> : '—'}</p>
          <p className="text-gray-600 text-xs mt-1">sin reseñas</p>
        </div>
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
          <div className="flex items-center gap-2 mb-2">
            <i className="fab fa-whatsapp text-green-400"></i>
            <span className="text-gray-500 text-xs uppercase tracking-wider">Mensajes</span>
          </div>
          <p className="text-2xl font-bold text-white">{loading ? <Skeleton width={40} height={28} /> : (aviso?.contactos_whatsapp ?? 0).toLocaleString()}</p>
          <p className="text-gray-600 text-xs mt-1">clics recibidos</p>
        </div>
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
          <div className="flex items-center gap-2 mb-2">
            <i className="fas fa-phone-alt text-red-400"></i>
            <span className="text-gray-500 text-xs uppercase tracking-wider">Llamadas</span>
          </div>
          <p className="text-2xl font-bold text-white">{loading ? <Skeleton width={40} height={28} /> : (aviso?.contactos_llamar ?? 0).toLocaleString()}</p>
          <p className="text-gray-600 text-xs mt-1">clics recibidos</p>
        </div>
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
          <div className="flex items-center gap-2 mb-2">
            <i className="fas fa-user-check text-purple-400"></i>
            <span className="text-gray-500 text-xs uppercase tracking-wider">Perfil</span>
          </div>
          <p className="text-2xl font-bold text-white">{loading ? <Skeleton width={40} height={28} /> : `${aviso?.perfil_completo ?? 0}%`}</p>
          <p className="text-gray-600 text-xs mt-1">completado</p>
        </div>
      </div>

      {/* Detalles */}
      <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
        <h2 className="text-white font-bold mb-4 flex items-center gap-2">
          <i className="fas fa-id-card text-amber-400"></i> Detalles del aviso
        </h2>
        <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4">
          {[
            { label: 'Edad', value: aviso?.edad ? `${aviso.edad} años` : '—' },
            { label: 'Altura', value: aviso?.altura ? `${aviso.altura} cm` : '—' },
            { label: 'Peso', value: aviso?.peso ? `${aviso.peso} kg` : '—' },
            { label: 'Medidas', value: aviso?.medidas || '—' },
            { label: 'Ciudad', value: aviso?.ciudad || '—' },
            { label: 'Nacionalidad', value: aviso?.nacionalidad || '—' },
            { label: 'Etnia', value: aviso?.etnia || '—' },
            { label: 'Color de ojos', value: aviso?.color_ojos || '—' },
            { label: 'Color de pelo', value: aviso?.color_pelo || '—' },
            { label: 'Orientación', value: aviso?.orientacion || '—' },
            { label: 'Estilo', value: aviso?.estilo || '—' },
            { label: 'Tarifa', value: formatPrecio(aviso?.precio ?? 0) },
          ].map(item => (
            <div key={item.label} className="bg-[#1a1a24] border border-gray-800/60 rounded-xl p-3">
              <p className="text-[10px] text-gray-500 uppercase tracking-wider mb-1">{item.label}</p>
              {loading ? <Skeleton width={70} height={16} /> : <p className="text-sm text-white truncate">{item.value}</p>}
            </div>
          ))}
        </div>
      </div>

      {/* Contacto y gira */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
          <h2 className="text-white font-bold mb-4 flex items-center gap-2">
            <i className="fas fa-address-book text-amber-400"></i> Contacto
          </h2>
          <div className="space-y-3">
            <div className="flex items-center gap-3">
              <span className="w-9 h-9 rounded-lg bg-green-500/10 text-green-400 flex items-center justify-center"><i className="fab fa-whatsapp"></i></span>
              <div className="min-w-0">
                <p className="text-[10px] text-gray-500 uppercase tracking-wider">WhatsApp</p>
                <p className="text-sm text-white truncate">{loading ? <Skeleton width={120} height={16} /> : (aviso?.whatsapp || '—')}</p>
              </div>
            </div>
            <div className="flex items-center gap-3">
              <span className="w-9 h-9 rounded-lg bg-red-500/10 text-red-400 flex items-center justify-center"><i className="fas fa-phone"></i></span>
              <div className="min-w-0">
                <p className="text-[10px] text-gray-500 uppercase tracking-wider">Teléfono</p>
                <p className="text-sm text-white truncate">{loading ? <Skeleton width={120} height={16} /> : (aviso?.telefono || '—')}</p>
              </div>
            </div>
          </div>
        </div>

        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
          <h2 className="text-white font-bold mb-4 flex items-center gap-2">
            <i className="fas fa-plane text-amber-400"></i> Gira
          </h2>
          {loading ? (
            <Skeleton width={160} height={16} />
          ) : aviso?.en_gira === 1 ? (
            <p className="text-sm text-white">
              <i className="fas fa-map-marker-alt text-purple-400 mr-1"></i>
              Del {formatFecha(aviso.gira_fecha_inicio)} al {formatFecha(aviso.gira_fecha_fin)}
            </p>
          ) : (
            <p className="text-sm text-gray-500">Este aviso no está en gira.</p>
          )}
          {!loading && aviso && (
            <p className="text-xs text-gray-600 mt-3">Última actualización: {formatFecha(aviso.actualizado_en)}</p>
          )}
        </div>
      </div>

      {/* Descripción */}
      <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
        <h2 className="text-white font-bold mb-4 flex items-center gap-2">
          <i className="fas fa-align-left text-amber-400"></i> Descripción
        </h2>
        {loading ? (
          <div className="space-y-2">
            <Skeleton width="100%" height={14} />
            <Skeleton width="90%" height={14} />
            <Skeleton width="75%" height={14} />
          </div>
        ) : aviso?.descripcion_larga || aviso?.descripcion_corta ? (
          <div
            className="text-sm text-gray-300 leading-relaxed prose-invert max-w-none"
            dangerouslySetInnerHTML={{ __html: sanitizeHtml(aviso.descripcion_larga || aviso.descripcion_corta || '') }}
          />
        ) : (
          <p className="text-sm text-gray-500">Sin descripción registrada.</p>
        )}
      </div>

      {/* Servicios */}
      <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
        <h2 className="text-white font-bold mb-4 flex items-center gap-2">
          <i className="fas fa-concierge-bell text-amber-400"></i> Servicios
        </h2>
        {loading ? (
          <div className="flex flex-wrap gap-2">
            <Skeleton width={90} height={28} borderRadius={8} />
            <Skeleton width={110} height={28} borderRadius={8} />
            <Skeleton width={80} height={28} borderRadius={8} />
          </div>
        ) : servicios.length === 0 ? (
          <p className="text-sm text-gray-500">Sin servicios registrados.</p>
        ) : (
          <div className="space-y-4">
            {serviciosIncluidos.length > 0 && (
              <div>
                <p className="text-[10px] text-gray-500 uppercase tracking-wider mb-2">Incluidos</p>
                <div className="flex flex-wrap gap-2">
                  {serviciosIncluidos.map(s => (
                    <span key={s.id} className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-emerald-500/10 text-emerald-400 text-xs font-medium border border-emerald-500/20">
                      {s.icono && <i className={`fas ${s.icono}`}></i>} {s.nombre}
                    </span>
                  ))}
                </div>
              </div>
            )}
            {serviciosAdicionales.length > 0 && (
              <div>
                <p className="text-[10px] text-gray-500 uppercase tracking-wider mb-2">Adicionales</p>
                <div className="flex flex-wrap gap-2">
                  {serviciosAdicionales.map(s => (
                    <span key={s.id} className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-amber-500/10 text-amber-400 text-xs font-medium border border-amber-500/20">
                      {s.icono && <i className={`fas ${s.icono}`}></i>} {s.nombre}
                    </span>
                  ))}
                </div>
              </div>
            )}
          </div>
        )}
      </div>

      {/* Fotos */}
      <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
        <div className="flex items-center justify-between mb-4">
          <h2 className="text-white font-bold flex items-center gap-2">
            <i className="fas fa-images text-amber-400"></i> Fotos
          </h2>
          {!loading && <span className="text-xs text-gray-500">{aviso?.fotos.length || 0} foto(s)</span>}
        </div>
        {loading ? (
          <div className="grid grid-cols-3 sm:grid-cols-5 gap-3">
            {[1, 2, 3].map(i => <Skeleton key={i} height={96} borderRadius={12} />)}
          </div>
        ) : aviso && aviso.fotos.length > 0 ? (
          <div className="grid grid-cols-3 sm:grid-cols-5 gap-3">
            {aviso.fotos.map(f => (
              <a key={f.id} href={verAvisoHref} target="_blank" rel="noopener" className="relative group block rounded-xl overflow-hidden border border-gray-800 bg-[#1a1a24]">
                <img src={f.url} alt="" className="w-full h-24 object-cover group-hover:opacity-80 transition-opacity" loading="lazy" />
                {f.es_portada === 1 && (
                  <span className="absolute top-1.5 left-1.5 px-2 py-0.5 rounded bg-amber-500/90 text-white text-[9px] font-bold uppercase">Portada</span>
                )}
              </a>
            ))}
          </div>
        ) : (
          <p className="text-sm text-gray-500">Sin fotos subidas.</p>
        )}
      </div>

      {/* Agencia + otros avisos */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
          <h2 className="text-white font-bold mb-4 flex items-center gap-2">
            <i className="fas fa-building text-amber-400"></i> Agencia
          </h2>
          {loading ? (
            <div className="flex items-center gap-3">
              <Skeleton circle width={48} height={48} />
              <div className="space-y-1"><Skeleton width={120} height={16} /><Skeleton width={80} height={12} /></div>
            </div>
          ) : aviso ? (
            <div className="flex items-center gap-3">
              <div className="w-12 h-12 rounded-full overflow-hidden bg-[#1a1a24] flex items-center justify-center flex-shrink-0">
                {aviso.agencia.logo_url
                  ? <img src={aviso.agencia.logo_url} alt={aviso.agencia.nombre} className="w-full h-full object-cover" />
                  : <i className="fas fa-building text-amber-400"></i>}
              </div>
              <div className="min-w-0">
                <a href={`/agencias/${aviso.agencia.slug}`} target="_blank" rel="noopener" className="text-white font-semibold truncate hover:text-amber-400 transition-colors block">
                  {aviso.agencia.nombre}
                </a>
                <p className="text-xs text-gray-500 truncate">{aviso.agencia.descripcion || 'Agencia'}</p>
              </div>
            </div>
          ) : null}
        </div>

        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
          <h2 className="text-white font-bold mb-4 flex items-center gap-2">
            <i className="fas fa-layer-group text-amber-400"></i> Otros avisos de la agencia
          </h2>
          {loading ? (
            <div className="space-y-2">
              <Skeleton width="100%" height={40} borderRadius={8} />
              <Skeleton width="100%" height={40} borderRadius={8} />
            </div>
          ) : aviso && aviso.otros_avisos.length > 0 ? (
            <div className="space-y-2">
              {aviso.otros_avisos.map(o => (
                <a key={o.id} href={`/agencias/${aviso.agencia.slug}/escort-${o.id}`} className="flex items-center gap-3 p-2 rounded-lg hover:bg-[#1a1a24] transition-colors">
                  <div className="w-10 h-10 rounded-lg overflow-hidden bg-[#1a1a24] flex-shrink-0 flex items-center justify-center">
                    {o.foto_principal
                      ? <img src={o.foto_principal} alt={o.nombre_artistico} className="w-full h-full object-cover" />
                      : <i className="fas fa-user text-gray-600"></i>}
                  </div>
                  <div className="min-w-0">
                    <p className="text-sm text-white truncate">{o.nombre_artistico}</p>
                    <p className="text-xs text-gray-500 truncate">{o.ciudad || 'Sin ciudad'}</p>
                  </div>
                </a>
              ))}
            </div>
          ) : (
            <p className="text-sm text-gray-500">Sin otros avisos activos.</p>
          )}
        </div>
      </div>

    </div>
  );
}
