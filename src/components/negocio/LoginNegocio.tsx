import { useState } from 'react';
import { API_BASE } from '../../lib/api';
import { setNegocioSession } from '../../lib/negocioAuth';

export default function LoginNegocio() {
  const [form, setForm] = useState({
    email: '',
    password: ''
  });
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    setForm({ ...form, [e.target.name]: e.target.value });
    setError('');
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');

    if (!form.email || !form.password) {
      setError('Completa todos los campos');
      return;
    }

    setLoading(true);
    try {
      const res = await fetch(`${API_BASE}/negocio/login.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email: form.email, password: form.password }),
      });
      const data = await res.json();
      if (data.success) {
        setNegocioSession(data.token, data.usuario);
        window.location.href = data.primerLogin === 1 ? '/directorio/onboarding' : '/directorio/panel';
      } else {
        setError(data.error || 'Credenciales inválidas');
      }
    } catch {
      setError('Error de conexión');
    } finally {
      setLoading(false);
    }
  };

  return (
    <form onSubmit={handleSubmit} className="space-y-5">
      {error && (
        <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-lg text-sm">
          {error}
        </div>
      )}

      <div>
        <label className="block text-gray-400 text-sm mb-1.5">Email</label>
        <input name="email" type="email" value={form.email} onChange={handleChange} placeholder="tu@email.com"
          className="w-full bg-[#1a1a2e] rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:bg-[#2a2a3e] transition-colors" />
      </div>

      <div>
        <label className="block text-gray-400 text-sm mb-1.5">Contraseña</label>
        <input name="password" type="password" value={form.password} onChange={handleChange} placeholder="••••••••"
          className="w-full bg-[#1a1a2e] rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:bg-[#2a2a3e] transition-colors" />
      </div>

      <button type="submit" disabled={loading}
        className="w-full bg-gradient-to-r from-red-500 to-red-600 text-white py-3 rounded-xl font-bold flex items-center justify-center gap-2 hover:opacity-90 transition-opacity disabled:opacity-50">
        {loading ? <i className="fas fa-circle-notch fa-spin" /> : <i className="fas fa-sign-in-alt" />}
        {loading ? 'Iniciando sesión...' : 'Iniciar sesión'}
      </button>

      <p className="text-center text-gray-500 text-sm mt-4">
        ¿Aún no tienes cuenta?{' '}
        <a href="/negocio/registro" className="text-red-400 hover:text-red-300">Regístrate aquí</a>
      </p>
      <p className="text-center text-gray-500 text-sm">
        <a href="/" className="text-admin-muted hover:text-ink transition-colors"><i className="fas fa-arrow-left mr-1"></i>Volver al sitio</a>
      </p>
    </form>
  );
}