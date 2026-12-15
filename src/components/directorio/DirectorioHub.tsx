import { useEffect, useState, useCallback } from 'react';
import SearchAutocomplete from '../../components/ui/SearchAutocomplete';
import { Skeleton } from '../ui/Skeleton';
import BannerRotativo from '../BannerRotativo';

interface Negocio {
  id: number;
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
  portada_url?: string;
  destacado: number;
  ciudad_nombre?: string;
  estado: string;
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
  const [ciudadNombre, setCiudadNombre] = useState<string>('');
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(false);
  const [total, setTotal] = useState(0);
  const [hasLoaded, setHasLoaded] = useState(false);
  const [activeChip, setActiveChip] = useState<string>('');

  const getCategoria = (slug?: string) => categorias.find(c => c.slug === slug);
  const getImagen = (n: Negocio) => n.portada_url || n.logo_url || '';


  const CATEGORY_CHIPS: { slug: string; nombre: string; icono: string; color: string }[] = [
    { slug: 'restaurante', nombre: 'Restaurante', icono: 'fa-utensils', color: '#ef4444' },
    { slug: 'hotel', nombre: 'Hotel', icono: 'fa-bed', color: '#a855f7' },
    { slug: 'restaurante-bar', nombre: 'Bar', icono: 'fa-glass-martini', color: '#3b82f9' },
    { slug: 'clinica', nombre: 'ClÃ­nica', icono: 'fa-hospital', color: '#10b981' },
    { slug: 'tienda', nombre: 'Tienda', icono: 'fa-store', color: '#f59e0b' },
    { slug: 'restaurante-cafe', nombre: 'CafÃ©', icono: 'fa-coffee', color: '#6b7280' },
    { slug: 'servicio', nombre: 'Servicio', icono: 'fa-tools', color: '#8b5cf6' },
    { slug: 'otro', nombre: 'Otro', icono: 'fa-tag', color: '#6b7280' },
  ];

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
      console.error('Error cargando catÃ¡logos:', e);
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

