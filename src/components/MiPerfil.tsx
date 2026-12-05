import { useState, useEffect } from 'react';
import { authFetch, requireAuth, setUsuarioToken } from '../lib/usuarioAuth';
import { Skeleton } from './ui/Skeleton';
import { showToast } from './ui/Toast';

export default function MiPerfil() {
  const [nombre, setNombre] = useState('');
  const [email, setEmail] = useState('');
  const [telefono, setTelefono] = useState('');
  const [ciudad, setCiudad] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirm, setPasswordConfirm] = useState('');
  const [passwordActual, setPasswordActual] = useState('');
  const [cargando, setCargando] = useState(true);
  const [guardando, setGuardando] = useState(false);
  const [error, setError] = useState('');
  const [exito] = useState('');
  const setExito = (m: string) => showToast(m);
  const [eliminando, setEliminando] = useState(false);
  const [mostrarEliminarModal, setMostrarEliminarModal] = useState(false);
  const [mostrarEliminarPassModal, setMostrarEliminarPassModal] = useState(false);
  const [eliminarPassword, setEliminarPassword] = useState('');

  useEffect(() => {
    requireAuth();
    authFetch('/api/usuarios/perfil.php')
      .then(r => r.json())
      .then(data => {
        if (data.success && data.usuario) {
          setNombre(data.usuario.nombre);
          setEmail(data.usuario.email);
          setTelefono(data.usuario.telefono || '');
          setCiudad(data.usuario.ciudad || '');
        } else {
          setError(data.error || 'Error al cargar perfil');
        }
      })
      .catch(() => setError('Error de conexión'))
      .finally(() => setCargando(false));
  }, []);

  const guardar = async (e: React.FormEvent) => {
    e.preventDefault();
    setGuardando(true);
    setError('');
    setExito('');

    const body: Record<string, string> = { nombre, email, telefono, ciudad };
    if (password) {
      body.password = password;
      body.password_confirm = passwordConfirm;
      body.password_actual = passwordActual;
    }

    const res = await authFetch('/api/usuarios/perfil.php', {
      method: 'PUT',
      body: JSON.stringify(body),
    });
    const data = await res.json();

    if (data.success) {
      if (data.usuario) {
        localStorage.setItem('usuario_data', JSON.stringify(data.usuario));
      }
      // Al cambiar la contraseña el servidor revoca las demás sesiones y
      // devuelve un token nuevo para que esta siga activa.
      if (data.nuevo_token) {
        setUsuarioToken(data.nuevo_token);
      }
      setPassword('');
      setPasswordConfirm('');
      setPasswordActual('');
      setExito(password ? 'Perfil y contraseña actualizados correctamente' : 'Perfil actualizado correctamente');
    } else if (data.fieldErrors) {
      const msgs = Object.values(data.fieldErrors).join('. ');
      setError(msgs);
    } else {
      setError(data.error || 'Error al guardar');
    }
    setGuardando(false);
  };

  const handleEliminarCuenta = async () => {
    if (eliminando) return;
    setEliminando(true);
    setError('');
    try {
      const res = await authFetch('/api/usuarios/datos/eliminar-cuenta.php', {
        method: 'POST',
        body: JSON.stringify({ password: eliminarPassword }),
      });
      const data = await res.json();
      if (data.success) {
        localStorage.removeItem('usuario_token');
        localStorage.removeItem('usuario_data');
        window.location.href = '/ingresar';
      } else {
        setError(data.error || 'No se pudo eliminar la cuenta');
      }
    } catch {
      setError('Error de conexion al eliminar la cuenta');
    } finally {
      setEliminando(false);
      setMostrarEliminarPassModal(false);
      setEliminarPassword('');
    }
  };

  if (cargando) {
    return (
      <div className="max-w-2xl mx-auto px-4 py-8">
        <div className="mb-8">
          <Skeleton width={200} height={28} />
        </div>
        <div className="space-y-5">
          {Array.from({ length: 5 }).map((_, i) => (
            <Skeleton key={i} className="h-11 w-full" />
          ))}
        </div>
      </div>
    );
  }

  return (
    <div className="max-w-2xl mx-auto px-4 py-8">
      <h1 className="text-2xl font-bold text-white flex items-center gap-3 mb-8">
        <i className="fas fa-user-edit text-red-500"></i>
        Mi Perfil
      </h1>

      {error && (
        <div className="mb-6 p-4 bg-red-500/10 border border-red-500/20 rounded-lg text-red-400 text-sm">
          <i className="fas fa-exclamation-circle mr-2"></i>{error}
        </div>
      )}
      {exito && (
        <div className="mb-6 p-4 bg-green-500/10 border border-green-500/20 rounded-lg text-green-400 text-sm">
          <i className="fas fa-check-circle mr-2"></i>{exito}
        </div>
      )}

      <form onSubmit={guardar} className="space-y-5">
        <div className="bg-[#1a1a2e] border border-white/10 rounded-xl p-5 space-y-5">
          <h3 className="text-white text-sm font-semibold flex items-center gap-2">
            <i className="fas fa-info-circle text-gray-500"></i> Datos personales
          </h3>

          <div>
            <label className="block text-sm font-medium text-gray-400 mb-1.5">Nombre</label>
            <input type="text" value={nombre} onChange={e => setNombre(e.target.value)}
              className="w-full px-4 py-2.5 bg-[#252538] border border-white/10 rounded-lg text-white placeholder-gray-600 focus:outline-none focus:border-red-500/50 transition-colors"
              required minLength={2} />
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-400 mb-1.5">Email</label>
            <input type="email" value={email} onChange={e => setEmail(e.target.value)}
              className="w-full px-4 py-2.5 bg-[#252538] border border-white/10 rounded-lg text-white placeholder-gray-600 focus:outline-none focus:border-red-500/50 transition-colors"
              required />
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-400 mb-1.5">Teléfono</label>
            <input type="text" value={telefono} onChange={e => setTelefono(e.target.value)}
              className="w-full px-4 py-2.5 bg-[#252538] border border-white/10 rounded-lg text-white placeholder-gray-600 focus:outline-none focus:border-red-500/50 transition-colors"
              placeholder="+56 9 ..." />
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-400 mb-1.5">Ciudad</label>
            <input type="text" value={ciudad} onChange={e => setCiudad(e.target.value)}
              className="w-full px-4 py-2.5 bg-[#252538] border border-white/10 rounded-lg text-white placeholder-gray-600 focus:outline-none focus:border-red-500/50 transition-colors"
              placeholder="Santiago, Viña del Mar..." />
          </div>
        </div>

        <div className="bg-[#1a1a2e] border border-white/10 rounded-xl p-5 space-y-5">
          <h3 className="text-white text-sm font-semibold flex items-center gap-2">
            <i className="fas fa-lock text-gray-500"></i> Cambiar contraseña
            <span className="text-gray-600 text-xs font-normal">(dejar vacío para mantener)</span>
          </h3>

          <div>
            <label className="block text-sm font-medium text-gray-400 mb-1.5">Contraseña actual *</label>
            <input type="password" value={passwordActual} onChange={e => setPasswordActual(e.target.value)}
              className="w-full px-4 py-2.5 bg-[#252538] border border-white/10 rounded-lg text-white placeholder-gray-600 focus:outline-none focus:border-red-500/50 transition-colors"
              placeholder="Tu contraseña de hoy (por seguridad)" autoComplete="current-password" />
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-400 mb-1.5">Nueva contraseña</label>
            <input type="password" value={password} onChange={e => setPassword(e.target.value)}
              className="w-full px-4 py-2.5 bg-[#252538] border border-white/10 rounded-lg text-white placeholder-gray-600 focus:outline-none focus:border-red-500/50 transition-colors"
              placeholder="Mínimo 8 caracteres" minLength={8} autoComplete="new-password" />
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-400 mb-1.5">Confirmar contraseña</label>
            <input type="password" value={passwordConfirm} onChange={e => setPasswordConfirm(e.target.value)}
              className="w-full px-4 py-2.5 bg-[#252538] border border-white/10 rounded-lg text-white placeholder-gray-600 focus:outline-none focus:border-red-500/50 transition-colors"
              placeholder="Repite la nueva contraseña" autoComplete="new-password" />
          </div>
        </div>

        <button type="submit" disabled={guardando}
          className="w-full py-3 rounded-lg bg-red-500 hover:bg-red-600 text-white font-semibold transition-all disabled:opacity-50 disabled:cursor-not-allowed">
          {guardando ? (
            <span className="flex items-center justify-center gap-2">
              <div className="animate-spin w-4 h-4 border-2 border-white border-t-transparent rounded-full"></div>
              Guardando...
            </span>
          ) : 'Guardar cambios'}
        </button>
      </form>

      {/* Zona de Peligro */}
      <div className="mt-8 bg-[#1a1a2e] border border-red-900/30 rounded-xl p-6">
        <div className="flex items-center gap-3 mb-4">
          <div className="w-10 h-10 bg-red-500/10 rounded-xl flex items-center justify-center">
            <i className="fas fa-exclamation-triangle text-red-400"></i>
          </div>
          <div>
            <h2 className="text-white font-bold">Zona de Peligro</h2>
            <p className="text-gray-500 text-xs mt-0.5">Acciones irreversibles</p>
          </div>
        </div>

        <div className="flex items-center justify-between bg-[#252538] rounded-xl p-4">
          <div>
            <p className="text-white font-medium">Eliminar mi cuenta</p>
            <p className="text-gray-500 text-xs mt-0.5">Esta accion no se puede deshacer. Se eliminaran todos tus datos.</p>
          </div>
          <button
            onClick={() => setMostrarEliminarModal(true)}
            disabled={eliminando}
            className="px-4 py-2 bg-red-500/10 hover:bg-red-500/20 text-red-400 border border-red-500/30 rounded-lg transition-colors text-sm font-medium disabled:opacity-60 disabled:cursor-not-allowed"
          >
            {eliminando ? 'Eliminando...' : 'Eliminar Cuenta'}
          </button>
        </div>
      </div>

      {/* Modal confirmacion */}
      {mostrarEliminarModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => setMostrarEliminarModal(false)}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-sm" onClick={(e) => e.stopPropagation()}>
            <div className="p-6">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-10 h-10 rounded-full bg-red-500/20 flex items-center justify-center flex-shrink-0">
                  <i className="fas fa-exclamation-triangle text-red-400 text-lg"></i>
                </div>
                <div>
                  <h3 className="text-white font-semibold text-sm">Eliminar Cuenta</h3>
                  <p className="text-gray-400 text-sm leading-relaxed mt-0.5">¿Estas seguro de eliminar tu cuenta? Esta accion es irreversible.</p>
                </div>
              </div>
              <div className="flex justify-end gap-3">
                <button onClick={() => setMostrarEliminarModal(false)} className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">Cancelar</button>
                <button onClick={() => { setMostrarEliminarModal(false); setMostrarEliminarPassModal(true); }} className="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors">Continuar</button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Modal confirmar contrasena */}
      {mostrarEliminarPassModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70" onClick={() => { setMostrarEliminarPassModal(false); setEliminarPassword(''); }}>
          <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl w-full max-w-sm" onClick={(e) => e.stopPropagation()}>
            <div className="p-6">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-10 h-10 rounded-full bg-red-500/20 flex items-center justify-center flex-shrink-0">
                  <i className="fas fa-lock text-red-400 text-lg"></i>
                </div>
                <div>
                  <h3 className="text-white font-semibold text-sm">Confirma tu contrasena</h3>
                  <p className="text-gray-400 text-sm leading-relaxed mt-0.5">Ingresa tu contrasena para eliminar la cuenta.</p>
                </div>
              </div>
              <input
                type="password"
                value={eliminarPassword}
                onChange={(e) => setEliminarPassword(e.target.value)}
                placeholder="Tu contrasena"
                className="w-full bg-[#252538] border border-[#2a2a3e] rounded-lg px-4 py-2.5 text-white text-sm outline-none focus:border-red-500/50 transition-colors placeholder-gray-600 mb-4"
                autoFocus
              />
              <div className="flex justify-end gap-3">
                <button onClick={() => { setMostrarEliminarPassModal(false); setEliminarPassword(''); }} className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">Cancelar</button>
                <button onClick={handleEliminarCuenta} disabled={!eliminarPassword || eliminando} className="px-4 py-2 disabled:opacity-50 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors">{eliminando ? 'Eliminando...' : 'Eliminar Cuenta'}</button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
