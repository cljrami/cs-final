import { useEffect, useState } from 'react';
import { decodeNegocioToken } from '../../lib/negocioAuth';

export default function DirectorioOnboarding() {
  const [tokenValid, setTokenValid] = useState<boolean | null>(null);
  const [finishing, setFinishing] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    const t = localStorage.getItem('negocio_token');
    const tokenData = t ? decodeNegocioToken(t) : null;

    if (!t || !tokenData) {
      window.location.replace('/negocio/login');
      return;
    }
    if (!tokenData.exp || tokenData.exp < Date.now() / 1000) {
      localStorage.removeItem('negocio_token');
      localStorage.removeItem('negocio_data');
      window.location.replace('/negocio/login');
      return;
    }
    if (tokenData.primer_login === 0) {
      window.location.replace('/directorio/mi-plan');
      return;
    }
    setTokenValid(true);
  }, []);

  const finish = async () => {
    if (finishing) return;
    setFinishing(true);
    setError('');
    const token = localStorage.getItem('negocio_token') || '';
    try {
      const res = await fetch('/api/negocio/onboarding-completed.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Authorization: `Bearer ${token}`,
        },
      });
      const data = await res.json();
      if (data.success && data.token) {
        localStorage.setItem('negocio_token', data.token);
      }
    } catch {
      setError('No pudimos guardar tu progreso, pero puedes continuar.');
    }
    window.location.replace('/directorio/mi-plan');
  };

  if (tokenValid === null) {
    return (
      <div
        style={{ position: 'fixed', inset: 0, zIndex: 99999, background: 'rgba(0,0,0,0.9)', backdropFilter: 'blur(8px)' }}
        className="flex items-center justify-center"
      >
        <div className="text-center">
          <div className="w-16 h-16 mx-auto mb-4 bg-red-500/10 rounded-2xl flex items-center justify-center">
            <i className="fas fa-circle-notch fa-spin text-red-500 text-2xl" />
          </div>
          <p className="text-gray-400">Verificando sesión...</p>
        </div>
      </div>
    );
  }

  return (
    <div
      style={{ position: 'fixed', inset: 0, zIndex: 99999, background: 'rgba(0,0,0,0.9)', backdropFilter: 'blur(8px)' }}
      className="flex items-start md:items-center justify-center p-4 overflow-y-auto"
    >
      <div className="relative w-full max-w-xl my-4">
        <div className="relative bg-[#13131a] border border-gray-800 rounded-3xl p-6 md:p-8 text-center shadow-2xl">
          <div className="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[400px] h-[400px] bg-gradient-to-br from-red-500 to-red-600 opacity-10 rounded-full blur-[100px] pointer-events-none" />

          <div className="relative">
            <div className="w-20 h-20 mx-auto mb-5 bg-gradient-to-br from-red-500 to-red-600 rounded-2xl flex items-center justify-center shadow-xl">
              <i className="fas fa-store text-white text-3xl" />
            </div>

            <h2 className="text-2xl font-bold text-white mb-1">¡Bienvenido a tu panel de negocio!</h2>
            <p className="text-red-400 text-xs font-medium mb-3 uppercase tracking-wider">Empecemos</p>
            <p className="text-gray-400 text-sm leading-relaxed mb-6 max-w-md mx-auto">
              Desde aquí podrás crear tu anuncio para el <strong className="text-white">Directorio de Negocios</strong>,
              mantener tus datos de contacto al día y revisar el estado de publicación.
            </p>

            {error && (
              <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl flex items-center gap-2 mb-4">
                <i className="fas fa-exclamation-triangle" />
                {error}
              </div>
            )}

            <div className="grid grid-cols-2 gap-3 mb-6 text-left">
              {[
                { icon: 'fa-bullhorn', color: 'text-red-400', label: 'Crear mi anuncio', desc: 'Nombre, categoría y ciudad' },
                { icon: 'fa-circle-check', color: 'text-emerald-400', label: 'Estado', desc: 'Pendiente, publicado o rechazado' },
                { icon: 'fa-id-card', color: 'text-sky-400', label: 'Mis datos', desc: 'Contacto y contraseña' },
                { icon: 'fa-crown', color: 'text-amber-400', label: 'Mi plan', desc: 'Vigencia y beneficios' },
              ].map((c) => (
                <div key={c.label} className="bg-[#0a0a0f] border border-gray-800 rounded-xl p-3 flex items-center gap-3">
                  <div className="w-9 h-9 rounded-lg bg-[#1a1a24] flex items-center justify-center flex-shrink-0">
                    <i className={`fas ${c.icon} ${c.color} text-sm`} />
                  </div>
                  <div className="min-w-0">
                    <div className="text-sm text-gray-300 font-medium">{c.label}</div>
                    <div className="text-[11px] text-gray-500 truncate">{c.desc}</div>
                  </div>
                </div>
              ))}
            </div>

            <button
              onClick={finish}
              disabled={finishing}
              className={`w-full py-3 bg-gradient-to-r from-red-500 to-red-600 hover:from-red-400 hover:to-red-500 text-white font-semibold rounded-xl transition-all shadow-lg shadow-red-500/20 flex items-center justify-center gap-2 ${finishing ? 'opacity-70 cursor-wait' : ''}`}
            >
              <i className={`fas ${finishing ? 'fa-circle-notch fa-spin' : 'fa-arrow-right'}`} />
              {finishing ? 'Finalizando...' : 'Continuar a mi plan'}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
