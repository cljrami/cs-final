import { useCallback, useEffect, useState } from 'react';
import { getNegocioToken } from '../../lib/negocioAuth';

function formatFecha(value?: string | null): string {
  if (!value) return '—';
  const normalized = value.includes('T') ? value : value.replace(' ', 'T');
  const d = new Date(normalized);
  if (Number.isNaN(d.getTime())) return '—';
  return d.toLocaleDateString('es-CL', { day: '2-digit', month: 'short', year: 'numeric' });
}

interface Plan {
  id: number;
  nombre: string;
  duracion_dias: number;
  precio: number;
  destacada: number;
  activo: number;
  creado_en: string;
}

interface MiPlanState {
  tiene_anuncio: boolean;
  tiene_plan: boolean;
  anuncio_id?: number;
  nombre_negocio?: string;
  estado?: string;
  expirado?: boolean;
  puede_cambiar_plan?: boolean;
  puede_gestionar_anuncio?: boolean;
  plan?: {
    id: number | null;
    nombre: string | null;
    duracion_dias: number | null;
    precio: number | null;
    destacada: number;
  };
  fecha_expiracion?: string | null;
  plan_estado_pago?: string | null;
  plan_comprobante_url?: string | null;
  plan_solicitado_en?: string | null;
  plan_aprobado_en?: string | null;
  mensaje?: string;
}

type EstadoPago = 'pendiente_comprobante' | 'comprobante_subido' | 'aprobado' | 'rechazado' | null;

