// src/components/directorio/NegocioAuthGuard.tsx
import { useState, useEffect } from 'react';
import { decodeNegocioToken, clearNegocioSession } from '../../lib/negocioAuth';

interface Props {
  children: React.ReactNode;
}

export default function NegocioAuthGuard({ children }: Props) {
  const [authState, setAuthState] = useState<'checking' | 'auth'>('checking');

  useEffect(() => {
    const token = localStorage.getItem('negocio_token');

    if (!token) {
      window.location.replace('/negocio/login');
      return;
    }

    const tokenData = decodeNegocioToken(token);
    if (!tokenData || !tokenData.exp || tokenData.exp < Date.now() / 1000) {
      clearNegocioSession();
      window.location.replace('/negocio/login');
      return;
    }

    // Primera sesión: completar el onboarding antes de entrar al panel.
    if (tokenData.primer_login === 1) {
      window.location.replace('/directorio/onboarding');
      return;
    }

    fetch('/api/negocio/perfil.php', {
      headers: { Authorization: `Bearer ${token}` },
    })
      .then((res) => {
        if (!res.ok) throw new Error('Cuenta no disponible');
        return res.json();
      })
      .then((data) => {
        if (!data.success) throw new Error('Cuenta no disponible');
        setAuthState('auth');
      })
      .catch(() => {
        clearNegocioSession();
        window.location.replace('/negocio/login');
      });
  }, []);

  if (authState === 'checking') {
    return (
      <div className="min-h-[60vh] flex items-center justify-center">
        <div className="text-center">
          <div className="w-16 h-16 mx-auto mb-4 bg-red-500/10 rounded-2xl flex items-center justify-center">
            <i className="fas fa-circle-notch fa-spin text-red-500 text-2xl"></i>
          </div>
          <p className="text-gray-400">Verificando sesión...</p>
        </div>
      </div>
    );
  }

  return <>{children}</>;
}