    try {
      const res = await fetch(`/api/directorio/listado.php?${params}`);
      const data = await res.json();
      if (data.success) {
        setNegocios(reset ? data.negocios : [...negocios, ...data.negocios]);
        setTotal(data.pagination.total);
        setHasMore(data.pagination.has_more);
        setPage(p);
      }
    } catch {
      // silencioso
    } finally {
      setLoading(false);
      setHasLoaded(true);
    }
  };

  useEffect(() => {
    fetchNegocios(1, true);
  }, [search, categoria, ciudadId]);

  const ciudadOptions = ciudades.map(c => ({ id: c.id, nombre: c.nombre }));
  const categoriaOptions = categorias.map(c => ({ id: c.id, nombre: c.nombre, slug: c.slug }));

  const clearFilters = () => {
    setSearch('');
    setCategoria('');
    setCiudadId('');
    setActiveChip('');
  };

  const selectChip = (slug: string) => {
    setActiveChip(slug === activeChip ? '' : slug);
    const encontrado = categorias.find(c => c.slug === slug);
    setCategoria(encontrado ? encontrado.slug : '');
  };

  return (
    <div className="max-w-7xl mx-auto px-6 py-12">
      <BannerRotativo ubicacion="directorio_top" />

      {/* Hero Section */}
      <div className="relative rounded-3xl bg-gradient-to-br from-red-900/20 to-red-950 border border-red-500/10 p-8 mb-12 overflow-hidden">
        <div className="absolute inset-0 bg-[url('https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?w=1200&q=80')] opacity-20 blur-md" />
        <div className="relative z-10">
          <h1 className="text-4xl md:text-5xl font-bold text-white mb-4">Directorio de Negocios</h1>
          <p className="text-gray-200 text-lg mb-6 max-w-xl">
            Encuentra los mejores negocios y servicios en tu ciudad.
          </p>
          <div className="flex flex-wrap gap-2">
            {CATEGORY_CHIPS.slice(0, 6).map(chip => (
              <button
                key={chip.slug}
                onClick={() => selectChip(chip.slug)}
                className={`px-4 py-2 rounded-full text-xs font-medium transition-all ${
                  activeChip === chip.slug
                    ? 'bg-red-500 text-white shadow-lg'
                    : 'bg-[#2a2a3e] border border-[#2a2a3e] text-gray-300 hover:bg-[#2a2a3e] hover:text-white'
                }`}
              >
                <i className={`fas ${chip.icono} mr-1.5`} />
                {chip.nombre}
              </button>
            ))}
          </div>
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
            className="w-full bg-[#2a2a3e] rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:bg-[#2a2a3e] transition-colors"
          />
        </div>
        <div>
          <SearchAutocomplete
            label="Categoría"
            icon="fa-tag"
            options={categorias.map(c => ({ id: c.id, nombre: c.nombre, icono: c.icono }))}
            value={categoria}
            onChange={(nombre) => setCategoria(nombre)}
          />
        </div>
        <div>
          <SearchAutocomplete
            label="Ciudad"
            icon="fa-map-marker-alt"
            options={ciudades.map(c => ({ id: c.id, nombre: c.nombre }))}
            value={ciudadNombre || ''}
            onChange={(nombre) => setCiudadNombre(nombre)}
            onSelect={(opt) => setCiudadId(opt.id)}
          />
        </div>
      </div>

      {loading && (
        <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4" aria-busy="true">
          {Array.from({ length: 12 }).map((_, i) => (
            <div key={i} className="group rounded-2xl bg-[#2a2a3e] border border-[#2a2a3e] overflow-hidden">
              <div className="relative aspect-[3/4] bg-[#0f0f23] overflow-hidden">
                <Skeleton className="w-full h-full !rounded-none" />
              </div>
              <div className="p-3 space-y-2">
                <Skeleton width="70%" height={16} />
                <Skeleton width="50%" height={12} />
              </div>
            </div>
          ))}
        </div>
      )}

      {!loading && hasLoaded && negocios.length === 0 && (
        <div className="text-center py-24 text-gray-400">
          <i className="fas fa-store text-5xl mb-4 opacity-50" />
          <p className="text-lg">No se encontraron negocios</p>
          <p className="text-sm mt-1 text-gray-500">Prueba ajustando los filtros de búsqueda</p>
        </div>
      )}

      <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
        {negocios.map(n => (
          <a key={n.id} href={`/directorio/negocio/${n.slug}`} className="group rounded-2xl bg-[#2a2a3e] border border-[#2a2a3e] hover:border-red-500/50 overflow-hidden transition-all hover:-translate-y-0.5 hover:shadow-xl">
            <div className="relative aspect-[3/4] bg-[#0f0f23] overflow-hidden">
              {getImagen(n) ? (
                <img src={getImagen(n)} alt={n.nombre} className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" />
              ) : (
                <div className="w-full h-full flex items-center justify-center">
                  <i className="fas fa-store text-5xl text-red-400/60" />
                </div>
              )}
              {n.categoria && (
                <div className="absolute top-3 left-3 flex items-center gap-1 px-2 py-0.5 rounded-lg bg-[#0f0f23]/80 backdrop-blur-sm border border-white/10 text-[11px] font-bold text-white uppercase tracking-tight">
                  <i className={`fas ${getCategoria(n.categoria)?.icono || 'fa-tag'} text-[10px]`} />
                  <span>{getCategoria(n.categoria)?.nombre || n.categoria}</span>
                </div>
              )}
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

      {hasMore && !loading && (
        <div className="flex justify-center mt-10">
          <button onClick={() => fetchNegocios(page + 1, false)} className="px-6 py-3 rounded-xl bg-gradient-to-r from-red-500 to-red-600 text-white font-semibold flex items-center justify-center gap-2 hover:opacity-90 transition-all">
            <i className="fas fa-plus-circle mr-2" />
            Cargar mÃ¡s
          </button>
        </div>
      )}

      {hasLoaded && (
        <div className="mt-8 text-sm text-gray-400 text-center">{total} negocios encontrados</div>
      )}
    </div>
  );
}