export default function MiPlanNegocio() {
  const [state, setState] = useState<MiPlanState | null>(null);
  const [planes, setPlanes] = useState<Plan[]>([]);
  const [selectedPlan, setSelectedPlan] = useState<number | null>(null);
  const [loading, setLoading] = useState(true);
  const [solicitando, setSolicitando] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const getAuthHeaders = (): Record<string, string> => ({
    'Content-Type': 'application/json',
    Authorization: `Bearer ${getNegocioToken()}`,
  });

  const fetchMiPlan = useCallback(async () => {
    try {
      const res = await fetch('/api/directorio/mi-plan.php', { headers: getAuthHeaders() });
      const data = await res.json();
      if (data.success) {
        setState(data);
        if (data.plan?.id && !data.plan_estado_pago) setSelectedPlan(data.plan.id);
      } else if (data.error) {
        setError(data.error);
      }
    } catch {
      setError('Error de conexión');
    } finally {
      setLoading(false);
    }
  }, []);

  const fetchPlanes = useCallback(async () => {
    try {
      const res = await fetch('/api/directorio/planes.php', { headers: getAuthHeaders() });
      const data = await res.json();
      if (data.success) setPlanes(data.planes);
    } catch {
      // silencioso
    }
  }, []);

  useEffect(() => {
    fetchMiPlan();
    fetchPlanes();
  }, [fetchMiPlan, fetchPlanes]);

  const planData = selectedPlan ? planes.find((p) => p.id === selectedPlan) ?? null : null;
  const puedeCambiar = state?.puede_cambiar_plan ?? false;
  const planActivo = state?.plan?.id && !state.expirado;
  const estadoPago: EstadoPago = (state?.plan_estado_pago as EstadoPago) ?? null;

  const tienePlanSeleccionado = state?.tiene_plan ?? false;
  const puedeGestionarAnuncio = state?.puede_gestionar_anuncio ?? false;

  const togglePlan = (planId: number) => {
    if (!puedeCambiar) return;
    setSelectedPlan((prev) => (prev === planId ? null : planId));
    setError('');
    setSuccess('');
  };

  const confirmarPlan = async () => {
    if (!selectedPlan || !planData) return;
    setSolicitando(true);
    setError('');
    setSuccess('');
    try {
      const res = await fetch('/api/directorio/seleccionar-plan.php', {
        method: 'POST',
        headers: getAuthHeaders(),
        body: JSON.stringify({ plan_id: selectedPlan }),
      });
      const data = await res.json();
      if (data.success) {
        setSuccess(data.message);
        setSelectedPlan(null);
        setTimeout(() => {
          fetchMiPlan();
          setSuccess('');
        }, 1500);
      } else {
        setError(data.error || 'Error al seleccionar plan');
      }
    } catch {
      setError('Error de conexión');
    } finally {
      setSolicitando(false);
    }
  };

  const subirComprobante = async (files: FileList | null) => {
    if (!files || files.length === 0) return;
    const file = files[0];
    setUploading(true);
    setError('');
    setSuccess('');
    try {
      const datos = new FormData();
      datos.append('comprobante', file);
      const res = await fetch('/api/directorio/subir-comprobante-plan.php', {
        method: 'POST',
        headers: { Authorization: `Bearer ${getNegocioToken()}` },
        body: datos,
      });
      const data = await res.json();
      if (data.success) {
        setSuccess(data.message);
        setTimeout(() => {
          fetchMiPlan();
          setSuccess('');
        }, 1500);
      } else {
        setError(data.error || 'Error al subir comprobante');
      }
    } catch {
      setError('Error de conexión');
    } finally {
      setUploading(false);
    }
  };

  if (loading) {
    return (
      <div className="flex items-center justify-center min-h-[50vh]">
        <div className="flex flex-col items-center gap-3">
          <i className="fas fa-circle-notch fa-spin text-3xl text-red-500" />
          <p className="text-gray-400 text-sm">Cargando plan...</p>
        </div>
      </div>
    );
  }

  if (!state) {
    return (
      <div className="max-w-2xl mx-auto text-center py-12">
        <div className="w-16 h-16 mx-auto mb-4 rounded-2xl bg-red-500/10 flex items-center justify-center">
          <i className="fas fa-exclamation-triangle text-red-400 text-2xl" />
        </div>
        <h2 className="text-xl font-bold text-white mb-2">Error al cargar el plan</h2>
        <a href="/directorio/panel" className="inline-flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-red-500 to-red-600 text-white rounded-xl font-bold hover:opacity-90 transition-all">
          <i className="fas fa-bullhorn" /> Ir a Mi Panel
        </a>
      </div>
    );
  }

  const precioStr = planData?.precio > 0 ? `$${planData.precio.toLocaleString()}` : 'Gratis';
  const diasStr = planData?.duracion_dias ?? 0;

  return (
    <div className="space-y-8">
      <div>
        <h1 className="text-3xl font-bold text-white flex items-center gap-3">
          <i className="fas fa-credit-card text-red-500"></i> Mi Plan
        </h1>
        <p className="text-gray-400 mt-1">
          {estadoPago === 'aprobado'
            ? 'Tu plan está aprobado. Ya puedes crear y gestionar tu anuncio.'
            : estadoPago === 'rechazado'
              ? 'Tu plan fue rechazado. Selecciona un nuevo plan y vuelve a subir el comprobante.'
              : estadoPago === 'comprobante_subido'
                ? 'Tu comprobante fue subido. Espera a que un administrador apruebe tu plan.'
                : estadoPago === 'pendiente_comprobante'
                  ? 'Selecciona un plan y sube el comprobante de pago para continuar.'
                  : 'Selecciona el plan para tu negocio del directorio.'}
        </p>
      </div>

      {error && (
        <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl flex items-center gap-2">
          <i className="fas fa-exclamation-triangle" /> {error}
        </div>
      )}
      {success && (
        <div className="bg-green-500/10 border border-green-500/30 text-green-400 px-4 py-3 rounded-xl flex items-center gap-2">
          <i className="fas fa-check-circle" /> {success}
        </div>
      )}

      {/* Estado actual del plan */}
      {tienePlanSeleccionado && state.plan && (
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-6">
          <div className="flex items-center justify-between mb-4">
            <div className="flex items-center gap-2">
              <i className={`fas ${estadoPago === 'aprobado' ? 'fa-circle-check text-green-400' : estadoPago === 'rechazado' ? 'fa-times text-red-400' : 'fa-clock text-amber-400'}`} />
              <h2 className="text-white font-bold">Plan actual</h2>
            </div>
            <span className={`text-xs font-bold px-2 py-1 rounded-full ${
              estadoPago === 'aprobado' ? 'bg-green-500/20 text-green-400' :
              estadoPago === 'rechazado' ? 'bg-red-500/20 text-red-400' :
              'bg-gray-600/20 text-gray-400'
            }`}>
              {estadoPago === 'aprobado' ? 'Aprobado' : estadoPago === 'rechazado' ? 'Rechazado' : estadoPago === 'comprobante_subido' ? 'Pendiente de aprobación' : 'Pendiente de comprobante'}
            </span>
          </div>
          <div className="grid sm:grid-cols-3 gap-4">
            <div className="rounded-xl bg-[#0a0a0f] border border-negocio-border p-4">
              <div className="text-xs uppercase tracking-wider text-negocio-muted mb-1">Plan</div>
              <div className="text-lg font-semibold text-white">{state.plan.nombre}</div>
            </div>
            <div className="rounded-xl bg-[#0a0a0f] border border-negocio-border p-4">
              <div className="text-xs uppercase tracking-wider text-negocio-muted mb-1">Duración</div>
              <div className="text-lg font-semibold text-white">{state.plan.duracion_dias} días</div>
            </div>
            <div className="rounded-xl bg-[#0a0a0f] border border-negocio-border p-4">
              <div className="text-xs uppercase tracking-wider text-negocio-muted mb-1">Precio</div>
              <div className="text-lg font-semibold text-white">{precioStr}</div>
            </div>
          </div>
          <div className="grid sm:grid-cols-2 gap-4 mt-4">
            <div className="rounded-xl bg-[#0a0a0f] border border-negocio-border p-4">
              <div className="text-xs uppercase tracking-wider text-negocio-muted mb-1">Fecha de inicio</div>
              <div className="text-lg font-semibold text-white">{formatFecha(state.plan_solicitado_en || state.plan_aprobado_en)}</div>
            </div>
            <div className="rounded-xl bg-[#0a0a0f] border border-negocio-border p-4">
              <div className="text-xs uppercase tracking-wider text-negocio-muted mb-1">Fecha de expiración</div>
              <div className="text-lg font-semibold text-white">{formatFecha(state.fecha_expiracion)}</div>
            </div>
          </div>
          {estadoPago === 'pendiente_comprobante' && (
            <div className="mt-4 p-4 rounded-xl bg-amber-500/10 border border-amber-500/20 text-amber-300 text-sm">
              <i className="fas fa-info-circle mr-2" />
              Sube el comprobante de pago para continuar.
            </div>
          )}
          {estadoPago === 'comprobante_subido' && (
            <div className="mt-4 p-4 rounded-xl bg-blue-500/10 border border-blue-500/20 text-blue-300 text-sm">
              <i className="fas fa-info-circle mr-2" />
              Comprobante subido. Un administrador revisará tu solicitud.
            </div>
          )}
          {estadoPago === 'rechazado' && (
            <div className="mt-4 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-300 text-sm">
              <i className="fas fa-exclamation-triangle mr-2" />
              Plan rechazado. Selecciona un nuevo plan y sube un comprobante nuevo.
            </div>
          )}
        </div>
      )}

      {/* Paso 1: Seleccionar plan (solo si no hay plan aprobado y se puede cambiar) */}
      {!puedeGestionarAnuncio && puedeCambiar && planes.length > 0 && (
        <div>
          <h2 className="text-lg font-bold text-white mb-4 flex items-center gap-2">
            <i className="fas fa-list-ul text-red-400" /> Seleccionar plan
          </h2>
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            {planes.map((plan) => {
              const isSelected = selectedPlan === plan.id;
              const isBlocked = planActivo && puedeCambiar === false;
              return (
                <div
                  key={plan.id}
                  onClick={isBlocked ? undefined : () => togglePlan(plan.id)}
                  className={`relative bg-[#13131a] border rounded-2xl p-6 transition-all cursor-pointer ${isBlocked
                    ? 'border-gray-600/50 opacity-60 cursor-not-allowed'
                    : selectedPlan === plan.id
                      ? 'border-red-500 shadow-lg shadow-red-500/10'
                      : 'border-negocio-border hover:border-gray-600 hover:shadow-lg'}`}
                >
                  <div className="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-medium mb-4" style={{
                    backgroundColor: '#f59e0b15',
                    color: '#f59e0b',
                    border: '1px solid #f59e0b30',
                  }}>
                    <span className="w-2 h-2 rounded-full" style={{ backgroundColor: '#f59e0b' }} />
                    {plan.destacada ? 'Destacado' : 'Estándar'}
                  </div>
                  <h3 className="text-xl font-bold text-white mb-1">{plan.nombre}</h3>
                  <div className="mb-4">
                    <span className="text-2xl font-bold text-white">{plan.precio > 0 ? `$${plan.precio.toLocaleString()}` : 'Gratis'}</span>
                    <span className="text-gray-500 text-sm ml-1">CLP</span>
                  </div>
                  <div className="flex items-center gap-2 text-sm text-gray-400 mb-4 bg-[#1a1a2e] rounded-xl px-3 py-2 w-fit">
                    <i className="fas fa-calendar-alt text-gray-400" />
                    <span>{plan.duracion_dias} días de publicación</span>
                  </div>
                  {isSelected && (
                    <div className="absolute top-4 right-4 w-8 h-8 bg-red-500 rounded-full flex items-center justify-center shadow-lg shadow-red-500/30">
                      <i className="fas fa-check text-white text-sm" />
                    </div>
                  )}
                </div>
              );
            })}
          </div>
          {selectedPlan && planData && (
            <div className="mt-6 bg-[#13131a] border border-gray-800 rounded-2xl p-6">
              <div className="flex items-center justify-between mb-4">
                <div className="flex items-center gap-3">
                  <div className="w-10 h-10 bg-red-500/10 rounded-xl flex items-center justify-center">
                    <i className="fas fa-paper-plane text-red-400"></i>
                  </div>
                  <div>
                    <h2 className="text-white font-bold">Plan seleccionado</h2>
                    <p className="text-gray-500 text-xs">
                      {planData.nombre} — {planData.duracion_dias} días — {precioStr}
                    </p>
                  </div>
                  <button onClick={() => setSelectedPlan(null)} className="text-gray-500 hover:text-white transition-colors text-sm">
                    <i className="fas fa-times" /> Cambiar
                  </button>
                </div>
              </div>
              <button
                onClick={confirmarPlan}
                disabled={solicitando || !puedeCambiar}
                className={`w-full py-3 rounded-xl font-semibold transition-all flex items-center justify-center gap-2 ${solicitando || !puedeCambiar ? 'bg-gray-800 text-gray-500 cursor-not-allowed' : 'bg-red-500 hover:bg-red-400 text-white shadow-lg shadow-red-500/20'}`}
              >
                {solicitando ? (
                  <>
                    <i className="fas fa-circle-notch fa-spin" /> Procesando...
                  </>
                ) : (
                  <>
                    <i className="fas fa-paper-plane" />
                    {planData.precio === 0 ? 'Seleccionar Gratis' : 'Seleccionar Plan'}
                  </>
                )}
              </button>
            </div>
          )}
        </div>
      )}

      {/* Paso 2: Subir comprobante (solo si plan pendiente de comprobante) */}
      {estadoPago === 'pendiente_comprobante' && state.plan && (
        <div>
          <h2 className="text-lg font-bold text-white mb-4 flex items-center gap-2">
            <i className="fas fa-file-invoice text-amber-400" /> Comprobante de pago
          </h2>
          <p className="text-gray-400 text-sm mb-6">
            Sube una foto o PDF del comprobante de transferencia/depósito. El administrador lo revisará antes de aprobar tu plan.
          </p>
          <div className="border-2 border-dashed border-negocio-border rounded-2xl p-8 text-center bg-[#0a0a0f]/50 hover:bg-[#0a0a0f] transition-colors cursor-pointer relative group">
            <input type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" className="absolute inset-0 w-full h-full opacity-0 cursor-pointer" onChange={(e) => subirComprobante(e.target.files)} />
            <div className="flex flex-col items-center gap-2">
              <i className="fas fa-cloud-upload-alt text-3xl text-gray-500 group-hover:text-red-400 transition-colors" />
              <span className="text-gray-400">Haz clic para subir el comprobante</span>
              <span className="text-xs text-negocio-muted">JPG, PNG, WEBP o PDF · Máx. 5 MB</span>
            </div>
          </div>
          {uploading && (
            <div className="mt-4 flex items-center gap-2 text-sm text-gray-400">
              <i className="fas fa-circle-notch fa-spin text-amber-400" />
              <span>Subiendo...</span>
            </div>
          )}
        </div>
      )}

      {/* Paso 3: Plan aprobado → CTA crear anuncio */}
      {estadoPago === 'aprobado' && (
        <div className="bg-[#13131a] border border-green-500/30 rounded-2xl p-6 text-center">
          <div className="w-12 h-12 mx-auto mb-4 rounded-full bg-green-500/20 flex items-center justify-center">
            <i className="fas fa-circle-check text-green-400 text-xl" />
          </div>
          <h2 className="text-xl font-bold text-white mb-2">¡Plan aprobado!</h2>
          <p className="text-gray-400 text-sm mb-6">
            {state.tiene_anuncio && state.anuncio_id ? (
              <>Ya tienes un anuncio creado.</>
            ) : (
              <>Tu plan <strong>{state.plan?.nombre}</strong> ha sido aprobado. Ya puedes crear tu anuncio en el directorio.</>
            )}
          </p>
<a href="/directorio/registro-anuncio?editar=1" className="inline-flex items-center justify-center gap-2 bg-gradient-to-r from-green-500 to-green-600 text-white px-8 py-3 rounded-xl font-bold hover:opacity-90 transition-all">
  <i className="fas fa-plus-circle" />
  {state.tiene_anuncio && state.anuncio_id ? "Editar mi anuncio" : "Crear mi anuncio"}
</a>
        </div>
      )}

      {/* Plan activo pero no se puede cambiar */}
      {planActivo && puedeCambiar === false && estadoPago !== 'aprobado' && (
        <div className="bg-amber-500/10 border border-amber-500/30 text-amber-400 px-4 py-3 rounded-xl flex items-center gap-2">
          <i className="fas fa-lock" /> Plan activo <strong>{state.plan?.nombre}</strong>. Podrás seleccionar otro cuando venza.
        </div>
      )}
    </div>
  );
}
