// src/components/AgenciasListado.tsx
import { useState, useEffect, useMemo, useCallback } from 'react';
import { Skeleton } from './ui/Skeleton';
import AgenciaCard from './AgenciaCard';
import SearchAutocomplete from './ui/SearchAutocomplete';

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

export default function AgenciasListado() {
  const [agencias, setAgencias] = useState<Agencia[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [ciudadSeleccionada, setCiudadSeleccionada] = useState<string>('');

  interface Ciudad {
    id: number;
    nombre: string;
    orden?: number;
  }
  const [ciudades, setCiudades] = useState<Ciudad[]>([]);

  function normalizar(texto: string) {
    return texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
  }

  const cargarTodo = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const [agenciasRes, ciudadesRes] = await Promise.all([
        fetch('/api/agencias/publicas.php?_t=' + Date.now(), { credentials: 'include' }),
        fetch('/api/ciudades.php'),
      ]);
      const agenciasData: Response = await agenciasRes.json();
      if (!agenciasData.success) throw new Error(agenciasData.error || 'Error al cargar agencias');
      setAgencias(agenciasData.agencias ?? []);

      const ciudadesJson = await ciudadesRes.json();
      const arr = ciudadesJson?.ciudades ?? ciudadesJson ?? [];
      const base: Ciudad[] = Array.isArray(arr) ? arr.map((c: any) => ({ id: Number(c.id), nombre: c.nombre, orden: c.orden })) : [];
      base.sort((a, b) => (a.orden ?? 0) - (b.orden ?? 0) || a.nombre.localeCompare(b.nombre));
      const nombresAgencias = agenciasData.agencias?.filter((a) => a.ciudad).map((a) => a.ciudad) ?? [];
      nombresAgencias.forEach((nombre) => {
        if (!base.some((c) => normalizar(c.nombre) === normalizar(nombre))) {
          base.push({ id: 0, nombre, orden: 9999 });
        }
      });
      setCiudades(base);
    } catch (err: any) {
      setError(err.message || 'Error de conexión');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    cargarTodo();
  }, [cargarTodo]);

  const conteoPorCiudad = useMemo(() => {
    const conteo: Record<string, number> = {};
    agencias.forEach((a) => {
      if (a.ciudad) conteo[normalizar(a.ciudad)] = (conteo[normalizar(a.ciudad)] ?? 0) + 1;
    });
    return conteo;
  }, [agencias]);

  const opcionesCiudades = useMemo(
    () =>
      ciudades.map((c, i) => ({
        id: c.id || i + 1,
        nombre: c.nombre,
        secondary: `${conteoPorCiudad[normalizar(c.nombre)] ?? 0} agencia${(conteoPorCiudad[normalizar(c.nombre)] ?? 0) !== 1 ? 's' : ''}`,
      })),
    [ciudades, conteoPorCiudad]
  );

  const agenciasFiltradas = useMemo(() => {
    if (!ciudadSeleccionada) return agencias;
    const clave = normalizar(ciudadSeleccionada);
    return agencias.filter((a) => a.ciudad && normalizar(a.ciudad) === clave);
  }, [agencias, ciudadSeleccionada]);

  if (loading) {
    return (
      <section className="py-12 bg-page">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <h2 className="text-3xl md:text-4xl font-bold text-white mb-4">Agencias</h2>
          <p className="text-gray-400 mb-8">Encuentra las mejores agencias en tu ciudad</p>
          <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
            {[...Array(6)].map((_, i) => (
              <div key={i} className="rounded-2xl bg-gray-800/50 border border-gray-800 animate-pulse overflow-hidden">
                <div className="h-48 bg-gray-900/50" />
                <div className="p-4 space-y-3">
                  <div className="h-4 bg-gray-900/50 rounded w-3/4" />
                  <div className="h-3 bg-gray-900/50 rounded w-1/2" />
                </div>
              </div>
            ))}
          </div>
        </div>
      </section>
    );
  }

  if (error || agencias.length === 0) {
    return (
      <section className="py-12 bg-page">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div className="text-center py-24 text-gray-400">
            <i className="fas fa-building text-5xl mb-4 opacity-50" />
            <p className="text-lg">{error || 'No hay agencias disponibles'}</p>
            {error && <button onClick={fetchAgencias} className="mt-4 px-4 py-2 rounded-lg bg-red-600 text-white text-sm hover:bg-red-500 transition-colors">Reintentar</button>}
          </div>
        </div>
      </section>
    );
  }

  return (
    <section className="py-12 bg-page">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
          <div>
            <h2 className="text-3xl md:text-4xl font-bold text-white">Agencias</h2>
            <p className="text-gray-400 mt-2">Encuentra las mejores agencias en tu ciudad</p>
          </div>
        </div>

        <div className="w-full sm:max-w-sm mb-8">
          <SearchAutocomplete
            label="Filtrar por ciudad"
            icon="fa-map-marker-alt"
            itemIcon="fa-city"
            placeholder="Todas las ciudades"
            options={opcionesCiudades}
            value={ciudadSeleccionada}
            onChange={(v) => setCiudadSeleccionada(v)}
          />
        </div>

        <div className={`grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4`}>
          {agenciasFiltradas.map((a) => (
            <AgenciaCard key={a.id} agencia={a} />
          ))}
        </div>

        <div className="mt-8 text-center text-sm text-gray-500">
          {agenciasFiltradas.length} de {agencias.length} agencias
        </div>
      </div>
    </section>
  );
}
