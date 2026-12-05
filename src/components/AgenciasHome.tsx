// src/components/AgenciasHome.tsx
import { useState, useEffect, useCallback } from 'react';
import { Skeleton } from './ui/Skeleton';
import AgenciaCard from './AgenciaCard';

interface Agencia {
  id: number;
  nombre: string;
  slug: string;
  ciudad: string | null;
  logo_url: string | null;
}

interface Response {
  success: boolean;
  agencias: Agencia[];
}

const normalizar = (texto: string) =>
  texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();

export default function AgenciasHome({ ciudad }: { ciudad?: string }) {
  const [agencias, setAgencias] = useState<Agencia[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const fetchAgencias = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const res = await fetch('/api/agencias/publicas.php?_t=' + Date.now(), {
        credentials: 'include',
      });
      const data: Response = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al cargar agencias');
      setAgencias(data.agencias ?? []);
    } catch (err: any) {
      setError(err.message || 'Error de conexión');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchAgencias();
  }, [fetchAgencias]);

  const enCiudad = Boolean(ciudad);
  const visibles = ciudad
    ? agencias.filter((a) => a.ciudad && normalizar(a.ciudad) === normalizar(ciudad))
    : agencias;

  if (loading) {
    return (
      <section className={enCiudad ? 'py-8' : 'py-12 bg-page'}>
        <div className={enCiudad ? '' : 'max-w-7xl mx-auto px-4 sm:px-6 lg:px-8'}>
          <h2 className="text-2xl font-bold text-white mb-6">{enCiudad ? `Agencias en ${ciudad}` : 'Agencias'}</h2>
          <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
            {[...Array(6)].map((_, i) => (
              <Skeleton key={i} borderRadius="1rem" height={260} />
            ))}
          </div>
        </div>
      </section>
    );
  }

  if (error || visibles.length === 0) {
    if (enCiudad) return null;
    return (
      <section className="py-12 bg-page">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <h2 className="text-2xl font-bold text-white mb-6">Agencias</h2>
          {error ? (
            <p className="text-red-400 text-sm">{error}</p>
          ) : (
            <p className="text-gray-500 text-sm">No hay agencias disponibles</p>
          )}
        </div>
      </section>
    );
  }

  return (
    <section className={enCiudad ? 'py-8' : 'py-12 bg-page'}>
      <div className={enCiudad ? '' : 'max-w-7xl mx-auto px-4 sm:px-6 lg:px-8'}>
        <div className="flex items-center justify-between mb-6">
          <h2 className="text-2xl font-bold text-white">{enCiudad ? `Agencias en ${ciudad}` : 'Agencias'}</h2>
          {!enCiudad && (
            <a
              href="/agencias"
              className="text-sm text-red-400 hover:text-red-300 transition-colors font-medium"
            >
              Ver todas <i className="fas fa-arrow-right ml-1"></i>
            </a>
          )}
        </div>
        <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
          {visibles.map((a) => (
            <AgenciaCard key={a.id} agencia={a} />
          ))}
        </div>
      </div>
    </section>
  );
}
