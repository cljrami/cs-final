import { useState, useEffect } from 'react';
import DejarComentario from './escort/DejarComentario';
import BannerRotativo from './BannerRotativo';
import '@fancyapps/ui/dist/fancybox/fancybox.css';

interface NegocioFoto {
  id: number;
  url: string;
  tipo: 'imagen' | 'video';
  gif_url?: string | null;
  es_portada: number;
  orden: number;
}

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
  facebook?: string;
  tiktok?: string;
  x_twitter?: string;
  logo_url?: string;
  seo_title?: string;
  seo_description?: string;
  seo_keywords?: string;
  ciudad_nombre?: string;
  destacado?: number;
  origen?: string;
  estado?: number;
  fotos?: NegocioFoto[];
}

interface Comentario {
  id: number;
  usuario_nombre: string;
  usuario_foto?: string | null;
  puntuacion: number;
  comentario: string;
  creado_en: string;
  verificado: number;
}

const CATEGORIA_LABELS: Record<string, string> = {
  restaurante: 'Restaurante',
  hotel: 'Hotel',
  bar: 'Bar',
  clinica: 'Clínica',
  tienda: 'Tienda',
  cafe: 'Café',
  servicio: 'Servicio',
  motel: 'Motel',
  sauna: 'Sauna',
  night_club: 'Night Club',
  discoteca: 'Discoteca',
  sex_shop: 'Sex Shop',
  masaje: 'Masaje',
  otro: 'Otro',
};

function getIconForCategory(categoria?: string): string {
  switch ((categoria || '').toLowerCase()) {
    case 'restaurante': return 'fa-utensils';
    case 'hotel': return 'fa-bed';
    case 'bar': return 'fa-glass-martini';
    case 'clinica': return 'fa-hospital';
    case 'tienda': return 'fa-store';
    case 'cafe': return 'fa-coffee';
    case 'servicio': return 'fa-tools';
    case 'motel': return 'fa-bed';
    case 'sauna': return 'fa-hot-tub';
    case 'night_club': return 'fa-glass-cheers';
    case 'discoteca': return 'fa-music';
    case 'sex_shop': return 'fa-heart';
    case 'masaje': return 'fa-hands';
    default: return 'fa-tag';
  }
}

function getCategoriaLabel(categoria?: string): string {
  const slug = (categoria || '').toLowerCase();
  return CATEGORIA_LABELS[slug] || slug.replace(/[-_]/g, ' ') || 'Negocio';
}

