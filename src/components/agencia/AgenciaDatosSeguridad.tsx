"use client";
import { useState, useEffect } from 'react';
import { showToast } from '../ui/Toast';

const API_BASE = '/api/agencias';

function getAuthHeaders(): Record<string, string> {
  const token = localStorage.getItem('agencia_token') || '';
  return { 'Authorization': `Bearer ${token}`, 'Content-Type': 'application/json' };
}

export default function AgenciaDatosSeguridad() {
  const [agencia, setAgencia] = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [deleting, setDeleting] = useState(false);
  const [showDeleteModal, setShowDeleteModal] = useState(false);
  const [showDeletePassModal, setShowDeletePassModal] = useState(false);
  const [deletePassword, setDeletePassword] = useState('');

  useEffect(() => {
    const token = localStorage.getItem('agencia_token');
    if (!token) { window.location.href = '/login-agencia'; return; }
    fetch(`${API_BASE}/micuenta-status.php`, { headers: { 'Authorization': `Bearer ${token}` } })
      .then(r => r.json())
      .then(data => {
        if (data.success) setAgencia(data.agencia);
        else setError(data.error || 'Error al cargar');
      })
      .catch(() => setError('Error de conexión'))
      .finally(() => setLoading(false));
  }, []);

  const handleEliminarCuenta = async () => {
    if (deleting) return;
    setDeleting(true);
    setError('');
    try {
      const res = await fetch(`${API_BASE}/datos/eliminar-cuenta.php`, {
        method: 'POST',
        headers: getAuthHeaders(),
        body: JSON.stringify({ password: deletePassword })
      });
      const data = await res.json();
      if (data.success) {
        localStorage.removeItem('agencia_token');
        localStorage.removeItem('agencia_data');
        window.location.href = '/mi-agencia/cuenta-eliminada';
      } else {
        setError(data.error || 'No se pudo eliminar la cuenta');
      }
    } catch {
      setError('Error de conexión al eliminar la cuenta');
    } finally {
      setDeleting(false);
      setShowDeletePassModal(false);
      setDeletePassword('');
    }
  };

  if (loading) {
    return (
      <div className="space-y-4">
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-6 space-y-3">
          <div className="h-6 w-48 bg-gray-700 rounded animate-pulse"></div>
          <div className="h-4 w-64 bg-gray-700 rounded animate-pulse"></div>
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold text-white flex items-center gap-3">
          <i className="fas fa-id-card text-red-500"></i>
          Mis Datos
        </h1>
        <p className="text-gray-500 mt-1 text-sm">Gestiona tu cuenta y datos de seguridad</p>
      </div>

      {error && (
        <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl flex items-center gap-2 text-sm">
          <i className="fas fa-exclamation-triangle"></i>{error}
          <button onClick={() => setError('')} className="ml-auto text-red-400 hover:text-red-300"><i className="fas fa-times"></i></button>
        </div>
      )}

      {/* Datos de la agencia */}
      {agencia && (
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-6">
          <h2 className="text-sm font-bold text-amber-400 uppercase tracking-wider mb-4">Información de la cuenta</h2>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
              <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Nombre</span>
              <span className="text-white">{agencia.nombre || '-'}</span>
            </div>
            <div>
              <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Email</span>
              <span className="text-white">{agencia.email || '-'}</span>
            </div>
            <div>
              <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Teléfono</span>
              <span className="text-white">{agencia.telefono || '-'}</span>
            </div>
            <div>
              <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">WhatsApp</span>
              <span className="text-white">{agencia.whatsapp || '-'}</span>
            </div>
            <div>
              <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Estado</span>
              <span className="text-white">{agencia.activa ? 'Activa' : 'Inactiva'}</span>
            </div>
            <div>
              <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Cuenta aprobada</span>
              <span className="text-white">{agencia.cuenta_aprobada ? 'Sí' : 'No'}</span>
            </div>
          </div>
        </div>
      )}

      {/* Zona de peligro */}
      <div className="bg-[#13131a] border border-red-500/30 rounded-2xl p-6">
        <h2 className="text-sm font-bold text-red-400 uppercase tracking-wider mb-4 flex items-center gap-2">
          <i className="fas fa-exclamation-triangle"></i> Zona de Peligro
        </h2>
        <div className="flex items-center justify-between bg-[#1a1a24] rounded-xl p-4">
          <div>
            <p className="text-white font-medium">Eliminar mi cuenta</p>
            <p className="text-gray-500 text-xs mt-0.5">Esta acción no se puede deshacer. Se eliminarán todos tus datos, avisos y archivos.</p>
          </div>
          <button
            onClick={() => setShowDeleteModal(true)}
            disabled={deleting}
            className="px-4 py-2 bg-red-500/10 hover:bg-red-500/20 text-red-400 border border-red-500/30 rounded-lg transition-colors text-sm font-medium disabled:opacity-60 disabled:cursor-not-allowed"
          >
            {deleting ? 'Eliminando...' : 'Eliminar Cuenta'}
          </button>
        </div>
      </div>

      {/* Confirm delete modal */}
      {showDeleteModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setShowDeleteModal(false)}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-sm" onClick={(e) => e.stopPropagation()}>
            <div className="p-6">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-10 h-10 rounded-full bg-red-500/20 flex items-center justify-center flex-shrink-0">
                  <i className="fas fa-exclamation-triangle text-red-400 text-lg"></i>
                </div>
                <div>
                  <h3 className="text-white font-semibold text-sm">Eliminar Cuenta</h3>
                  <p className="text-gray-400 text-sm leading-relaxed mt-0.5">¿Estás seguro de eliminar tu cuenta de agencia? Esta acción es irreversible.</p>
                </div>
              </div>
              <div className="flex justify-end gap-3">
                <button onClick={() => setShowDeleteModal(false)} className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">Cancelar</button>
                <button onClick={() => { setShowDeleteModal(false); setShowDeletePassModal(true); }} className="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors">Continuar</button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Password confirmation modal */}
      {showDeletePassModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => { setShowDeletePassModal(false); setDeletePassword(''); }}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-sm" onClick={(e) => e.stopPropagation()}>
            <div className="p-6">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-10 h-10 rounded-full bg-red-500/20 flex items-center justify-center flex-shrink-0">
                  <i className="fas fa-lock text-red-400 text-lg"></i>
                </div>
                <div>
                  <h3 className="text-white font-semibold text-sm">Confirma tu contraseña</h3>
                  <p className="text-gray-400 text-sm leading-relaxed mt-0.5">Ingresa tu contraseña para eliminar la cuenta.</p>
                </div>
              </div>
              <input
                type="password"
                value={deletePassword}
                onChange={(e) => setDeletePassword(e.target.value)}
                placeholder="Tu contraseña"
                className="w-full bg-[#252538] border border-[#2a2a3e] rounded-lg px-4 py-2.5 text-white text-sm outline-none focus:border-red-500/50 transition-colors placeholder-gray-600 mb-4"
                autoFocus
              />
              <div className="flex justify-end gap-3">
                <button onClick={() => { setShowDeletePassModal(false); setDeletePassword(''); }} className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">Cancelar</button>
                <button onClick={handleEliminarCuenta} disabled={!deletePassword || deleting} className="px-4 py-2 disabled:opacity-50 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors">{deleting ? 'Eliminando...' : 'Eliminar Cuenta'}</button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
