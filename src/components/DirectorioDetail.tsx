import { useEffect, useState } from 'react';

interface Negocio {
  id:number;
  nombre:string;
  slug:string;
  categoria:string;
  descripcion?:string;
  direccion?:string;
  telefono?:string;
  whatsapp?:string;
  web?:string;
  instagram?:string;
  logo_url?:string;
  ciudad_nombre?:string;
  activo:number;
  seo_title?:string;
  seo_description?:string;
}

export default function DirectorioDetail(){
  const [negocio,setNegocio]=useState<Negocio|null>(null);
  const [loading,setLoading]=useState(true);
  useEffect(()=>{
    const params = new URLSearchParams(window.location.search);
    const slug = params.get('slug') || '';
    if(!slug){ setLoading(false); return; }
    fetch(`/api/directorio/ficha.php?slug=${encodeURIComponent(slug)}`).then(r=>r.json()).then(d=>{ if(d.success) setNegocio(d.negocio); setLoading(false);});
  },[]);
  if(loading) return <div className="max-w-5xl mx-auto px-6 py-20 text-center text-gray-400">Cargando...</div>;
  if(!negocio) return <div className="max-w-5xl mx-auto px-6 py-20 text-center text-gray-400">Establecimiento no encontrado</div>;
  return (
    <div className="max-w-5xl mx-auto px-6 py-12">
      <nav className="text-sm text-gray-400 mb-8 flex items-center gap-2">
        <a href="/directorio" className="hover:text-red-400 transition-colors">Directorio</a>
        <span>/</span>
        <span className="text-white">{negocio.nombre}</span>
      </nav>
      <div className="bg-admin-card border border-admin-border rounded-3xl overflow-hidden shadow-xl">
        <div className="relative h-64 bg-gradient-to-r from-red-600/20 to-red-800/20 flex items-center justify-center">
          {negocio.logo_url ? <img src={negocio.logo_url} alt={negocio.nombre} className="max-h-52 object-contain drop-shadow-lg"/> : <div className="text-7xl text-red-400"><i className="fas fa-store"/></div>}
        </div>
        <div className="p-8">
          <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
            <div>
              <div className="flex items-center gap-2 mb-2">
                <i className={`fas ${negocio.categoria.includes('motel')?'fa-bed':negocio.categoria.includes('sauna')?'fa-sauna':negocio.categoria.includes('club')?'fa-music':negocio.categoria.includes('discoteca')?'fa-cocktail':negocio.categoria.includes('sex')?'fa-store':negocio.categoria.includes('bar')?'fa-glass-martini':negocio.categoria.includes('masaje')?'fa-hands':'fa-tag'} text-red-400`} />
                <span className="text-xs font-semibold text-red-400 uppercase tracking-wider">{negocio.categoria}</span>
              </div>
              <h1 className="text-3xl md:text-4xl font-bold text-white">{negocio.nombre}</h1>
              {negocio.ciudad_nombre && <p className="text-gray-400 mt-1 flex items-center gap-1"><i className="fas fa-map-marker-alt text-red-400" /> {negocio.ciudad_nombre}</p>}
            </div>
            <div className="flex gap-3">
              {negocio.telefono && (
                <a href={`tel:${negocio.telefono}`} className="px-4 py-2.5 rounded-xl bg-red-600 text-white text-sm font-semibold flex items-center gap-2 hover:bg-red-500 transition-colors shadow-lg shadow-red-500/30">
                  <i className="fas fa-phone" /> Llamar
                </a>
              )}
              {negocio.whatsapp && (
                <a href={`https://wa.me/${negocio.whatsapp}`} target="_blank" className="px-4 py-2.5 rounded-xl bg-green-600 text-white text-sm font-semibold flex items-center gap-2 hover:bg-green-500 transition-colors shadow-lg shadow-green-500/30">
                  <i className="fab fa-whatsapp" /> WhatsApp
                </a>
              )}
            </div>
          </div>
          {negocio.descripcion && (
            <div className="mb-8">
              <h3 className="text-lg font-bold text-white mb-3 flex items-center gap-2">
                <i className="fas fa-info-circle text-red-400" /> Sobre {negocio.nombre}
              </h3>
              <p className="text-gray-300 leading-relaxed">{negocio.descripcion}</p>
            </div>
          )}
          <div className="grid sm:grid-cols-2 gap-6 mt-8 pt-8 border-t border-white/10">
            <div>
              <h4 className="text-sm font-semibold text-gray-400 uppercase tracking-wider mb-3">Contacto</h4>
              {negocio.direccion && (
                <div className="flex items-start gap-3 mb-3 text-sm text-gray-300">
                  <i className="fas fa-map-marker-alt text-red-400 mt-0.5" />
                  <span>{negocio.direccion}</span>
                </div>
              )}
              {negocio.telefono && (
                <div className="flex items-center gap-3 mb-3 text-sm text-gray-300">
                  <i className="fas fa-phone text-red-400" />
                  <span>{negocio.telefono}</span>
                </div>
              )}
              {negocio.whatsapp && (
                <div className="flex items-center gap-3 mb-3 text-sm text-gray-300">
                  <i className="fab fa-whatsapp text-green-500" />
                  <span>{negocio.whatsapp}</span>
                </div>
              )}
              {negocio.web && (
                <a href={negocio.web} target="_blank" className="flex items-center gap-3 mb-3 text-sm text-blue-400 hover:underline transition-colors">
                  <i className="fas fa-globe" />
                  <span>Sitio web</span>
                </a>
              )}
              {negocio.instagram && (
                <a href={negocio.instagram} target="_blank" className="flex items-center gap-3 text-sm text-pink-400 hover:underline transition-colors">
                  <i className="fab fa-instagram" />
                  <span>Instagram</span>
                </a>
              )}
            </div>
            <div>
              <h4 className="text-sm font-semibold text-gray-400 uppercase tracking-wider mb-3">Información</h4>
              <div className="text-sm text-gray-300 space-y-2">
                <div className="flex justify-between">
                  <span className="text-gray-500">Categoría:</span>
                  <span className="text-white">{negocio.categoria}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-gray-500">Ciudad:</span>
                  <span className="text-white">{negocio.ciudad_nombre || 'Chile'}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-gray-500">Estado:</span>
                  <span className="text-green-400">{negocio.activo === 1 ? 'Activo' : 'Inactivo'}</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
