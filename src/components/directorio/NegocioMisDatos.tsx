import { useEffect, useState } from 'react';
import { negocioFetch, getNegocioData } from '../../lib/negocioAuth';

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
    </div>
  );
}
