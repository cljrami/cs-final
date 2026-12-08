import { useEffect, useState, useCallback } from 'react';

interface Negocio {
  id: number;
  uid?: string;
  origen: 'negocio' | 'anuncio';
  nombre: string;
  slug: string;
  categoria: string;
  descripcion?: string;
  direccion?: string;
  telefono?: string;
  whatsapp?: string;
  web?: string;
  instagram?: string;
  logo_url?: string;
  destacado: number;
  ciudad_nombre?: string;
  estado?: string;
}

interface Categoria {
  id: number;
  nombre: string;
  slug: string;
  icono?: string;
  color?: string;
}

interface Ciudad {
  id: number;
  nombre: string;
}

export default function DirectorioHub() {
  const [negocios, setNegocios] = useState<Negocio[]>([]);
  const [loading, setLoading] = useState(true);
  const [categorias, setCategorias] = useState<Categoria[]>([]);
  const [ciudades, setCiudades] = useState<Ciudad[]>([]);
  const [search, setSearch] = useState('');
  const [categoria, setCategoria] = useState('');
  const [ciudadId, setCiudadId] = useState<number | ''>('');
  const [destacado, setDestacado] = useState<number | ''>('');
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(false);
  const [total, setTotal] = useState(0);
  const [activeChip, setActiveChip] = useState<string>('');

  const fetchData = useCallback(async () => {
    try {
      const [catRes, cityRes] = await Promise.all([
        fetch('/api/directorio/categorias.php'),
        fetch('/api/directorio/ciudades.php'),
      ]);
      const catData = await catRes.json();
      const cityData = await cityRes.json();
      if (catData.success) setCategorias(catData.categorias);
      if (cityData.success) setCiudades(cityData.ciudades);
    } catch (e) {
      console.error('Error cargando catálogos:', e);
    }
  }, []);

  useEffect(() => {
    fetchData();
  }, [fetchData]);

  const fetchNegocios = async (p: number, reset = false) => {
    setLoading(true);
    const params = new URLSearchParams();
    params.set('page', String(p));
    params.set('limit', '20');
    if (search) params.set('search', search);
    if (categoria) params.set('categoria', categoria);
    if (ciudadId) params.set('ciudad_id', String(ciudadId));
    if (destacado) params.set('destacado', String(destacado));

    try {
      const res = await fetch(`/api/directorio/listado.php?${params}`);
      const data = await res.json();
      if (data.success) {
        setNegocios((prev) => (reset ? data.negocios : [...prev, ...data.negocios]));
        setTotal(data.pagination.total);
        setHasMore(data.pagination.has_more);
        setPage(p);
      }
    } catch {
      // silencioso
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchNegocios(1, true);
  }, [search, categoria, ciudadId, destacado]);

  const clearFilters = () => {
    setSearch('');
    setCategoria('');
    setCiudadId('');
    setDestacado('');
    setActiveChip('');
  };

  const selectChip = (slug: string) => {
    const next = slug === activeChip ? '' : slug;
    setActiveChip(next);
    setCategoria(next);
  };

  const catLabel = (slug: string) =>
    categorias.find((c) => c.slug === slug)?.nombre || slug.replace(/[-_]/g, ' ');
  const catIcon = (slug: string) =>
    categorias.find((c) => c.slug === slug)?.icono || 'fa-store';

  const chips = categorias.slice(0, 6);
  const destacados = negocios.filter((n) => Number(n.destacado) === 1);
  const regulares = negocios.filter((n) => Number(n.destacado) !== 1);

  return (
    <div className="max-w-7xl mx-auto px-6 py-12">
      {/* Hero Section */}
      <div className="relative rounded-3xl bg-gradient-to-br from-red-900/20 to-red-950 border border-red-500/10 p-8 mb-12 overflow-hidden">
        <div className="absolute inset-0 bg-[url('https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?w=1200&q=80')] opacity-20 blur-md" />
        <div className="relative z-10">
          <h1 className="text-4xl md:text-5xl font-bold text-white mb-4">Directorio de Negocios</h1>
          <p className="text-gray-200 text-lg mb-6 max-w-xl">
            Encuentra los mejores negocios y servicios en tu ciudad.
          </p>
          {chips.length > 0 && (
            <div className="flex flex-wrap gap-2">
              {chips.map((chip) => (
                <button
                  key={chip.slug}
                  onClick={() => selectChip(chip.slug)}
                  className={`px-4 py-2 rounded-full text-xs font-medium transition-all ${
                    activeChip === chip.slug
                      ? 'bg-red-500 text-white shadow-lg'
                      : 'bg-[#2a2a3e] border border-[#2a2a3e] text-gray-300 hover:text-white'
                  }`}
                >
                  <i className={`fas ${chip.icono || 'fa-store'} mr-1.5`} />
                  {chip.nombre}
                </button>
              ))}
            </div>
          )}
        </div>
      </div>

      {/* Filtros */}
      <div className="grid md:grid-cols-4 gap-4 mb-10">
        <div className="md:col-span-2">
          <label className="block text-gray-400 text-sm mb-1.5">Buscar negocio</label>
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Nombre, descripción o servicio"
            className="w-full bg-[#2a2a3e] rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:ring-1 focus:ring-red-500/50 transition-colors"
          />
        </div>
        <div>
          <label className="block text-gray-400 text-sm mb-1.5">Categoría</label>
          <select
            value={categoria}
            onChange={(e) => {
              setCategoria(e.target.value);
              setActiveChip(e.target.value);
            }}
            className="w-full bg-[#2a2a3e] rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:ring-1 focus:ring-red-500/50 transition-colors"
          >
            <option value="">Todas las categorías</option>
            {categorias.map((c) => (
              <option key={c.id} value={c.slug}>{c.nombre}</option>
            ))}
          </select>
        </div>
        <div>
          <label className="block text-gray-400 text-sm mb-1.5">Ciudad</label>
          <select
            name="ciudad_id"
            value={ciudadId}
            onChange={(e) => setCiudadId(e.target.value)}
            className="w-full bg-[#2a2a3e] rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:ring-1 focus:ring-red-500/50 transition-colors"
          >
            <option value="">Todas las ciudades</option>
            {ciudades.map((c) => (
              <option key={c.id} value={c.id}>{c.nombre}</option>
            ))}
          </select>
        </div>
        <div>
          <label className="block text-gray-400 text-sm mb-1.5">Destacados</label>
          <select
            name="destacado"
            value={destacado}
            onChange={(e) => setDestacado(e.target.value)}
            className="w-full bg-[#2a2a3e] rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:ring-1 focus:ring-red-500/50 transition-colors"
          >
            <option value="">Todos</option>
            <option value="1">Solo destacados</option>
          </select>
        </div>
      </div>

      {/* Destacados */}
      {destacados.length > 0 && (
        <div className="mb-8">
          <div className="flex items-center justify-between mb-4">
            <h2 className="text-xl font-bold text-white flex items-center gap-2">
              <i className="fas fa-star text-yellow-400" /> Destacados
            </h2>
            <button onClick={clearFilters} className="text-sm text-red-400 hover:text-red-300">
              Ver todo
            </button>
          </div>
          <div className="grid sm:grid-cols-3 lg:grid-cols-5 gap-4">
            {destacados.map((n) => (
              <a
                key={n.uid || `${n.origen}-${n.id}`}
                href={`/directorio/negocio/${n.slug}`}
                className="group rounded-2xl bg-[#2a2a3e] border border-[#2a2a3e] hover:border-red-500/50 overflow-hidden transition-all hover:-translate-y-1 hover:shadow-xl"
              >
                <div className="relative aspect-[3/4] bg-[#0f0f23] overflow-hidden">
                  {n.logo_url ? (
                    <img
                      src={n.logo_url}
                      alt={n.nombre}
                      className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                    />
                  ) : (
                    <div className="w-full h-full flex items-center justify-center">
                      <i className="fas fa-store text-4xl text-red-400/60" />
                    </div>
                  )}
                  <div className="absolute top-3 left-3 flex items-center gap-1 px-2 py-0.5 rounded-lg bg-[#0f0f23]/80 backdrop-blur text-[10px] text-gray-200">
                    <i className={`fas ${catIcon(n.categoria)} text-red-400 text-xs`} />
                    <span>{catLabel(n.categoria)}</span>
                  </div>
                  <div className="absolute top-3 right-3 px-2 py-0.5 rounded-md bg-yellow-500 text-yellow-900 text-[10px] font-bold uppercase tracking-wide">
                    Destacado
                  </div>
                </div>
                <div className="p-3">
                  <div className="font-semibold text-white group-hover:text-red-300 transition-colors truncate">{n.nombre}</div>
                  <div className="text-xs text-gray-400 mt-1 flex items-center gap-1">
                    <i className="fas fa-map-marker-alt text-red-400/70" />
                    <span>{n.ciudad_nombre || 'Ciudad'}</span>
                  </div>
                </div>
              </a>
            ))}
          </div>
        </div>
      )}

      {/* Listado principal */}
      {!loading && negocios.length === 0 && (
        <div className="text-center py-24 text-gray-400">
          <i className="fas fa-store text-5xl mb-4 opacity-50" />
          <p className="text-lg">No se encontraron negocios</p>
          <p className="text-sm mt-1 text-gray-500">Prueba ajustando los filtros de búsqueda</p>
        </div>
      )}

      <div className={`grid sm:grid-cols-2 lg:grid-cols-3 gap-6 ${destacados.length > 0 ? 'mt-8' : ''}`}>
        {regulares.map((n) => (
          <a
            key={n.uid || `${n.origen}-${n.id}`}
            href={`/directorio/negocio/${n.slug}`}
            className="group rounded-2xl bg-[#2a2a3e] border border-[#2a2a3e] hover:border-red-500/50 overflow-hidden transition-all hover:-translate-y-0.5 hover:shadow-xl"
          >
            <div className="relative aspect-[3/4] bg-[#0f0f23] overflow-hidden">
              {n.logo_url ? (
                <img
                  src={n.logo_url}
                  alt={n.nombre}
                  className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                />
              ) : (
                <div className="w-full h-full flex items-center justify-center">
                  <i className="fas fa-store text-5xl text-red-400/60" />
                </div>
              )}
              <div className="absolute top-3 left-3 flex items-center gap-1 px-2 py-0.5 rounded-lg bg-[#0f0f23]/80 backdrop-blur text-[10px] text-gray-200">
                <i className={`fas ${catIcon(n.categoria)} text-red-400 text-xs`} />
                <span>{catLabel(n.categoria)}</span>
              </div>
            </div>
            <div className="p-3">
              <div className="font-semibold text-white group-hover:text-red-300 transition-colors truncate">{n.nombre}</div>
              <div className="text-xs text-gray-400 mt-1 flex items-center gap-1">
                <i className="fas fa-map-marker-alt text-red-400/70" />
                <span>{n.ciudad_nombre || 'Ciudad'}</span>
              </div>
            </div>
          </a>
        ))}
      </div>

      {loading && (
        <div className="flex justify-center py-10">
          <i className="fas fa-circle-notch fa-spin text-2xl text-red-500" />
        </div>
      )}

      {hasMore && !loading && (
        <div className="flex justify-center mt-10">
          <button
            onClick={() => fetchNegocios(page + 1, false)}
            className="px-6 py-3 rounded-xl bg-gradient-to-r from-red-500 to-red-600 text-white font-semibold flex items-center justify-center gap-2 hover:opacity-90 transition-all"
          >
            <i className="fas fa-plus-circle" />
            Cargar más
          </button>
        </div>
      )}

      <div className="mt-8 text-sm text-gray-400 text-center">{total} negocios encontrados</div>
    </div>
  );
}
