"use client";
import { useState, useEffect, useCallback } from 'react';
import { Skeleton } from '../ui/Skeleton';
import { showToast } from '../ui/Toast';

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

  // Estados para crear comentario (misma lógica que escort)
  const [comentarioTexto, setComentarioTexto] = useState('');
  const [puntuacion, setPuntuacion] = useState<number | null>(null);
  const [codigoVerificacion, setCodigoVerificacion] = useState('');
  const [codigos, setCodigos] = useState<CodigoVerificacion[]>([]);
  const [codigosLoading, setCodigosLoading] = useState(false);
  const [enviandoComentario, setEnviandoComentario] = useState(false);
  const [mostrarFormulario, setMostrarFormulario] = useState(false);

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

  const handleEnviarComentario = async () => {
    setError('');
    if (!comentarioTexto.trim()) {
      setError('Escribe un comentario');
      return;
    }
    if (comentarioTexto.trim().length < 10) {
      setError('El comentario debe tener al menos 10 caracteres');
      return;
    }
    if (puntuacion === null || puntuacion < 1 || puntuacion > 5) {
      setError('Selecciona una puntuación del 1 al 5');
      return;
    }
    if (!codigoVerificacion.trim()) {
      setError('Ingresa el código de verificación');
      return;
    }

    setEnviandoComentario(true);
    try {
      const res = await fetch(`/api/agencias/avisos/comentarios/crear.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': `Bearer ${token()}` },
        body: JSON.stringify({
          aviso_id: resolvedId,
          comentario: comentarioTexto.trim(),
          puntuacion,
          codigo_verificacion: codigoVerificacion.trim().toUpperCase(),
        }),
      });
      const data = await res.json();
      if (!data.success) {
        if (data.fieldErrors) {
          const firstKey = Object.keys(data.fieldErrors)[0];
          setError(data.fieldErrors[firstKey]);
        } else {
          setError(data.error || 'Error al enviar comentario');
        }
        return;
      }
      setComentarioTexto('');
      setPuntuacion(null);
      setCodigoVerificacion('');
      setMostrarFormulario(false);
      setSuccessMsg('Comentario enviado. Será revisado antes de publicarse.');
      setTimeout(() => setSuccessMsg(''), 3000);
      await fetchComentarios();
      await fetchCodigosVerificacion();
    } catch (err: any) {
      setError(err.message);
    } finally {
      setEnviandoComentario(false);
    }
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

      {/* Formulario de crear comentario (misma lógica que escort) */}
      <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
        <button
          onClick={() => setMostrarFormulario(!mostrarFormulario)}
          className="flex items-center gap-2 text-sm text-gray-400 hover:text-red-400 transition-colors mb-3"
        >
          <i className={`fas fa-${mostrarFormulario ? 'chevron-up' : 'comment'}`}></i>
          {mostrarFormulario ? 'Ocultar formulario' : 'Escribir un comentario'}
        </button>

        {mostrarFormulario && (
          <div className="mt-4 space-y-4">
            <div>
              <label className="block text-xs text-gray-500 mb-1">Tu comentario</label>
              <textarea
                value={comentarioTexto}
                onChange={(e) => setComentarioTexto(e.target.value)}
                placeholder="Mínimo 10 caracteres..."
                className="w-full bg-gray-800/50 border border-gray-700 rounded-xl px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500 transition-colors"
                rows={3}
              ></textarea>
              <span className="text-xs text-gray-500 mt-1">{comentarioTexto.length}/2000 caracteres</span>
            </div>

            <div className="flex items-center gap-3">
              <span className="text-xs text-gray-500 w-16">Puntuación:</span>
              <div className="flex gap-1">
                {[1, 2, 3, 4, 5].map((n) => (
                  <button
                    key={n}
                    onClick={() => setPuntuacion(n)}
                    className={`w-8 h-8 rounded-full flex items-center justify-center transition-colors ${
                      puntuacion === n
                        ? 'bg-amber-500 text-black'
                        : 'bg-gray-800 text-amber-400 hover:bg-gray-700 hover:text-white border border-transparent'
                    }`}
                  >
                    <i className={`fas fa-star${puntuacion === n ? '' : '-regular'}`}></i>
                  </button>
                ))}
              </div>
            </div>

            <div className="flex gap-2">
              <input
                type="text"
                value={codigoVerificacion}
                onChange={(e) => setCodigoVerificacion(e.target.value.toUpperCase())}
                placeholder="Código de verificación"
                maxLength="6"
                className="flex-1 bg-gray-800/50 border border-gray-700 rounded-xl px-4 py-3 text-white text-sm uppercase focus:outline-none focus:border-red-500 transition-colors"
              />
              <button
                onClick={fetchCodigosVerificacion}
                disabled={codigosLoading}
                className="bg-gray-800 hover:bg-gray-700 text-white px-4 py-3 rounded-xl text-xs font-medium disabled:opacity-50 transition-colors"
              >
                {codigosLoading ? '...' : 'Nuevo código'}
              </button>
            </div>

            <button
              onClick={handleEnviarComentario}
              disabled={enviandoComentario || comentarioTexto.trim().length < 10 || !puntuacion || !codigoVerificacion.trim()}
              className="w-full bg-red-600 hover:bg-red-700 text-white font-medium py-3 rounded-xl transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
            >
              {enviandoComentario ? (
                <span className="flex items-center gap-2"><i className="fas fa-circle-notch fa-spin"></i> Enviando...</span>
              ) : (
                <span><i className="fas fa-paper-plane"></i> Enviar comentario</span>
              )}
            </button>

            {codigos.length > 0 && (
              <div className="mt-3 p-3 bg-gray-800/30 rounded-lg border border-gray-700/50">
                <p className="text-xs text-gray-500 mb-2">Códigos disponibles:</p>
                <div className="flex flex-wrap gap-2">
                  {codigos.filter(c => !c.usado && !c.expirado).map((c) => (
                    <span key={c.id} className="text-xs text-green-400 bg-green-500/10 px-2 py-1 rounded border border-green-500/20">{c.codigo}</span>
                  ))}
                  {codigos.filter(c => c.usado || c.expirado).length > 0 && (
                    <span className="text-xs text-gray-500">({codigos.filter(c => c.usado || c.expirado).length} usado(s)/expirado(s))</span>
                  )}
                </div>
              </div>
            )}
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
