import { useState } from 'react';
import { API_BASE } from '../../lib/api';
import { setNegocioSession } from '../../lib/negocioAuth';

export default function RegistroNegocio() {
  const [form, setForm] = useState({
    nombre: '',
    email: '',
    password: '',
    telefono: ''
  });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [loading, setLoading] = useState(false);
  const [generalError, setGeneralError] = useState('');

  const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    setForm({ ...form, [e.target.name]: e.target.value });
    setErrors({ ...errors, [e.target.name]: '' });
    setGeneralError('');
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setGeneralError('');

    const errs: Record<string, string> = {};
    if (form.nombre.trim().length < 3) errs.nombre = 'Mínimo 3 caracteres';
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email)) errs.email = 'Email inválido';
    if (form.password.length < 6) errs.password = 'Mínimo 6 caracteres';
    if (form.telefono && !/^\+?\d{7,20}$/.test(form.telefono.replace(/[\s\-\(\)]/g, ''))) errs.telefono = 'Teléfono inválido';

    setErrors(errs);
    if (Object.keys(errs).length) return;

    setLoading(true);
    try {
      const res = await fetch(`${API_BASE}/negocio/registro.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(form),
      });
      const data = await res.json();
      if (data.success) {
        setGeneralError('');
        setNegocioSession(data.token, data.usuario);
        window.location.href = '/directorio/onboarding';
      } else {
        setErrors(data.fieldErrors || {});
        setGeneralError(data.error || 'Error al registrar');
      }
    } catch {
      setGeneralError('Error de conexión');
    } finally {
      setLoading(false);
    }
  };

  return (
    <form onSubmit={handleSubmit} className="space-y-5">
      {generalError && (
        <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-lg text-sm">
          {generalError}
        </div>
      )}

      <div>
        <label className="block text-gray-400 text-sm mb-1.5">Nombre del negocio</label>
        <input name="nombre" value={form.nombre} onChange={handleChange} placeholder="Nombre del negocio"
          className="w-full bg-[#1a1a2e] rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:bg-[#2a2a3e] transition-colors" />
        {errors.nombre && <p className="text-red-400 text-xs mt-1">{errors.nombre}</p>}
      </div>

      <div>
        <label className="block text-gray-400 text-sm mb-1.5">Email</label>
        <input name="email" type="email" value={form.email} onChange={handleChange} placeholder="tu@email.com"
          className="w-full bg-[#1a1a2e] rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:bg-[#2a2a3e] transition-colors" />
        {errors.email && <p className="text-red-400 text-xs mt-1">{errors.email}</p>}
      </div>

      <div>
        <label className="block text-gray-400 text-sm mb-1.5">Contraseña</label>
        <input name="password" type="password" value={form.password} onChange={handleChange} placeholder="Mínimo 6 caracteres"
          className="w-full bg-[#1a1a2e] rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:bg-[#2a2a3e] transition-colors" />
        {errors.password && <p className="text-red-400 text-xs mt-1">{errors.password}</p>}
      </div>

      <div>
        <label className="block text-gray-400 text-sm mb-1.5">Teléfono</label>
        <input name="telefono" type="tel" value={form.telefono} onChange={handleChange} placeholder="+56 9 1234 5678"
          className="w-full bg-[#1a1a2e] rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:bg-[#2a2a3e] transition-colors" />
        {errors.telefono && <p className="text-red-400 text-xs mt-1">{errors.telefono}</p>}
      </div>

      <button type="submit" disabled={loading}
        className="w-full bg-gradient-to-r from-red-500 to-red-600 text-white py-3 rounded-xl font-bold flex items-center justify-center gap-2 hover:opacity-90 transition-opacity disabled:opacity-50">
        {loading ? <i className="fas fa-circle-notch fa-spin" /> : <i className="fas fa-user-plus" />}
        {loading ? 'Creando cuenta...' : 'Crear cuenta'}
      </button>

      <p className="text-center text-gray-500 text-sm mt-4">
        ¿Ya tienes cuenta?{' '}
        <a href="/negocio/login" className="text-red-400 hover:text-red-300">Inicia sesión</a>
      </p>
      <p className="text-center text-gray-500 text-sm">
        ¿Eres escort o agencia? <a href="/" className="text-admin-muted hover:text-ink transition-colors">Volver al sitio</a>
      </p>
    </form>
  );
}