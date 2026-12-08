"use client";
import { useState } from 'react';
import { getUsuarioToken } from '../../lib/usuarioAuth';

export default function DejarComentario({
  targetId,
  targetNombre,
  endpoint = '/api/comentarios/crear.php',
  idField = 'escort_id',
  requireCodigo = true,
  onEnviado,
}: {
  targetId: number;
  targetNombre: string;
  endpoint?: string;
  idField?: 'escort_id' | 'aviso_id';
  requireCodigo?: boolean;
  onEnviado?: () => void;
}) {
  const [comentarioTexto, setComentarioTexto] = useState('');
  const [puntuacion, setPuntuacion] = useState(0);
  const [codigo, setCodigo] = useState('');
  const [enviando, setEnviando] = useState(false);
  const [modalMsg, setModalMsg] = useState<string|null>(null);
  const [modalType, setModalType] = useState<'exito'|'error'>('exito');
  const [showModal, setShowModal] = useState(false);

  const enviarComentario = async () => {
    setModalMsg(null); setShowModal(false);
    if (!getUsuarioToken()) { window.location.href = '/ingresar'; return; }
    if (!comentarioTexto.trim() || comentarioTexto.trim().length < 10) { setModalMsg('El comentario debe tener al menos 10 caracteres'); setModalType('error'); setShowModal(true); return; }
    if (requireCodigo && !codigo.trim()) { setModalMsg('Código de verificación requerido'); setModalType('error'); setShowModal(true); return; }
    if (!puntuacion || puntuacion < 1 || puntuacion > 5) { setModalMsg('Selecciona una puntuación de 1 a 5 estrellas'); setModalType('error'); setShowModal(true); return; }
    setEnviando(true);
    try {
      const res = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + getUsuarioToken() },
        body: JSON.stringify({ [idField]: targetId, comentario: comentarioTexto.trim(), puntuacion, ...(requireCodigo ? { codigo_verificacion: codigo.trim().toUpperCase() } : {}) })
      });
      const data = await res.json();
      if (data.success) {
        setComentarioTexto('');
        setCodigo('');
        setPuntuacion(5);
        setModalMsg('¡Gracias por dejar tu comentario! Será revisado antes de publicarse.');
        setModalType('exito');
        setShowModal(true);
        onEnviado?.();
      } else {
        setModalMsg(data.fieldErrors?.codigo_verificacion || data.error || 'Error al enviar el comentario');
        setModalType('error');
        setShowModal(true);
      }
    } catch (e: any) {
      setModalMsg('Error de conexión');
      setModalType('error');
      setShowModal(true);
    } finally { setEnviando(false); }
  };

  return (
    <>
      {getUsuarioToken() ? (
        <div className="bg-gray-900/40 border border-white/10 rounded-xl p-5 mb-6">
          <h3 className="text-white text-sm font-semibold mb-3">Deja tu comentario</h3>
          <textarea value={comentarioTexto} onChange={e => setComentarioTexto(e.target.value)} rows={3} placeholder={`Escribe tu experiencia con ${targetNombre}...`} className="w-full bg-gray-800 border border-white/10 rounded-lg px-4 py-3 text-white text-sm outline-none focus:border-red-500/50 mb-3" />
          <div className="flex items-center gap-2 mb-3">
            <span className="text-gray-400 text-xs">Puntuación:</span>
            <div className="flex gap-1">{[1, 2, 3, 4, 5].map(n => (
              <button key={n} onClick={() => setPuntuacion(n)} className={`text-sm ${n <= puntuacion ? 'text-yellow-400' : 'text-gray-600'}`}><i className="fas fa-star" /></button>
            ))}</div>
          </div>
          {requireCodigo && (
            <input value={codigo} onChange={e => setCodigo(e.target.value.toUpperCase())} maxLength={6} placeholder="Código de verificación" className="w-full bg-gray-800 border border-white/10 rounded-lg px-4 py-2.5 text-white text-sm uppercase tracking-widest mb-3" />
          )}
          <button onClick={enviarComentario} disabled={enviando} className="px-4 py-2 bg-red-600 rounded-lg text-sm disabled:opacity-50">{enviando ? 'Enviando...' : 'Enviar comentario'}</button>
        </div>
      ) : (
        <div className="bg-gray-900/40 border border-white/10 rounded-xl p-6 mb-6 text-center">
          <div className="flex items-center justify-center gap-2 text-gray-300 mb-3">
            <i className="fas fa-user-friends text-gray-400" />
            <span>Debe ser <span className="text-red-400 font-semibold">usuario registrado</span> para poder comentar</span>
          </div>
          <a href="/unirse" className="inline-flex items-center gap-2 px-4 py-2 bg-red-600 rounded-lg text-sm">
            <i className="fas fa-user-plus" /> Registrarse
          </a>
        </div>
      )}
      {showModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/90 p-4 sm:p-6" onClick={() => setShowModal(false)}>
          <div className="bg-[#0f0a0f] border border-white/10 rounded-2xl max-w-md w-full p-6 relative" onClick={e => e.stopPropagation()}>
            <div className="flex items-center gap-3 mb-4">
              <div className={modalType === 'error' ? 'w-10 h-10 rounded-full bg-red-500/20 flex items-center justify-center' : 'w-10 h-10 rounded-full bg-green-500/20 flex items-center justify-center'}>
                <i className={modalType === 'error' ? 'fas fa-exclamation-circle text-red-400' : 'fas fa-check-circle text-green-400'} text-lg mr-2 />
              </div>
              <div>
                <span className={modalType === 'error' ? 'text-red-400' : 'text-green-400'} text-sm font-bold uppercase tracking-wider uppercase>{modalType === 'error' ? 'Error' : 'Éxito'}</span>
              </div>
            </div>
            <p className="text-gray-400 text-sm leading-relaxed mb-6">{modalMsg}</p>
            <button onClick={() => setShowModal(false)} className="w-full flex items-center justify-center gap-2 px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg text-sm transition-all shadow-lg shadow-red-500/30">
              <i className="fas fa-check mr-2" /> Entendido
            </button>
          </div>
        </div>
      )}
    </>
  );
}
