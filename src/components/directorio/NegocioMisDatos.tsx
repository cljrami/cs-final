import { useEffect, useState } from 'react';
import { negocioFetch, getNegocioData, clearNegocioSession } from '../../lib/negocioAuth';

interface Perfil {
  nombre: string;
  email: string;
  telefono: string;
  direccion?: string | null;
}

export default function NegocioMisDatos() {
  const [perfil, setPerfil] = useState<Perfil>({ nombre: '', email: '', telefono: '', direccion: '' });
  const [password, setPassword] = useState('');
  const [password2, setPassword2] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [ok, setOk] = useState('');
  const [deleting, setDeleting] = useState(false);
  const [showDeleteModal, setShowDeleteModal] = useState(false);
  const [showDeletePassModal, setShowDeletePassModal] = useState(false);
  const [deletePassword, setDeletePassword] = useState('');

  useEffect(() => {
    negocioFetch('/api/negocio/perfil.php')
      .then((r) => r.json())
      .then((d) => {
        if (d.success && d.usuario) {
          setPerfil({
            nombre: d.usuario.nombre || '',
            email: d.usuario.email || '',
            telefono: d.usuario.telefono || '',
            direccion: d.usuario.direccion || '',
          });
        }
      })
      .catch(() => setError('No pudimos cargar tus datos.'))
      .finally(() => setLoading(false));
  }, []);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    setOk('');

    if (perfil.nombre.trim().length < 3) {
      setError('El nombre debe tener al menos 3 caracteres.');
      return;
    }
    if (perfil.email !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(perfil.email)) {
      setError('El email no es válido.');
      return;
    }
    if (perfil.telefono && !/^\+?\d{7,20}$/.test(perfil.telefono.replace(/[\s\-()]/g, ''))) {
      setError('El teléfono no es válido.');
      return;
    }
    if (password !== '' && password.length < 6) {
      setError('La contraseña debe tener al menos 6 caracteres.');
      return;
    }
    if (password !== password2) {
      setError('Las contraseñas no coinciden.');
      return;
    }

    setSaving(true);
    try {
      const payload: Record<string, any> = {
        nombre: perfil.nombre.trim(),
        email: perfil.email.trim(),
        telefono: perfil.telefono.trim(),
        direccion: perfil.direccion?.trim() || '',
      };
      if (password !== '') payload.password = password;

      const res = await negocioFetch('/api/negocio/actualizar.php', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const data = await res.json();

      if (data.success) {
        setOk('Tus datos fueron actualizados correctamente.');
        setPassword('');
        setPassword2('');
        try {
          const prev = getNegocioData() || {};
          localStorage.setItem('negocio_data', JSON.stringify({
            ...prev,
            nombre: payload.nombre,
            email: payload.email,
            telefono: payload.telefono,
          }));
        } catch {}
        // Refrescar datos locales
        negocioFetch('/api/negocio/perfil.php')
          .then((r) => r.json())
          .then((d) => { if (d.success && d.usuario) setPerfil({ nombre: d.usuario.nombre || '', email: d.usuario.email || '', telefono: d.usuario.telefono || '', direccion: d.usuario.direccion || '' }); });
      } else {
        const detalle = Array.isArray(data.errores) ? data.errores.join(' ') : '';
        setError(data.error || detalle || 'No pudimos guardar los cambios.');
      }
    } catch {
      setError('Error de conexión.');
    } finally {
      setSaving(false);
    }
  };

  const handleEliminarCuenta = async () => {
    if (deleting) return;
    setDeleting(true);
    setError('');
    setOk('');
    try {
      const res = await negocioFetch('/api/negocio/datos/eliminar-cuenta.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ password: deletePassword }),
      });
      const data = await res.json();
      if (data.success) {
        clearNegocioSession();
        window.location.href = '/negocio/login';
        return;
      }
      setError(data.error || 'No se pudo eliminar la cuenta');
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
      <div className="flex items-center justify-center min-h-[50vh]">
        <div className="flex flex-col items-center gap-3">
          <i className="fas fa-circle-notch fa-spin text-3xl text-red-500" />
          <p className="text-gray-400 text-sm">Cargando tus datos...</p>
        </div>
      </div>
    );
  }

  return (
    <div className="max-w-3xl mx-auto">
      <div className="mb-8">
        <h1 className="text-2xl md:text-3xl font-bold text-white mb-1">Mis datos</h1>
        <p className="text-gray-400 text-sm">Actualiza la información de tu cuenta de negocio.</p>
      </div>

      {error && (
        <div className="mb-5 flex items-start gap-3 rounded-xl border border-red-500/20 bg-red-500/10 px-4 py-3 text-sm text-red-400">
          <i className="fas fa-circle-exclamation mt-0.5" />
          <span>{error}</span>
        </div>
      )}
      {ok && (
        <div className="mb-5 flex items-start gap-3 rounded-xl border border-green-500/20 bg-green-500/10 px-4 py-3 text-sm text-green-400">
          <i className="fas fa-circle-check mt-0.5" />
          <span>{ok}</span>
        </div>
      )}

      <form onSubmit={handleSubmit} className="space-y-6">
        <div className="rounded-2xl bg-negocio-card border border-negocio-border p-5 md:p-6">
          <h2 className="text-sm font-bold uppercase tracking-wider text-negocio-muted mb-4">Datos de la cuenta</h2>

          <div className="grid sm:grid-cols-2 gap-5">
            <div>
              <label className="block text-gray-400 text-sm mb-1.5">Nombre del negocio</label>
              <input
                value={perfil.nombre}
                onChange={(e) => setPerfil({ ...perfil, nombre: e.target.value })}
                className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
              />
            </div>
            <div>
              <label className="block text-gray-400 text-sm mb-1.5">Email</label>
              <input
                type="email"
                value={perfil.email}
                onChange={(e) => setPerfil({ ...perfil, email: e.target.value })}
                className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
              />
            </div>
            <div className="sm:col-span-2">
              <label className="block text-gray-400 text-sm mb-1.5">Teléfono</label>
              <input
                value={perfil.telefono}
                onChange={(e) => setPerfil({ ...perfil, telefono: e.target.value })}
                placeholder="+56 9 1234 5678"
                className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
              />
            </div>
            <div className="sm:col-span-2">
              <label className="block text-gray-400 text-sm mb-1.5">Dirección del negocio</label>
              <input
                value={perfil.direccion}
                onChange={(e) => setPerfil({ ...perfil, direccion: e.target.value })}
                placeholder="Calle, número, comuna..."
                className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
              />
            </div>
          </div>
        </div>

        <div className="rounded-2xl bg-negocio-card border border-negocio-border p-5 md:p-6">
          <h2 className="text-sm font-bold uppercase tracking-wider text-negocio-muted mb-1">Cambiar contraseña</h2>
          <p className="text-xs text-negocio-muted mb-4">Déjalo en blanco si no quieres cambiarla.</p>

          <div className="grid sm:grid-cols-2 gap-5">
            <div>
              <label className="block text-gray-400 text-sm mb-1.5">Nueva contraseña</label>
              <input
                type="password"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                placeholder="Mínimo 6 caracteres"
                className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
              />
            </div>
            <div>
              <label className="block text-gray-400 text-sm mb-1.5">Repetir contraseña</label>
              <input
                type="password"
                value={password2}
                onChange={(e) => setPassword2(e.target.value)}
                placeholder="Repite la contraseña"
                className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
              />
            </div>
          </div>
        </div>

        <div className="flex justify-end">
          <button
            type="submit"
            disabled={saving}
            className="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-gradient-to-r from-red-500 to-red-600 text-white font-semibold text-sm hover:opacity-90 transition-opacity disabled:opacity-50"
          >
            <i className={`fas ${saving ? 'fa-circle-notch fa-spin' : 'fa-save'}`} />
            {saving ? 'Guardando...' : 'Guardar cambios'}
          </button>
        </div>
      </form>

      {/* Zona de peligro */}
      <div className="mt-6 rounded-2xl bg-negocio-card border border-red-900/30 p-5 md:p-6">
        <div className="flex items-center gap-3 mb-4">
          <div className="w-10 h-10 bg-red-500/10 rounded-xl flex items-center justify-center">
            <i className="fas fa-exclamation-triangle text-red-400"></i>
          </div>
          <div>
            <h2 className="text-white font-bold">Zona de Peligro</h2>
            <p className="text-negocio-muted text-xs">Acciones irreversibles</p>
          </div>
        </div>

        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-[#0a0a0f] rounded-xl p-4">
          <div>
            <p className="text-white font-medium">Eliminar mi cuenta</p>
            <p className="text-negocio-muted text-xs mt-0.5">Esta acción no se puede deshacer. Se eliminarán tu anuncio, tus planes, pagos y todos tus datos.</p>
          </div>
          <button
            type="button"
            onClick={() => setShowDeleteModal(true)}
            disabled={deleting}
            className="shrink-0 px-4 py-2 bg-red-500/10 hover:bg-red-500/20 text-red-400 border border-red-500/30 rounded-lg transition-colors text-sm font-medium disabled:opacity-60 disabled:cursor-not-allowed"
          >
            {deleting ? 'Eliminando...' : 'Eliminar Cuenta'}
          </button>
        </div>
      </div>

      {/* Confirmar eliminación */}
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
                  <p className="text-gray-400 text-sm leading-relaxed mt-0.5">¿Estás seguro de eliminar tu cuenta de negocio? Esta acción es irreversible.</p>
                </div>
              </div>
              <div className="flex justify-end gap-3">
                <button type="button" onClick={() => setShowDeleteModal(false)} className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">Cancelar</button>
                <button type="button" onClick={() => { setShowDeleteModal(false); setShowDeletePassModal(true); }} className="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors">Continuar</button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Confirmar contraseña */}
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
                <button type="button" onClick={() => { setShowDeletePassModal(false); setDeletePassword(''); }} className="px-4 py-2 bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 rounded-lg text-sm font-medium transition-colors">Cancelar</button>
                <button type="button" onClick={handleEliminarCuenta} disabled={!deletePassword || deleting} className="px-4 py-2 disabled:opacity-50 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors">{deleting ? 'Eliminando...' : 'Eliminar Cuenta'}</button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
