// src/components/NegociosHome.tsx
import { useState, useEffect, useCallback } from 'react';
import { Skeleton } from './ui/Skeleton';
import NegocioCard from './NegocioCard';

interface Negocio {
  id: number;
  uid?: string;
  origen?: 'negocio' | 'anuncio';
  nombre: string;
  slug: string;
  categoria: string;
  ciudad_nombre?: string | null;
  logo_url?: string | null;
  portada_url?: string | null;
  destacado?: number;
}

interface Response {
  success: boolean;
  negocios: Negocio[];
  error?: string;
}

const normalizar = (texto: string) =>
  texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();

export default function NegociosHome({ ciudad }: { ciudad?: string }) {
  const [negocios, setNegocios] = useState<Negocio[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const fetchNegocios = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const res = await fetch('/api/directorio/listado.php?page=1&limit=12&_t=' + Date.now(), {
        credentials: 'include',
      });
      const data: Response = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al cargar negocios');
      setNegocios(data.negocios ?? []);
    } catch (err: any) {
      setError(err.message || 'Error de conexión');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchNegocios();
  }, [fetchNegocios]);

  const enCiudad = Boolean(ciudad);
  const visibles = ciudad
    ? negocios.filter((n) => n.ciudad_nombre && normalizar(n.ciudad_nombre) === normalizar(ciudad))
    : negocios;

  if (loading) {
    return (
      <section className={enCiudad ? 'py-8' : 'py-12 bg-page'}>
        <div className={enCiudad ? '' : 'max-w-7xl mx-auto px-4 sm:px-6 lg:px-8'}>
          <h2 className="text-2xl font-bold text-white mb-6">{enCiudad ? `Negocios en ${ciudad}` : 'Negocios'}</h2>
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
          <h2 className="text-2xl font-bold text-white mb-6">Negocios</h2>
          {error ? (
            <p className="text-red-400 text-sm">{error}</p>
          ) : (
            <p className="text-gray-500 text-sm">No hay negocios disponibles</p>
          )}
        </div>
      </section>
    );
  }

  return (
    <section className={enCiudad ? 'py-8' : 'py-12 bg-page'}>
      <div className={enCiudad ? '' : 'max-w-7xl mx-auto px-4 sm:px-6 lg:px-8'}>
        <div className="flex items-center justify-between mb-6">
          <h2 className="text-2xl font-bold text-white">{enCiudad ? `Negocios en ${ciudad}` : 'Negocios'}</h2>
          {!enCiudad && (
            <a
              href="/directorio"
              className="text-sm text-red-400 hover:text-red-300 transition-colors font-medium"
            >
              Ver todos <i className="fas fa-arrow-right ml-1"></i>
            </a>
          )}
        </div>
        <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
          {visibles.map((n) => (
            <NegocioCard key={n.uid || `${n.origen}-${n.id}`} negocio={n} />
          ))}
        </div>
      </div>
    </section>
  );
}
