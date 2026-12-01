"use client";
import { useState, useEffect, useCallback } from 'react';
import { Skeleton } from '../ui/Skeleton';

interface Comentario {
  id: number;
  comentario: string;
  puntuacion: number | null;
  aprobado: boolean;
  usuario_nombre: string;
  created_at: string;
}

interface CodigoVerificacion {
  id: number;
  codigo: string;
  creado_en: string;
  expira_en: string;
  usado: number;
  usado_por: number | null;
  usado_en: string | null;
  expirado: boolean;
}

export default function AvisoComentarios({ avisoId }: { avisoId?: number }) {
  const [resolvedId, setResolvedId] = useState<number>(avisoId || 0);
  const [comentarios, setComentarios] = useState<Comentario[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [successMsg, setSuccessMsg] = useState('');
  const [page, setPage] = useState(1);
  const [totalPages, setTotalPages] = useState(1);
  const [deleteId, setDeleteId] = useState<number | null>(null);

  // Códigos de verificación (misma lógica que escort/MisComentarios)
  const [codigos, setCodigos] = useState<CodigoVerificacion[]>([]);
  const [codigosLoading, setCodigosLoading] = useState(false);
  const [generando, setGenerando] = useState(false);
  const [whatsappNumero, setWhatsappNumero] = useState('');
  const [nuevoCodigo, setNuevoCodigo] = useState('');
  const [eliminandoCodigoId, setEliminandoCodigoId] = useState<number | null>(null);
  const [confirmarEliminarCodigo, setConfirmarEliminarCodigo] = useState<CodigoVerificacion | null>(null);

  useEffect(() => {
    if (avisoId) { setResolvedId(avisoId); return; }
    if (typeof window !== 'undefined') {
      const m = window.location.pathname.match(/\/mi-agencia\/avisos\/comentarios\/(\d+)/);
      if (m) setResolvedId(Number(m[1]));
      else {
        const q = new URLSearchParams(window.location.search).get('id');
        if (q && /^\d+$/.test(q)) setResolvedId(Number(q));
      }
    }
  }, [avisoId]);

  // Prefijo de WhatsApp de la agencia desde localStorage
  useEffect(() => {
    try {
      const data = JSON.parse(localStorage.getItem('agencia_data') || '{}');
      const raw = data?.whatsapp || '';
      const digits = raw.replace(/\D/g, '');
      if (digits) {
        const n = digits.startsWith('56') ? digits : (digits.startsWith('9') ? '56' + digits : digits);
        setWhatsappNumero(n);
      }
    } catch {}
  }, []);

  const token = () => localStorage.getItem('agencia_token') || '';

  const fetchComentarios = useCallback(async () => {
    if (!resolvedId) { setLoading(false); return; }
    setLoading(true);
    setError('');
    try {
      const res = await fetch(`/api/agencias/avisos/comentarios/listar.php?aviso_id=${resolvedId}&page=${page}&per_page=20`, {
        headers: { 'Content-Type': 'application/json', 'Authorization': `Bearer ${token()}` },
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error');
      setComentarios((data.comentarios || []).map((c: any) => ({
        id: Number(c.id),
        comentario: c.comentario,
        puntuacion: c.puntuacion ? Number(c.puntuacion) : null,
        aprobado: !!c.aprobado,
        usuario_nombre: c.usuario_nombre || '(usuario eliminado)',
        created_at: c.created_at,
      })));
      setTotalPages(data.pagination?.total_pages || 1);
    } catch (err: any) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [resolvedId, page]);

  const fetchCodigosVerificacion = useCallback(async () => {
    setCodigosLoading(true);
    try {
      const res = await fetch(`/api/agencias/avisos/comentarios/codigo-verificacion.php`, {
        headers: { 'Content-Type': 'application/json', 'Authorization': `Bearer ${token()}` },
      });
      const data = await res.json();
      if (data.success) {
        setCodigos(data.codigos || []);
      }
    } catch {
      // silencioso
    } finally {
      setCodigosLoading(false);
    }
  }, []);

  const generarCodigo = async () => {
    setGenerando(true);
    setNuevoCodigo('');
    try {
      const res = await fetch(`/api/agencias/avisos/comentarios/codigo-verificacion.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': `Bearer ${token()}` },
      });
      const data = await res.json();
      if (data.success) {
        setNuevoCodigo(data.codigo);
        setSuccessMsg('Código generado correctamente');
        setTimeout(() => setSuccessMsg(''), 3000);
        await fetchCodigosVerificacion();
      } else {
        setError(data.error || 'Error al generar código');
      }
    } catch {
      setError('Error de conexión');
    } finally {
      setGenerando(false);
    }
  };

  const eliminarCodigo = (codigo: CodigoVerificacion) => {
    setConfirmarEliminarCodigo(codigo);
  };

  const confirmarEliminacionCodigo = async () => {
    if (!confirmarEliminarCodigo) return;
    const id = confirmarEliminarCodigo.id;
    setEliminandoCodigoId(id);
    setConfirmarEliminarCodigo(null);
    try {
      const res = await fetch(`/api/agencias/avisos/comentarios/codigo-verificacion.php`, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json', 'Authorization': `Bearer ${token()}` },
        body: JSON.stringify({ id }),
      });
      const data = await res.json();
      if (data.success) {
        setSuccessMsg('Código eliminado');
        setTimeout(() => setSuccessMsg(''), 3000);
        if (nuevoCodigo) setNuevoCodigo('');
        await fetchCodigosVerificacion();
      } else {
        setError(data.error || 'Error al eliminar código');
      }
    } catch {
      setError('Error de conexión');
    } finally {
      setEliminandoCodigoId(null);
    }
  };

  const normalizeWsp = (raw: string) => raw.replace(/\D/g, '');

  const enviarWhatsApp = (codigo: string, numero?: string) => {
    const target = normalizeWsp(numero || whatsappNumero || '');
    const msg = `Tu código de verificación para dejar tu valoración es: ${codigo}. Ingresa este código en mi perfil para publicar tu comentario. Válido por 48 horas.`;
    const url = target ? `https://wa.me/${target}?text=${encodeURIComponent(msg)}` : `https://wa.me/?text=${encodeURIComponent(msg)}`;
    window.open(url, '_blank');
  };

  useEffect(() => {
    fetchComentarios();
    fetchCodigosVerificacion();
  }, [fetchComentarios, fetchCodigosVerificacion]);

  const handleDelete = async (id: number) => {
    setDeleteId(null);
    try {
      const res = await fetch(`/api/agencias/avisos/comentarios/eliminar.php?id=${id}`, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json', 'Authorization': `Bearer ${token()}` },
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error');
      setComentarios(prev => prev.filter(c => c.id !== id));
      setSuccessMsg('Comentario eliminado');
      setTimeout(() => setSuccessMsg(''), 2000);
    } catch (err: any) {
      setError(err.message);
    }
  };

  const estrellas = (n: number | null) => Array.from({ length: n ?? 0 }, (_, i) => i);

  if (loading && resolvedId) {
    return (
      <div className="space-y-4">
        {Array.from({ length: 5 }).map((_, i) => (
          <div key={i} className="bg-[#13131a] border border-gray-800 rounded-2xl p-4 space-y-2">
            <Skeleton height={16} width="40%" />
            <Skeleton height={14} width="100%" />
          </div>
        ))}
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold text-white flex items-center gap-3">
          <i className="fas fa-comments text-red-500"></i>
          Comentarios del aviso
        </h1>
        <p className="text-gray-500 mt-1 text-sm">Comentarios recibidos por este aviso</p>
      </div>

      {successMsg && (
        <div className="bg-green-500/10 border border-green-500/30 text-green-400 px-4 py-3 rounded-xl flex items-center gap-2 animate-pulse text-sm">
          <i className="fas fa-check-circle"></i>{successMsg}
        </div>
      )}
      {error && (
        <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl flex items-center gap-2 text-sm">
          <i className="fas fa-exclamation-triangle"></i>{error}
          <button onClick={() => setError('')} className="ml-auto text-red-400 hover:text-red-300"><i className="fas fa-times"></i></button>
        </div>
      )}

      {/* Códigos de verificación */}
      <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
        <div className="flex items-center justify-between mb-4">
          <h2 className="text-white font-semibold flex items-center gap-2">
            <i className="fas fa-key text-green-400"></i> Códigos de verificación
          </h2>
          <button
            onClick={generarCodigo}
            disabled={generando}
            className="px-4 py-2 bg-green-500 hover:bg-green-600 disabled:opacity-50 text-white text-sm font-medium rounded-xl transition-all flex items-center gap-2"
          >
            {generando ? (
              <><div className="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></div> Generando...</>
            ) : (
              <><i className="fas fa-plus"></i> Generar código</>
            )}
          </button>
        </div>

        {nuevoCodigo && (
          <div className="bg-green-500/10 border border-green-500/30 rounded-xl p-4 mb-4 text-center">
            <p className="text-green-400 text-sm mb-1">¡Nuevo código generado! Compártelo con tu cliente:</p>
            <p className="text-white text-2xl font-bold tracking-widest select-all">{nuevoCodigo}</p>
            <p className="text-gray-500 text-xs mt-1">Válido por 48 horas</p>
            <div className="mt-3 mb-3">
              <input
                type="tel"
                value={whatsappNumero}
                onChange={e => setWhatsappNumero(e.target.value)}
                placeholder="INGRESA NUMERO DE WHATSAPP (ej: +569 123 456 789)"
                className="w-full px-3 py-2 bg-[#1a1a24] border border-gray-700 rounded-lg text-white text-sm focus:outline-none focus:border-green-500"
              />
            </div>
            <div className="flex flex-col sm:flex-row justify-center gap-2 mt-4">
              <button
                onClick={() => enviarWhatsApp(nuevoCodigo, whatsappNumero)}
                disabled={!whatsappNumero || !whatsappNumero.startsWith('569') || whatsappNumero.length < 11}
                className="flex items-center justify-center gap-2 px-4 py-2 bg-green-600 hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-medium rounded-xl transition-all"
              >
                <i className="fab fa-whatsapp"></i> Enviar por WhatsApp
              </button>
            </div>
          </div>
        )}

        {successMsg && !nuevoCodigo && (
          <div className="bg-green-500/10 border border-green-500/30 text-green-400 px-4 py-3 rounded-lg flex items-center gap-2 text-sm mb-4">
            <i className="fas fa-check-circle"></i>{successMsg}
          </div>
        )}

        {codigosLoading ? (
          <div className="text-center py-4 text-gray-500">Cargando códigos...</div>
        ) : codigos.length === 0 ? (
          <p className="text-gray-500 text-sm">No has generado códigos de verificación aún.</p>
        ) : (
          <div className="space-y-2 max-h-64 overflow-y-auto">
            {codigos.map(c => (
              <div key={c.id} className="flex items-center justify-between bg-[#1a1a24] rounded-lg px-4 py-3">
                <div>
                  <span className={`font-mono font-bold text-sm ${c.usado ? 'text-gray-500 line-through' : c.expirado ? 'text-red-400' : 'text-green-400'}`}>
                    {c.codigo}
                  </span>
                  <span className="text-gray-600 text-xs ml-3">
                    {c.usado ? `Usado ${c.usado_en ? new Date(c.usado_en).toLocaleDateString() : ''}` :
                     c.expirado ? 'Expirado' : `Expira ${new Date(c.expira_en).toLocaleDateString()}`}
                  </span>
                </div>
                <div className="flex items-center gap-1.5">
                  {!c.usado && !c.expirado && (
                    <>
                      <button
                        onClick={() => { const n = window.prompt('INGRESA NUMERO DE WHATSAPP'); if (n) enviarWhatsApp(c.codigo, n); }}
                        title="Enviar por WhatsApp"
                        className="w-7 h-7 flex items-center justify-center rounded-lg text-green-500 hover:bg-green-500/10 transition-colors"
                      >
                        <i className="fab fa-whatsapp"></i>
                      </button>
                      </>
                  )}
                  <span className={`text-[0.6rem] px-2 py-0.5 rounded-full font-medium ${
                    c.usado ? 'bg-gray-500/10 text-gray-400' :
                    c.expirado ? 'bg-red-500/10 text-red-400' :
                    'bg-green-500/10 text-green-400'
                  }`}>
                    {c.usado ? 'Usado' : c.expirado ? 'Expirado' : 'Activo'}
                  </span>
                  <button
                    onClick={() => eliminarCodigo(c)}
                    disabled={eliminandoCodigoId === c.id}
                    title="Eliminar código"
                    className="w-7 h-7 flex items-center justify-center rounded-lg text-red-500 hover:bg-red-500/10 transition-colors disabled:opacity-40"
                  >
                    {eliminandoCodigoId === c.id ? (
                      <i className="fas fa-spinner fa-spin"></i>
                    ) : (
                      <i className="fas fa-trash-alt"></i>
                    )}
                  </button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      {comentarios.length === 0 && !loading ? (
        <div className="flex flex-col items-center justify-center py-20 text-gray-500">
          <i className="fas fa-comments text-6xl mb-4 opacity-20"></i>
          <p className="text-lg">Sin comentarios aún</p>
          <p className="text-sm mt-1">Los comentarios aparecerán aquí cuando los usuarios los dejen</p>
        </div>
      ) : (
        <div className="space-y-4">
          {comentarios.map(c => (
            <div key={c.id} className="bg-[#13131a] border border-gray-800 rounded-2xl p-4">
              <div className="flex items-center justify-between mb-2">
                <div className="flex items-center gap-2">
                  <span className="text-white text-sm font-medium">{c.usuario_nombre}</span>
                  {c.puntuacion && (
                    <span className="text-amber-400 text-xs">
                      {estrellas(c.puntuacion).map((_, i) => <i key={i} className="fas fa-star"></i>)}
                    </span>
                  )}
                </div>
                <div className="flex items-center gap-2">
                  <span className={`text-xs px-2 py-0.5 rounded-full ${c.aprobado ? 'bg-green-500/20 text-green-400' : 'bg-amber-500/20 text-amber-400'}`}>
                    {c.aprobado ? 'Aprobado' : 'Pendiente'}
                  </span>
                  <button
                    onClick={() => setDeleteId(c.id)}
                    className="text-red-400 hover:text-red-300 text-xs"
                  >
                    <i className="fas fa-trash"></i>
                  </button>
                </div>
              </div>
              <p className="text-gray-300 text-sm">{c.comentario}</p>
              <p className="text-gray-500 text-xs mt-2">{new Date(c.created_at.replace(' ', 'T')).toLocaleString('es-CL')}</p>
            </div>
          ))}
        </div>
      )}

      {totalPages > 1 && (
        <div className="flex justify-center gap-2 mt-4">
          {Array.from({ length: totalPages }).map((_, i) => (
            <button
              key={i}
              onClick={() => setPage(i + 1)}
              className={`px-3 py-1 rounded-lg text-sm ${page === i + 1 ? 'bg-red-600 text-white' : 'bg-gray-800 text-gray-400 hover:bg-gray-700'}`}
            >
              {i + 1}
            </button>
          ))}
        </div>
      )}

      {confirmarEliminarCodigo && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70">
          <div className="bg-[#1a1a2e] border border-gray-800 rounded-xl w-full max-w-sm p-6">
            <div className="flex items-center gap-3 mb-4">
              <div className="w-10 h-10 rounded-full bg-red-500/20 flex items-center justify-center flex-shrink-0">
                <i className="fas fa-exclamation-triangle text-red-400 text-lg"></i>
              </div>
              <div>
                <h3 className="text-white font-semibold text-sm">Confirmar eliminación</h3>
                <p className="text-gray-400 text-sm leading-relaxed">
                  ¿Eliminar el código <span className="font-mono text-white font-bold">{confirmarEliminarCodigo.codigo}</span>? No se puede deshacer.
                </p>
              </div>
            </div>
            <div className="flex justify-end gap-3">
              <button
                onClick={() => setConfirmarEliminarCodigo(null)}
                className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors"
              >
                Cancelar
              </button>
              <button
                onClick={confirmarEliminacionCodigo}
                disabled={eliminandoCodigoId !== null}
                className="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
              >
                {eliminandoCodigoId !== null ? (
                  <span className="flex items-center gap-2">
                    <div className="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></div>
                    Eliminando...
                  </span>
                ) : (
                  'Confirmar'
                )}
              </button>
            </div>
          </div>
        </div>
      )}

      {deleteId !== null && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" onClick={() => setDeleteId(null)}>
          <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-6 max-w-sm w-full" onClick={e => e.stopPropagation()}>
            <h3 className="text-white font-bold mb-2">Eliminar comentario</h3>
            <p className="text-gray-400 text-sm mb-4">¿Estás seguro de eliminar este comentario?</p>
            <div className="flex gap-3 justify-end">
              <button onClick={() => setDeleteId(null)} className="px-4 py-2 bg-gray-800 hover:bg-gray-700 text-white rounded-lg text-sm">Cancelar</button>
              <button onClick={() => handleDelete(deleteId)} className="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm">Eliminar</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