export default function DirectorioFicha() {
  const [negocio, setNegocio] = useState<Negocio | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [comentarios, setComentarios] = useState<Comentario[]>([]);
  const [comentariosLoading, setComentariosLoading] = useState(false);
  const [shareModalOpen, setShareModalOpen] = useState(false);
  const [qrModalOpen, setQrModalOpen] = useState(false);
  const [reportModalOpen, setReportModalOpen] = useState(false);
  const [reportReason, setReportReason] = useState('');
  const [reportDetail, setReportDetail] = useState('');
  const [isDetailPage, setIsDetailPage] = useState(false);

  const negocioId = negocio?.id ?? 0;
  const negocioSlug = negocio?.slug ?? '';
  const negocioNombre = negocio?.nombre ?? '';
  const negocioCiudad = negocio?.ciudad_nombre ?? '';
  const negocioUrl = typeof window !== 'undefined' ? window.location.origin + '/directorio/negocio/' + negocioSlug : '';

  useEffect(() => {
    const pathname = window.location.pathname;
    const isBusinessDetail = pathname.startsWith('/directorio/negocio/');
    setIsDetailPage(isBusinessDetail);
    const slug = isBusinessDetail
      ? pathname.split('/').filter(Boolean).pop() || ''
      : '';
    if (isBusinessDetail && !slug) { setLoading(false); setError('Negocio no encontrado'); return; }
    if (!isBusinessDetail) { setLoading(false); return; }
    fetch('/api/directorio/ficha.php?slug=' + encodeURIComponent(slug))
      .then((r) => r.json())
      .then((d) => {
        if (d.success) {
          setNegocio(d.negocio);
          if (d.negocio?.seo_title) document.title = d.negocio.seo_title;
          else if (d.negocio?.nombre) document.title = d.negocio.nombre + ' | Directorio';
          const meta = document.querySelector('meta[name="description"]');
          if (meta && d.negocio?.seo_description) meta.setAttribute('content', d.negocio.seo_description);
          else if (meta && d.negocio?.descripcion) meta.setAttribute('content', d.negocio.descripcion);
        } else {
          setError(d.error || 'Negocio no encontrado');
        }
      })
      .catch(() => setError('Error de conexión'))
      .finally(() => setLoading(false));
  }, []);

  useEffect(() => {
    if (!negocio?.id) return;
    const selector = `[data-fancybox="gallery-${negocio.id}"]`;
    let Fb: any = null;
    import('@fancyapps/ui').then((mod: any) => {
      Fb = mod.Fancybox || mod.default;
      if (!Fb) return;
      Fb.destroy();
      Fb.bind(selector, {
        Toolbar: false,
        Thumbs: false,
        dragToClose: true,
        Carousel: { center: true },
        Image: { fit: 'contain' },
        Video: { autoplay: true, fit: 'contain' },
      });
    }).catch(() => {});
    return () => {
      if (Fb) {
        try { Fb.unbind(selector); } catch {}
      }
    };
  }, [negocio?.id, negocio?.fotos?.length]);

  useEffect(() => {
    if (!negocioId) return;
    setComentariosLoading(true);
    fetch('/api/directorio/comentarios.php?aviso_id=' + negocioId)
      .then((r) => r.json())
      .then((d) => {
        if (d.success) setComentarios(d.comentarios || []);
      })
      .catch(() => {})
      .finally(() => setComentariosLoading(false));
  }, [negocioId]);

  const refetchComentarios = () => {
    fetch('/api/directorio/comentarios.php?aviso_id=' + negocioId)
      .then((r) => r.json())
      .then((d) => { if (d.success) setComentarios(d.comentarios || []); });
  };

  const estrellas = (n: number) => {
    const estrellas = [];
    for (let i = 1; i <= 5; i++) {
      estrellas.push(i <= n);
    }
    return estrellas;
  };

  if (loading) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-[#0f0f23]">
        <div className="flex flex-col items-center gap-3">
          <div className="w-8 h-8 rounded-full border-4 border-red-500 border-t-transparent animate-spin" />
          <p className="text-gray-400 text-sm">Cargando negocio...</p>
        </div>
      </div>
    );
  }

  if (!isDetailPage) {
    return null;
  }

  if (error || !negocio) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-[#0f0f23]">
        <div className="text-center">
          <div className="w-12 h-12 rounded-full bg-red-500/10 flex items-center justify-center mb-4 mx-auto">
            <i className="fas fa-exclamation-circle text-red-500 text-2xl" />
          </div>
          <h2 className="text-xl font-semibold text-white mb-2">{error || 'Negocio no encontrado'}</h2>
          <a href="/directorio" className="text-red-400 hover:text-red-300 underline">Volver al directorio</a>
        </div>
      </div>
    );
  }

  const portadaFoto = negocio.fotos?.find(f => f.es_portada === 1) || negocio.fotos?.[0] || null;
  const foto = portadaFoto
    ? (portadaFoto.tipo === 'video' && portadaFoto.gif_url ? portadaFoto.gif_url : portadaFoto.url)
    : (negocio.logo_url || '');
  const promedioRating = comentarios.length > 0
    ? comentarios.reduce((sum, c) => sum + c.puntuacion, 0) / comentarios.length
    : 0;
  const ratingStr = promedioRating.toFixed(1);
  const estrellasFull = Array.from({ length: 5 }, (_, i) => i < Math.round(promedioRating) ? '★' : '☆').join('');

  return (
    <div className="min-h-screen">
      <div className="max-w-6xl mx-auto px-4 py-6">
        {/* Nav */}
        <nav className="text-sm text-gray-400 mb-6">
          Inicio / {negocioCiudad ? negocioCiudad : 'Directorio'} / {negocioNombre}
        </nav>

        <BannerRotativo ubicacion="directorio_aviso_top" />

        {/* Hero row */}
        <div className="flex flex-col md:flex-row gap-8">
          {/* Foto */}
          <div className="relative mx-auto md:mx-0 flex-shrink-0">
            <div className="w-48 h-48 rounded-full overflow-hidden bg-[#2a2a3e]">
              {foto && <img src={foto} className="w-full h-full object-cover" alt={negocioNombre} />}
              {!foto && (
                <div className="w-full h-full flex items-center justify-center text-red-400 text-2xl">
                  <i className="fas fa-store" />
                </div>
              )}
            </div>
            {negocio.destacado === 1 && (
              <div className="absolute bottom-0 left-1/2 -translate-x-1/2 translate-y-1/2 flex gap-2 z-10">
                <span className="w-9 h-9 bg-yellow-500 rounded-full border-2 border-[#0f0f23] flex items-center justify-center text-black shadow-lg">
                  <i className="fas fa-crown text-xs"></i>
                </span>
              </div>
            )}
          </div>

          {/* Info */}
          <div className="flex-1">
            <h1 className="text-2xl font-bold">{negocioNombre}</h1>
            {negocio.categoria && (
              <p className="text-orange-400 text-sm mt-1 flex items-center gap-1">
                <i className={`fas ${getIconForCategory(negocio.categoria)} text-red-400 text-xs`} /> {getCategoriaLabel(negocio.categoria)}
              </p>
            )}
            <div className="flex items-center gap-2 mt-1 text-yellow-400">
              {estrellasFull} <span className="text-white">{promedioRating > 0 ? ratingStr : '0.0'} ({comentarios.length})</span>
            </div>
            {negocio.telefono && (
              <p className="text-green-400 mt-2">{negocio.telefono}</p>
            )}
            <div className="flex gap-2 mt-4 flex-wrap">
              {negocio.telefono && (
                <div className="relative group">
                  <a href={'tel:' + negocio.telefono} target="_blank" className="w-10 h-10 rounded-lg bg-red-600 flex items-center justify-center cursor-pointer" aria-label="Llamar por teléfono">
                    <i className="fas fa-phone" />
                  </a>
                  <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-[#0a0a0f]/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Llamar por teléfono</span>
                </div>
              )}
              {negocio.whatsapp && (
                <div className="relative group">
                  <a href={'https://wa.me/' + negocio.whatsapp.replace(/[^0-9]/g, '')} target="_blank" rel="noreferrer" className="w-10 h-10 rounded-lg bg-[#25D366] flex items-center justify-center cursor-pointer" aria-label="Contactar por WhatsApp">
                    <i className="fab fa-whatsapp" />
                  </a>
                  <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-[#0a0a0f]/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Contactar por WhatsApp</span>
                </div>
              )}
              <div className="relative group">
                <button onClick={() => setShareModalOpen(true)} className="w-10 h-10 rounded-lg bg-red-600 flex items-center justify-center cursor-pointer" aria-label="Compartir negocio">
                  <i className="fas fa-share-alt" />
                </button>
                <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-[#0a0a0f]/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Compartir negocio</span>
              </div>
              <div className="relative group">
                <button onClick={() => setQrModalOpen(true)} className="w-10 h-10 rounded-lg bg-purple-600 flex items-center justify-center cursor-pointer" aria-label="Mostrar código QR">
                  <i className="fas fa-qrcode" />
                </button>
                <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-[#0a0a0f]/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Mostrar código QR</span>
              </div>
              <div className="relative group">
                <button onClick={() => setReportModalOpen(true)} className="px-4 py-2 rounded-lg text-sm bg-gray-700 cursor-pointer" aria-label="Reportar negocio">
                  Reportar
                </button>
                <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-[#0a0a0f]/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Reportar negocio</span>
              </div>
            </div>
          </div>
        </div>

        {/* Descripción */}
        {negocio.descripcion && (
          <div className="mt-8 text-gray-200 leading-relaxed whitespace-pre-wrap">
            {negocio.descripcion}
          </div>
        )}

        {/* Detalles */}
        <h2 className="mt-8 mb-4 font-bold flex items-center gap-2"><i className="fas fa-clipboard-list text-red-500" /> Detalles</h2>
        <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
          {negocio.ciudad_nombre && (
            <a href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(negocio.ciudad_nombre)}`} target="_blank" rel="noreferrer" className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-3 flex flex-col items-center gap-2 text-center">
              <i className="fas fa-city text-red-500" />
              <span className="text-gray-400 text-xs uppercase tracking-wider">Ciudad</span>
              <span className="text-white text-sm font-medium whitespace-pre-wrap">{negocio.ciudad_nombre}</span>
            </a>
          )}
          {negocio.telefono && (
            <a href={`tel:${negocio.telefono}`} className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-3 flex flex-col items-center gap-2 text-center">
              <i className="fas fa-phone text-blue-400" />
              <span className="text-gray-400 text-xs uppercase tracking-wider">Teléfono</span>
              <span className="text-white text-sm font-medium whitespace-pre-wrap">{negocio.telefono}</span>
            </a>
          )}
          {negocio.whatsapp && (
            <a href={`https://wa.me/${negocio.whatsapp.replace(/[^0-9]/g, '')}`} target="_blank" rel="noreferrer" className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-3 flex flex-col items-center gap-2 text-center">
              <i className="fab fa-whatsapp text-green-500" />
              <span className="text-gray-400 text-xs uppercase tracking-wider">WhatsApp</span>
              <span className="text-white text-sm font-medium whitespace-pre-wrap">{negocio.whatsapp}</span>
            </a>
          )}
          {negocio.direccion && (
            <a href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(negocio.direccion + ', ' + negocio.ciudad_nombre)}`} target="_blank" rel="noreferrer" className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-3 flex flex-col items-center gap-2 text-center whitespace-pre-wrap">
              <i className="fas fa-map-marker-alt text-red-500" />
              <span className="text-gray-400 text-xs uppercase tracking-wider">Dirección</span>
              <span className="text-white text-sm font-medium whitespace-pre-wrap">{negocio.direccion}</span>
            </a>
          )}
          {negocio.web && (
            <a href={negocio.web.startsWith('http') ? negocio.web : 'https://' + negocio.web} target="_blank" rel="noreferrer" className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-3 flex flex-col items-center gap-2 text-center">
              <i className="fas fa-globe text-blue-400" />
              <span className="text-gray-400 text-xs uppercase tracking-wider">Sitio web</span>
              <span className="text-white text-sm font-medium truncate max-w-[120px]">{negocio.web}</span>
            </a>
          )}
          {negocio.instagram && (
            <a href={'https://www.instagram.com/' + negocio.instagram.replace(/^@/, '')} target="_blank" rel="noreferrer" className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-3 flex flex-col items-center gap-2 text-center">
              <i className="fab fa-instagram text-pink-500" />
              <span className="text-gray-400 text-xs uppercase tracking-wider">Instagram</span>
              <span className="text-white text-sm font-medium truncate">{negocio.instagram}</span>
            </a>
          )}
          {negocio.facebook && (
            <a href={'https://www.facebook.com/' + negocio.facebook} target="_blank" rel="noreferrer" className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-3 flex flex-col items-center gap-2 text-center">
              <i className="fab fa-facebook text-blue-500" />
              <span className="text-gray-400 text-xs uppercase tracking-wider">Facebook</span>
              <span className="text-white text-sm font-medium truncate">{negocio.facebook}</span>
            </a>
          )}
          {negocio.tiktok && (
            <a href={'https://www.tiktok.com/@' + negocio.tiktok} target="_blank" rel="noreferrer" className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-3 flex flex-col items-center gap-2 text-center">
              <i className="fab fa-tiktok text-gray-400" />
              <span className="text-gray-400 text-xs uppercase tracking-wider">TikTok</span>
              <span className="text-white text-sm font-medium truncate">{negocio.tiktok}</span>
            </a>
          )}
          {negocio.x_twitter && (
            <a href={'https://x.com/' + negocio.x_twitter} target="_blank" rel="noreferrer" className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-3 flex flex-col items-center gap-2 text-center">
              <i className="fab fa-x-twitter text-gray-400" />
              <span className="text-gray-400 text-xs uppercase tracking-wider">X</span>
              <span className="text-white text-sm font-medium truncate">{negocio.x_twitter}</span>
            </a>
          )}
        </div>

        {/* Mapa y "Cómo llegar" */}
        {(negocio.direccion || negocio.ciudad_nombre) && (
          <div className="mt-8">
            <h2 className="mt-8 mb-2 font-bold flex items-center gap-2"><i className="fas fa-map-marker-alt text-red-500" /> Ubicación</h2>
            <div className="flex flex-col md:flex-row gap-4">
              <div className="flex-1">
                <div className="aspect-video bg-[#2a2a3e] rounded-xl overflow-hidden relative">
                  <iframe
                    className="w-full h-full"
                    title="Mapa del negocio"
                    loading="lazy"
                    referrerPolicy="no-referrer-when-downgrade"
                    src={'https://www.google.com/maps?q=' + encodeURIComponent((negocio.direccion || '') + ', ' + (negocio.ciudad_nombre || '')) + '&output=embed'}
                  />
                </div>
              </div>
              <div className="flex-1">
                <div className="flex gap-2">
                  <a
                    href={'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent((negocio.direccion || '') + ', ' + (negocio.ciudad_nombre || ''))}
                    target="_blank"
                    rel="noreferrer"
                    className="flex-1 bg-blue-600 py-3 rounded-xl flex items-center justify-center gap-2 text-white text-sm font-semibold hover:bg-blue-500 transition-colors"
                  >
                    <i className="fas fa-map-marker-alt" /> Cómo llegar (Google Maps)
                  </a>
                  <a
                    href={'https://www.waze.com/ul?q=' + encodeURIComponent((negocio.direccion || '') + ', ' + (negocio.ciudad_nombre || '')) + '&navigate=yes'}
                    target="_blank"
                    rel="noreferrer"
                    className="flex-1 bg-[#0079d3] py-3 rounded-xl flex items-center justify-center gap-2 text-white text-sm font-semibold hover:bg-[#0062ae] transition-colors"
                  >
                    <i className="fas fa-car" /> Cómo llegar (Waze)
                  </a>
                </div>
              </div>
            </div>
          </div>
        )}

        {/* Galería */}
        <h2 className="mt-8 mb-2 font-bold flex items-center gap-2"><i className="fas fa-images text-red-500" /> Galería</h2>
        <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
          {(negocio.fotos || []).map((f, i) => (
            <a key={f.id ?? i} data-fancybox={`gallery-${negocio.id}`} href={f.url} className="aspect-[3/4] overflow-hidden rounded-lg bg-[#2a2a3e] relative group">
              <img src={f.tipo === 'video' && f.gif_url ? f.gif_url : f.url} className="w-full h-full object-cover hover:scale-105 transition" />
              {f.tipo === 'video' && (
                <div className="absolute inset-0 flex items-center justify-center pointer-events-none">
                  <i className="fas fa-play-circle text-white text-4xl drop-shadow-lg opacity-80 group-hover:scale-110 transition" />
                </div>
              )}
            </a>
          ))}
        </div>

        {/* Comentarios */}
        <h2 className="mt-10 mb-4 font-bold">Comentarios {comentarios.length > 0 && `(${comentarios.length})`}</h2>
        <div className="space-y-4">
          {comentarios.length === 0 && !comentariosLoading && (
            <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-6 text-gray-400 text-center">
              <i className="fas fa-comment-dots text-gray-600 text-2xl mb-2" />
              <p>No hay comentarios aún. Sé el primero en opinar.</p>
            </div>
          )}
          {comentarios.map((c, i) => (
            <div key={c.id} className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-4">
              <div className="flex items-center gap-2 mb-1">
                <div className="w-7 h-7 rounded-full bg-red-500/10 flex items-center justify-center text-red-400 text-xs font-bold">
                  {c.usuario_nombre.charAt(0)?.toUpperCase()}
                </div>
                <span className="text-gray-300 text-sm font-medium">{c.usuario_nombre}</span>
                {c.verificado === 1 && <span className="text-[10px] text-green-400 bg-green-500/10 px-1.5 py-0.5 rounded-full border border-green-500/20">Verificado</span>}
              </div>
              <div className="flex items-center gap-2 mb-2 pl-9">
                {c.puntuacion && <span className="text-yellow-400">{Array.from({ length: c.puntuacion }).map((_, k) => <i key={k} className="fas fa-star text-[10px]" />)}</span>}
                <span className="text-gray-500 text-xs">{new Date(c.creado_en).toLocaleDateString('es-CL', { day: '2-digit', month: 'long', year: 'numeric' })}</span>
              </div>
              <p className="text-gray-300 text-sm">{c.comentario}</p>
            </div>
          ))}
        </div>

        {/* Formulario de comentario */}
        <DejarComentario
          targetId={negocioId}
          targetNombre={negocioNombre}
          endpoint="/api/directorio/comentarios.php"
          idField="aviso_id"
          requireCodigo={false}
          onEnviado={refetchComentarios}
        />

        {/* Share Modal */}
        {shareModalOpen && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" onClick={() => setShareModalOpen(false)}>
            <div className="bg-[#0a0a0f] border border-white/10 rounded-2xl max-w-md w-full p-6 relative" onClick={(e) => e.stopPropagation()}>
              <button onClick={() => setShareModalOpen(false)} className="absolute top-3 right-3 text-gray-400 hover:text-white"><i className="fa-solid fa-xmark text-xl" /></button>
              <h3 className="text-white font-bold text-lg mb-1 flex items-center gap-2">
                <i className="fa-solid fa-share-nodes text-red-400" /> Compartir negocio
              </h3>
              <p className="text-gray-400 text-sm mb-5">Comparte el negocio {negocioNombre} con quien quieras</p>
              <div className="grid grid-cols-3 gap-3">
                <a href={`https://wa.me/?text=${encodeURIComponent('Mira ' + negocioNombre + ' en ' + negocioUrl)}%0A${encodeURIComponent(negocioUrl)}`} target="_blank" rel="noreferrer" className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                  <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{ background: '#25D366' }}><i className="fab fa-whatsapp text-[20px]" /></span>
                  <span className="text-white text-xs font-medium">WhatsApp</span>
                </a>
                <a href={`https://twitter.com/intent/tweet?text=${encodeURIComponent('Mira ' + negocioNombre + ' en ' + negocioUrl)}&url=${encodeURIComponent(negocioUrl)}`} target="_blank" rel="noreferrer" className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                  <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{ background: '#000' }}><i className="fab fa-x-twitter text-[20px]" /></span>
                  <span className="text-white text-xs font-medium">X / Twitter</span>
                </a>
                <a href={`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(negocioUrl)}`} target="_blank" rel="noreferrer" className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                  <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{ background: '#1877F2' }}><i className="fab fa-facebook text-[20px]" /></span>
                  <span className="text-white text-xs font-medium">Facebook</span>
                </a>
              </div>
              <button onClick={() => { navigator.clipboard.writeText(negocioUrl); setShareModalOpen(false); }} className="mt-4 w-full flex items-center justify-center gap-2 px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg text-sm transition-all">
                <i className="fas fa-link" /> Copiar enlace
              </button>
            </div>
          </div>
        )}

        {/* QR Modal */}
        {qrModalOpen && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" onClick={() => setQrModalOpen(false)}>
            <div className="bg-[#0a0a0f] border border-white/10 rounded-xl p-6 max-w-sm w-full text-center" onClick={(e) => e.stopPropagation()}>
              <h3 className="text-white font-semibold mb-4">Código QR del negocio</h3>
              <img src={`https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=${encodeURIComponent(negocioUrl)}`} alt="QR" className="mx-auto rounded-lg" />
              <p className="text-gray-400 text-xs mt-3">Escanea para abrir este negocio</p>
              <button onClick={() => setQrModalOpen(false)} className="mt-4 px-4 py-2 bg-red-600 rounded-lg text-sm text-white">Cerrar</button>
            </div>
          </div>
        )}

        {/* Report Modal */}
        {reportModalOpen && (
          <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" onClick={() => setReportModalOpen(false)}>
            <div className="bg-[#0a0a0f] border border-white/10 rounded-xl p-6 max-w-md w-full" onClick={(e) => e.stopPropagation()}>
              <h3 className="text-white font-semibold mb-4">Reportar negocio</h3>
              <label className="text-gray-300 text-sm">Motivo</label>
              <select value={reportReason} onChange={(e) => setReportReason(e.target.value)} className="w-full bg-[#1a1a2e] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm mb-3">
                <option value="">Selecciona un motivo</option>
                <option value="contenido_inapropiado">Contenido inapropiado</option>
                <option value="informacion_falsa">Información falsa</option>
                <option value="estafa">Estafa o fraude</option>
                <option value="otro">Otro</option>
              </select>
              <label className="text-gray-300 text-sm">Detalle</label>
              <textarea value={reportDetail} onChange={(e) => setReportDetail(e.target.value)} rows={3} placeholder="Describe el problema..." className="w-full bg-[#1a1a2e] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm mb-3" />
              <div className="flex gap-2 justify-end">
                <button onClick={() => setReportModalOpen(false)} className="px-4 py-2 rounded-lg text-sm bg-gray-700">Cancelar</button>
                <button onClick={() => setReportModalOpen(false)} disabled={false} className="px-4 py-2 rounded-lg text-sm bg-red-600">Enviar reporte</button>
              </div>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
