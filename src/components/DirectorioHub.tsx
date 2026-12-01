import { useEffect, useState, useMemo, useCallback } from 'react';
import AutocompleteField from './ui/AutocompleteField';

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
  destacado: number;
  ciudad_nombre?: string;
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
  slug: string;
}

const CATEGORY_CHIPS: { slug: string; nombre: string; icono: string; color: string }[] = [
  { slug: 'motel', nombre: 'Motel', icono: 'fa-bed', color: '#ef4444' },
  { slug: 'sauna', nombre: 'Sauna', icono: 'fa-sauna', color: '#a855f7' },
  { slug: 'night_club', nombre: 'Night Club', icono: 'fa-music', color: '#f59e0b' },
  { slug: 'discoteca', nombre: 'Discoteca', icono: 'fa-cocktail', color: '#ec4899' },
  { slug: 'sex_shop', nombre: 'Sex Shop', icono: 'fa-store', color: '#dc2626' },
  { slug: 'bar', nombre: 'Bar', icono: 'fa-glass-martini', color: '#3b82f6' },
  { slug: 'masaje', nombre: 'Masaje', icono: 'fa-hands', color: '#10b981' },
  { slug: 'otro', nombre: 'Otro', icono: 'fa-tag', color: '#6b7280' },
];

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

  const fetchData = useCallback(() => {
    fetch('/api/directorio/categorias.php').then(r => r.json()).then(d => { if (d.success) setCategorias(d.categorias); });
    fetch('/api/directorio/ciudades.php').then(r => r.json()).then(d => { if (d.success) setCiudades(d.ciudades); });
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
    const res = await fetch(`/api/directorio/listado.php?${params}`);
    const data = await res.json();
    if (data.success) {
      setNegocios(reset ? data.negocios : [...negocios, ...data.negocios]);
      setTotal(data.pagination.total);
      setHasMore(data.pagination.has_more);
      setPage(p);
    }
    setLoading(false);
  };

  useEffect(() => {
    fetchNegocios(1, true);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search, categoria, ciudadId, destacado]);

  const ciudadOptions = useMemo(() => ciudades.map(c => ({ id: c.id, nombre: c.nombre })), [ciudades]);
  const categoriaOptions = useMemo(() => categorias.map(c => ({ id: c.id, nombre: c.nombre, slug: c.slug })), [categorias]);

  const clearFilters = () => {
    setSearch('');
    setCategoria('');
    setCiudadId('');
    setDestacado('');
    setActiveChip('');
  };

  const selectChip = (slug: string) => {
    setActiveChip(slug === activeChip ? '' : slug);
    const found = categorias.find(c => c.slug === slug);
    setCategoria(found ? found.slug : '');
  };

  const featured = negocios.filter(n => n.destacado === 1);
  const regular = negocios.filter(n => n.destacado !== 1);

  return (
    <div className="max-w-7xl mx-auto px-6 py-12">
      {/* Hero Section */}
      <div className="relative rounded-3xl bg-gradient-to-br from-red-900/20 to-red-950 border border-red-500/10 p-8 mb-12 overflow-hidden">
        <div className="absolute inset-0 bg-[url('https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?w=1200&q=80')] opacity-20 blur-md" />
        <div className="relative z-10">
          <h1 className="text-4xl md:text-5xl font-bold text-white mb-4">Directorio de Negocios</h1>
          <p className="text-gray-200 text-lg mb-6 max-w-xl">
            Encuentra moteles, saunas, night clubs, discotecas, sex shops, bares y masajes en tu ciudad. 
            Los mejores establecimientos para adultos en Chile.
          </p>
          <div className="flex flex-wrap gap-2">
            {CATEGORY_CHIPS.slice(0, 4).map(chip => (
              <button
                key={chip.slug}
                onClick={() => selectChip(chip.slug)}
                className={`px-4 py-2 rounded-full text-xs font-medium transition-all ${
                  activeChip === chip.slug
                    ? 'bg-red-500 text-white shadow-lg'
                    : 'bg-red-900/30 border border-red-500/20 text-red-300 hover:bg-red-500/20 hover:text-white'
                }`}
              >
                <i className={`fas ${chip.icono} mr-1.5`} /> {chip.nombre}
              </button>
            ))}
          </div>
        </div>
      </div>

      {/* Filtros */}
      <div className="grid md:grid-cols-4 gap-4 mb-10">
        <div className="md:col-span-2">
          <AutocompleteField
            label="Buscar establecimiento"
            icon="fa-search"
            placeholder="Nombre, descripción o servicio"
            options={[]}
            value={search}
            onChange={setSearch}
          />
        </div>
        <div>
          <AutocompleteField
            label="Categoría"
            icon="fa-tags"
            placeholder="Selecciona categoría"
            options={categoriaOptions}
            value={categorias.find(c => c.slug === categoria)?.nombre || ''}
            onChange={() => {}}
            onSelect={(opt) => { const found = categorias.find(c => c.id === opt.id); setCategoria(found ? found.slug : ''); setActiveChip(found?.slug || ''); }}
          />
        </div>
        <div>
          <AutocompleteField
            label="Ciudad"
            icon="fa-city"
            placeholder="Selecciona ciudad"
            options={ciudadOptions}
            value={ciudades.find(c => c.id === ciudadId)?.nombre || ''}
            onChange={() => {}}
            onSelect={(opt) => { const found = ciudades.find(c => c.id === opt.id); setCiudadId(found ? found.id : ''); }}
          />
        </div>
      </div>

      {/* Destacados */}
      {featured.length > 0 && (
        <div className="mb-8">
          <div className="flex items-center justify-between mb-4">
            <h2 className="text-xl font-bold text-white flex items-center gap-2">
              <i className="fas fa-star text-yellow-400" /> Destacados
            </h2>
            {categoria || ciudadId || search ? (
              <button onClick={clearFilters} className="text-sm text-red-400 hover:text-red-300">Ver todo</button>
            ) : null}
          </div>
          <div className="grid sm:grid-cols-3 lg:grid-cols-5 gap-4">
            {featured.map(n => {
              const cat = categorias.find(c => c.slug === n.categoria);
              return (
                <a key={n.id} href={`/directorio?slug=${n.slug}`} className="group rounded-2xl bg-admin-card border border-admin-border hover:border-red-500/50 overflow-hidden transition-all hover:-translate-y-1 hover:shadow-xl">
                  <div className="relative aspect-[3/4] bg-[#0f0f23] overflow-hidden">
                    {n.logo_url ? (
                      <img src={n.logo_url} alt={n.nombre} className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" />
                    ) : (
                      <div className="w-full h-full flex items-center justify-center"><i className="fas fa-store text-4xl text-red-400/60" /></div>
                    )}
                    <div className="absolute top-3 left-3 flex items-center gap-1 px-2 py-0.5 rounded-lg bg-black/60 backdrop-blur text-[10px]">
                      <i className={`fas ${cat?.icono || 'fa-store'}`} style={{ color: cat?.color || '#ef4444' }} />
                      <span className="text-white">{cat?.nombre || n.categoria}</span>
                    </div>
                    <div className="absolute top-3 right-3 px-2 py-0.5 rounded-md bg-yellow-500 text-yellow-900 text-[10px] font-bold uppercase tracking-wide">Destacado</div>
                  </div>
                  <div className="p-3">
                    <div className="font-semibold text-white group-hover:text-red-300 transition-colors truncate">{n.nombre}</div>
                    <div className="text-xs text-admin-muted mt-1 flex items-center gap-1">
                      <i className="fas fa-map-marker-alt text-red-400/70" />
                      <span>{n.ciudad_nombre || 'Chile'}</span>
                    </div>
                  </div>
                </a>
              );
            })}
          </div>
        </div>
      )}

      {/* Listado principal */}
      {!loading && negocios.length === 0 && (
        <div className="text-center py-24 text-admin-muted">
          <i className="fas fa-store text-5xl mb-4 text-muted opacity-50" />
          <p className="text-lg">No se encontraron establecimientos</p>
          <p className="text-sm mt-1 text-gray-500">Prueba ajustando los filtros de búsqueda</p>
        </div>
      )}

      <div className={`grid sm:grid-cols-2 lg:grid-cols-3 gap-6 ${featured.length > 0 ? 'mt-8' : ''}`}>
        {regular.map(n => {
          const cat = categorias.find(c => c.slug === n.categoria);
          return (
            <a key={n.id} href={`/directorio?slug=${n.slug}`} className="group rounded-2xl bg-admin-card border border-admin-border hover:border-red-500/50 overflow-hidden transition-all hover:-translate-y-0.5 hover:shadow-xl">
              <div className="relative aspect-[3/4] bg-[#0f0f23] overflow-hidden">
                {n.logo_url ? (
                  <img src={n.logo_url} alt={n.nombre} className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" />
                ) : (
                  <div className="w-full h-full flex items-center justify-center"><i className="fas fa-store text-5xl text-red-400/60" /></div>
                )}
                <div className="absolute top-3 left-3 flex items-center gap-1 px-2 py-0.5 rounded-lg bg-black/60 backdrop-blur text-[10px]">
                  <i className={`fas ${cat?.icono || 'fa-store'}`} style={{ color: cat?.color || '#ef4444' }} />
                  <span className="text-white">{cat?.nombre || n.categoria}</span>
                </div>
                {n.destacado && <div className="absolute top-3 right-3 px-2 py-0.5 rounded-md bg-yellow-500/20 text-yellow-300 text-[10px] uppercase tracking-wide">Destacado</div>}
              </div>
              <div className="p-3">
                <div className="font-semibold text-white group-hover:text-red-300 transition-colors truncate">{n.nombre}</div>
                <div className="text-xs text-admin-muted mt-1 flex items-center gap-1">
                  <i className="fas fa-map-marker-alt text-red-400/70" />
                  <span>{n.ciudad_nombre || 'Chile'}</span>
                </div>
              </div>
            </a>
          );
        })}
      </div>

      {hasMore && !loading && (
        <div className="flex justify-center mt-10">
          <button onClick={() => fetchNegocios(page + 1, false)} className="px-6 py-3 rounded-xl bg-gradient-to-r from-red-500 to-red-600 hover:opacity-90 text-white font-semibold shadow-lg shadow-red-500/20">
            Cargar más
          </button>
        </div>
      )}

      <div className="mt-8 text-sm text-admin-muted text-center">{total} establecimientos encontrados</div>
    </div>
  );
}
