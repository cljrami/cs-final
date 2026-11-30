// src/components/agencia/AgenciaAuthGuard.tsx
import { useEffect, useState } from 'react';

interface AgenciaAuthGuardProps {
  children: React.ReactNode;
}

export default function AgenciaAuthGuard({ children }: AgenciaAuthGuardProps) {
  const [checked, setChecked] = useState(false);
  const [authorized, setAuthorized] = useState(false);

  useEffect(() => {
    const token = localStorage.getItem('agencia_token');
    if (!token) {
      window.location.href = '/login-agencia';
      return;
    }
    fetch('/api/agencias/micuenta-status.php', {
      headers: { 'Authorization': `Bearer ${token}` }
    })
      .then(r => r.json())
      .then(data => {
        if (data.success) {
          setAuthorized(true);
        } else {
          localStorage.removeItem('agencia_token');
          localStorage.removeItem('agencia_data');
          window.location.href = '/login-agencia';
        }
      })
      .catch(() => {
        window.location.href = '/login-agencia';
      })
      .finally(() => setChecked(true));
  }, []);

  if (!checked) {
    return <div className="p-8 text-center text-gray-400">Cargando...</div>;
  }

  if (!authorized) return null;

  return <>{children}</>;
}
