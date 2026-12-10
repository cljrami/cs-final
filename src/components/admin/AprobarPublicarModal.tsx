import { useEffect, useState } from 'react';
import { adminFileUrl } from '../../lib/fileUrl';

interface CheckItem {
  key: string;
  label: string;
  ok: boolean;
  detalle?: string;
}

interface EstadoPublicacion {
  listo: boolean;
  faltantes: string[];
  checks: CheckItem[];
  fotos_count: number;
  servicios_count: number;
  suscripcion: {
    id: number;
    estado: string;
    plan_nombre: string;
    precio: number;
    duracion_dias: number;
  } | null;
  pago_pendiente: boolean;
  comprobante_url: string | null;
}

interface Props {
  escortId: number;
  escortNombre?: string;
  onClose: () => void;
  onSuccess: () => void;
}

export default function AprobarPublicarModal({ escortId, escortNombre, onClose, onSuccess }: Props) {
  const [estado, setEstado] = useState<EstadoPublicacion | null>(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const authHeaders = () => ({
    'Content-Type': 'application/json',
    Authorization: `Bearer ${localStorage.getItem('admin_token') || ''}`,
  });

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        const res = await fetch(`/api/admin/aprobar-publicar.php?escort_id=${escortId}`, { headers: authHeaders() });
        const data = await res.json();
        if (cancelled) return;
        if (data.success && data.estado) {
          setEstado(data.estado);
        } else {
          setError(data.error || 'Error al cargar el estado del perfil');
        }
      } catch {
        if (!cancelled) setError('Error de conexión');
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => { cancelled = true; };
  }, [escortId]);

  const confirmar = async () => {
    setSaving(true);
    setError('');
    try {
      const res = await fetch('/api/admin/aprobar-publicar.php', {
        method: 'POST',
        headers: authHeaders(),
        body: JSON.stringify({ escort_id: escortId }),
      });
      const data = await res.json();
      if (data.success) {
        window.dispatchEvent(new Event('counts-refresh'));
        onSuccess();
        return;
      }
      if (Array.isArray(data.faltantes) && data.faltantes.length > 0) {
        setError(`Perfil incompleto: falta ${data.faltantes.join(', ')}.`);
        if (Array.isArray(data.checks)) {
          setEstado((prev) => (prev ? { ...prev, checks: data.checks, faltantes: data.faltantes, listo: false } : prev));
        }
        return;
      }
      setError(data.error || 'Error al aprobar y publicar');
    } catch {
      setError('Error de conexión');
    } finally {
      setSaving(false);
    }
  };

  const listo = !!estado?.listo;

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => !saving && onClose()}>
      <div
        className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-md max-h-[90vh] overflow-y-auto"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between p-6 border-b border-[#2a2a3e]">
          <h3 className="text-lg font-semibold text-white">
            <i className="fas fa-rocket mr-2 text-red-400"></i>
            Aprobar y publicar
          </h3>
          <button onClick={() => !saving && onClose()} className="text-gray-400 hover:text-white transition-colors" aria-label="Cerrar">
            <i className="fas fa-times"></i>
          </button>
        </div>

        <div className="p-6 space-y-5">
          <p className="text-sm text-gray-400">
            {escortNombre ? <>Escort: <span className="text-white font-medium">{escortNombre}</span> · </> : null}
            Solo se puede publicar si su suscripción ya fue aprobada en Suscripciones, el perfil está completo y tiene al menos 1 foto.
          </p>

          {loading ? (
            <div className="text-center py-6"><i className="fas fa-circle-notch fa-spin text-2xl text-gray-400" /></div>
          ) : error && !estado ? (
            <div className="bg-red-500/10 border border-red-500/20 rounded-lg px-3 py-2 text-red-400 text-sm">{error}</div>
          ) : estado ? (
            <>
              <div className="space-y-2">
                {estado.checks.map((c) => (
                  <div key={c.key} className="flex items-center gap-2 text-sm">
                    <i className={`fas ${c.ok ? 'fa-check-circle text-green-400' : 'fa-times-circle text-red-400'}`}></i>
                    <span className={c.ok ? 'text-gray-200' : 'text-red-300'}>{c.label}</span>
                    {c.detalle && <span className="text-gray-500 text-xs">({c.detalle})</span>}
                  </div>
                ))}
              </div>

              <div className="bg-[#252538] rounded-lg p-4 text-sm space-y-1">
                {estado.suscripcion ? (
                  <>
                    <p className="text-gray-300">
                      Plan: <span className="text-white font-medium">{estado.suscripcion.plan_nombre}</span>
                      {' · '}${Number(estado.suscripcion.precio).toLocaleString('es-CL')}
                      {' · '}{estado.suscripcion.duracion_dias} días
                    </p>
                    <p className="text-gray-400 text-xs">Estado suscripción: {estado.suscripcion.estado}</p>
                    {estado.pago_pendiente && (
                      <p className="text-amber-400 text-xs">Pago pendiente: se marcará completado al aprobar.</p>
                    )}
                    {estado.comprobante_url && (
                      <a
                        href={adminFileUrl(estado.comprobante_url)}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="text-red-400 hover:text-red-300 text-xs font-medium inline-flex items-center gap-1"
                      >
                        <i className="fas fa-file-invoice"></i> Ver comprobante
                      </a>
                    )}
                  </>
                ) : (
                  <p className="text-red-300 text-xs">La escort aún no solicitó un plan base.</p>
                )}
              </div>

              {!listo && (
                <div className="bg-amber-500/10 border border-amber-500/20 rounded-lg px-3 py-2 text-amber-300 text-sm">
                  Faltan: {estado.faltantes.join(', ')}.
                </div>
              )}
              {error && (
                <div className="bg-red-500/10 border border-red-500/20 rounded-lg px-3 py-2 text-red-400 text-sm">{error}</div>
              )}
            </>
          ) : null}
        </div>

        <div className="flex items-center justify-end gap-2 p-6 border-t border-[#2a2a3e]">
          <button
            onClick={() => !saving && onClose()}
            disabled={saving}
            className="px-4 py-2 rounded-lg text-sm bg-gray-700 hover:bg-gray-600 disabled:opacity-50"
          >
            Cancelar
          </button>
          <button
            onClick={confirmar}
            disabled={loading || saving || !listo}
            className="px-4 py-2 rounded-lg text-sm font-medium bg-red-600 hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed"
          >
            {saving ? <><i className="fas fa-circle-notch fa-spin mr-2"></i>Aprobando…</> : <><i className="fas fa-rocket mr-2"></i>Aprobar y publicar</>}
          </button>
        </div>
      </div>
    </div>
  );
}
