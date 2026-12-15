"use client";
import { useEffect, useState } from 'react';
import { sanitizeHtml } from '../../lib/sanitize';
import { Skeleton } from '../ui/Skeleton';
import QRCode from '../escort/QRCode';
import DejarComentario from '../escort/DejarComentario';
import BannerRotativo from '../BannerRotativo';
import '@fancyapps/ui/dist/fancybox/fancybox.css';

interface ServicioRef {
  id: number;
  incluido: number;
}

interface Servicio {
  id: number;
  nombre: string;
}

interface Foto {
  id: number;
  url: string;
  es_portada: number;
  orden: number;
}

interface OtroAviso {
  id: number;
  nombre_artistico: string;
  foto_principal: string | null;
  ciudad: string | null;
  estado: string;
}

interface Historia {
  id: number;
  url: string;
  tipo: 'imagen' | 'video';
  expiraEn: string;
  vistas: number;
}

interface Aviso {
  id: number;
  nombre_artistico: string;
  edad: number | null;
  altura: number | null;
  peso: number | null;
  medidas: string | null;
  ciudad: string | null;
  nacionalidad: string | null;
  etnia: string | null;
  color_ojos: string | null;
  color_pelo: string | null;
  orientacion: string | null;
  estilo: string | null;
  whatsapp: string | null;
  telefono: string | null;
  descripcion_corta: string | null;
  descripcion_larga: string | null;
  servicios: ServicioRef[] | null;
  foto_principal: string | null;
  precio: number | string;
  estado: string;
  en_gira: number;
  gira_fecha_inicio: string | null;
  gira_fecha_fin: string | null;
  idiomas: number[] | null;
  creado_en: string | null;
  agencia: {
    id: number | null;
    nombre: string;
    slug: string;
    logo_url: string | null;
    descripcion: string | null;
    telefono: string | null;
    whatsapp: string | null;
    sitio_web: string | null;
    publica?: boolean;
  };
  fotos: Foto[];
  otros_avisos: OtroAviso[];
  historias: Historia[];
  audio_preview?: string | null;
}

function normalizePhone(raw?: string | null): string {
  if (!raw) return '';
  const digits = raw.replace(/\D/g, '');
  if (!digits) return '';
  if (digits.startsWith('56')) return digits;
  if (digits.startsWith('9')) return '56' + digits;
  return digits;
}

function formatPrecio(precio: number | string): string {
  const n = Number(precio);
  if (!Number.isFinite(n) || n <= 0) return '';
  return '$' + n.toLocaleString('es-CL');
}

function formatFecha(fecha: string | null): string {
  if (!fecha) return '';
  const d = new Date(fecha.replace(' ', 'T'));
  if (isNaN(d.getTime())) return '';
  return d.toLocaleDateString('es-CL', { day: '2-digit', month: 'short', year: 'numeric' });
}

export default function PerfilPublicoAviso({ avisoId }: { avisoId?: string }) {
  const [aviso, setAviso] = useState<Aviso | null>(null);
  const [serviciosCatalogo, setServiciosCatalogo] = useState<Servicio[]>([]);
  const [idiomasCatalogo, setIdiomasCatalogo] = useState<Servicio[]>([]);
  const [loading, setLoading] = useState(true);
  const [showQR, setShowQR] = useState(false);
  const [showShare, setShowShare] = useState(false);
  const [showAudio, setShowAudio] = useState(false);
  const [shareConfig, setShareConfig] = useState({ siteName: 'ConsexVIP', waTemplate: 'Te recomiendo el perfil de {nombre} en {site_name}', twTemplate: 'Te recomiendo el perfil de {nombre} en {site_name}', tgTemplate: 'Te recomiendo el perfil de {nombre} en {site_name}', chatTemplate: 'Hola, vi tu perfil en {site_name}. Me interesa conocer más sobre {nombre}.' });

  const [comentarios, setComentarios] = useState<any[]>([]);
  const [comentariosTotal, setComentariosTotal] = useState(0);
  const [comentariosLoading, setComentariosLoading] = useState(false);

  const trackContacto = (tipo: 'whatsapp' | 'llamar') => {
    if (!aviso) return;
    try {
      fetch('/api/tracking/contacto-aviso.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ aviso_id: aviso.id, tipo }),
        keepalive: true,
      }).catch(() => {});
    } catch (e) {}
  };

  useEffect(() => {
    let id = avisoId;
    if (!id) {
      const pathname = window.location.pathname;
      const match = pathname.match(/\/([a-z0-9-]+)\/escort-(\d+)/) || pathname.match(/\/agencia-aviso\/(\d+)/);
      if (match) id = match[2] || match[1];
    }
    if (!id) {
      id = new URLSearchParams(window.location.search).get('id') || undefined;
    }
    if (!id) { setLoading(false); return; }

    Promise.all([
      fetch('/api/agencias/aviso-individual.php?id=' + id + '&_t=' + Date.now())
        .then(r => r.json())
        .catch(() => null),
      fetch('/api/servicios.php?activos=1')
        .then(r => r.json())
        .catch(() => null),
      fetch('/api/agencias/opciones-perfil.php')
        .then(r => r.json())
        .catch(() => null),
    ])
      .then(([avisoRes, serviciosRes, opcionesRes]) => {
        if (avisoRes?.success && avisoRes.aviso) {
          setAviso(avisoRes.aviso);
        } else {
          setAviso(null);
        }
        if (serviciosRes?.success) setServiciosCatalogo(serviciosRes.servicios || []);
        if (opcionesRes?.success) setIdiomasCatalogo(opcionesRes.idiomas || []);
      })
      .finally(() => setLoading(false));
  }, [avisoId]);

  const fetchComentarios = () => {
    if (!aviso?.id) return;
    setComentariosLoading(true);
    fetch(`/api/agencias/avisos/comentarios/listar-publico.php?aviso_id=${aviso.id}`)
      .then(r => r.json())
      .then(d => {
        if (d.success) {
          setComentarios(d.comentarios || []);
          setComentariosTotal(d.total || 0);
        }
      })
      .finally(() => setComentariosLoading(false));
  };

  useEffect(() => {
    fetchComentarios();
  }, [aviso?.id]);

  useEffect(() => {
    let mounted = true;
    fetch('/api/config/public.php')
      .then(r => r.json())
      .then(d => {
        if (mounted && d.success && d.config) {
          setShareConfig({
            siteName: d.config.share_site_name || 'ConsexVIP',
            waTemplate: d.config.share_whatsapp_template || 'Te recomiendo el perfil de {nombre} en {site_name}',
            twTemplate: d.config.share_twitter_template || 'Te recomiendo el perfil de {nombre} en {site_name}',
            tgTemplate: d.config.share_telegram_template || 'Te recomiendo el perfil de {nombre} en {site_name}',
            chatTemplate: d.config.chat_whatsapp_template || 'Hola, vi tu perfil en {site_name}. Me interesa conocer más sobre {nombre}.',
          });
        }
      })
      .catch(() => {});
    return () => { mounted = false; };
  }, []);

  useEffect(() => {
    if (!aviso?.id) return;
    import('@fancyapps/ui').then(mod => {
      const Fancybox = (mod as any).Fancybox;
      if (Fancybox) {
        Fancybox.destroy();
        Fancybox.bind(`[data-fancybox="gallery-aviso-${aviso.id}"]`, {
          Toolbar: false,
          Thumbs: false,
          dragToClose: true,
          Carousel: { center: true },
          Image: { fit: 'contain' },
          Video: { autoplay: true, fit: 'contain' },
        });
      }
    }).catch(() => {});
  }, [aviso?.id, aviso?.fotos?.length]);

  useEffect(() => {
    if (!aviso) return;
    const siteName = shareConfig.siteName || 'ConsexVIP';
    const nombre = aviso.nombre_artistico || '';
    const edad = aviso.edad || '';
    const ciudad = aviso.ciudad || '';
    const descCorta = aviso.descripcion_corta || '';
    const portada = aviso.fotos?.find(f => f.es_portada === 1) || aviso.fotos?.[0];
    const foto = aviso.foto_principal || portada?.url || '';
    const agenciaSlug = aviso.agencia?.slug || '';
    const shareUrl = `https://www.consexvip.cl/agencias/${agenciaSlug}/escort-${aviso.id}`;

    fetch('/api/config/site.php', { cache: 'no-store' })
      .then(r => r.json())
      .then(cfg => {
        if (!cfg.success) return;
        const tpl = cfg.data?.seo_aviso_titulo || '';
        if (!tpl) {
          const fallback = `${nombre} | ${siteName}`;
          document.title = fallback;
          const og = document.querySelector('meta[property="og:title"]');
          if (og) og.setAttribute('content', fallback);
          const tw = document.querySelector('meta[name="twitter:title"]');
          if (tw) tw.setAttribute('content', fallback);
          return;
        }
        const title = tpl.replace(/\{(\w+)\}/g, (m, k) => {
          const map: Record<string, string> = {
            nombre,
            site_name: siteName,
            site_nombre: siteName,
            site: siteName,
            ciudad,
            edad: String(edad),
            agencia: aviso.agencia?.nombre || '',
            descripcion: descCorta,
          };
          const v = map[k];
          return v !== undefined && v !== '' ? String(v) : m;
        });
        if (title.indexOf('{') === -1) {
          document.title = title;
          const og = document.querySelector('meta[property="og:title"]');
          if (og) og.setAttribute('content', title);
          const tw = document.querySelector('meta[name="twitter:title"]');
          if (tw) tw.setAttribute('content', title);
        }
      })
      .catch(() => {});

    const description = descCorta
      ? descCorta.replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim().slice(0, 160)
      : `${nombre}, ${edad} años, ${ciudad}. ${siteName}`;
    const metaDesc = document.querySelector('meta[name="description"]') as HTMLMetaElement | null;
    if (metaDesc) metaDesc.content = description;
    const metaOgDesc = document.querySelector('meta[property="og:description"]') as HTMLMetaElement | null;
    if (metaOgDesc) metaOgDesc.content = description;

    let linkCanon = document.querySelector('link[rel="canonical"]') as HTMLLinkElement | null;
    if (!linkCanon) {
      linkCanon = document.createElement('link');
      linkCanon.rel = 'canonical';
      document.head.appendChild(linkCanon);
    }
    linkCanon.href = shareUrl;

    const metaRobots = document.querySelector('meta[name="robots"]') as HTMLMetaElement | null;
    if (metaRobots) metaRobots.content = 'INDEX, FOLLOW';

    const setMeta = (attr: 'name' | 'property', key: string, content: string) => {
      let el = document.querySelector('meta[' + attr + '="' + key + '"]') as HTMLMetaElement | null;
      if (!el) {
        el = document.createElement('meta');
        el.setAttribute(attr, key);
        document.head.appendChild(el);
      }
      el.setAttribute('content', content);
    };
    setMeta('property', 'og:url', shareUrl);
    setMeta('property', 'og:type', 'profile');
    setMeta('name', 'twitter:description', description);
    if (foto) {
      setMeta('property', 'og:image', foto);
      setMeta('name', 'twitter:image', foto);
      setMeta('name', 'twitter:card', 'summary_large_image');
    }

    const schemaId = 'perfil-aviso-schema';
    let script = document.getElementById(schemaId) as HTMLScriptElement | null;
    if (!script) {
      script = document.createElement('script');
      script.id = schemaId;
      script.type = 'application/ld+json';
      document.head.appendChild(script);
    }
    const schema = {
      '@context': 'https://schema.org',
      '@type': 'Person',
      name: nombre,
      image: foto || undefined,
      address: ciudad ? { '@type': 'PostalAddress', addressLocality: ciudad } : undefined,
      description,
      url: shareUrl,
      ...(aviso.agencia?.nombre ? { worksFor: { '@type': 'Organization', name: aviso.agencia.nombre } } : {}),
    };
    script.textContent = JSON.stringify(schema);
  }, [aviso?.id, aviso?.nombre_artistico, aviso?.edad, aviso?.ciudad, aviso?.descripcion_corta, aviso?.foto_principal, aviso?.fotos, shareConfig.siteName]);

  if (loading) {
    return (
      <div className="min-h-screen">
        <div className="max-w-6xl mx-auto px-4 py-6">
          <Skeleton width={240} height={16} className="mb-6" />
          <div className="flex flex-col md:flex-row gap-8">
            <div className="mx-auto md:mx-0 flex-shrink-0">
              <Skeleton circle width={192} height={192} />
            </div>
            <div className="flex-1 space-y-3">
              <Skeleton width={260} height={28} />
              <Skeleton width={160} height={16} />
              <Skeleton width={140} height={16} />
              <div className="flex gap-2 mt-4">
                {Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} width={48} height={48} />)}
              </div>
            </div>
          </div>
          <div className="mt-8 space-y-3">
            <Skeleton width="100%" height={14} count={3} />
          </div>
          <Skeleton width={120} height={20} className="mt-8 mb-4" />
          <div className="grid grid-cols-2 md:grid-cols-3 gap-4">
            {Array.from({ length: 6 }).map((_, i) => (
              <div key={i} className="bg-gray-900/40 rounded p-3 space-y-2">
                <Skeleton width={60} height={12} />
                <Skeleton width={100} height={14} />
              </div>
            ))}
          </div>
          <Skeleton width={80} height={20} className="mt-8 mb-2" />
          <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
            {Array.from({ length: 8 }).map((_, i) => (
              <div key={i} className="aspect-[3/4]"><Skeleton width="100%" height="100%" /></div>
            ))}
          </div>
        </div>
      </div>
    );
  }

  if (!aviso) {
    return (
      <div className="min-h-screen bg-[#0a0a0f] flex items-center justify-center text-white px-4">
        <div className="text-center max-w-lg mx-auto">
          <div className="w-32 h-32 mx-auto mb-6 rounded-full bg-gray-700 flex items-center justify-center overflow-hidden border-2 border-gray-600">
            <i className="fas fa-user-slash text-gray-400 text-4xl"></i>
          </div>
          <h1 className="text-2xl font-bold mb-1">Aviso no encontrado</h1>
          <p className="text-gray-400 text-sm mb-6">El aviso solicitado no existe o no está disponible.</p>
          <div className="flex flex-col sm:flex-row gap-3 justify-center">
            <button
              onClick={() => window.history.length > 1 ? window.history.back() : window.location.href = '/'}
              className="inline-flex items-center justify-center gap-2 px-6 py-3 bg-gray-800 hover:bg-gray-700 text-white border border-white/10 rounded-lg font-medium transition-all"
            >
              <i className="fas fa-arrow-left"></i> Volver
            </button>
            <a href="/" className="inline-flex items-center justify-center gap-2 px-6 py-3 bg-red-600 hover:bg-red-700 text-white rounded-lg font-medium transition-all">
              <i className="fas fa-home"></i> Ir al inicio
            </a>
          </div>
        </div>
      </div>
    );
  }

  const portadaFoto = aviso.fotos?.find(f => f.es_portada === 1) || aviso.fotos?.[0];
  const foto = aviso.foto_principal || portadaFoto?.url || '';
  const nombre = aviso.nombre_artistico || '';
  const ciudad = aviso.ciudad || '';
  const agenciaSlug = aviso.agencia?.slug || '';
  const siteName = shareConfig.siteName;
  const buildMessage = (template: string) => template.replaceAll('{nombre}', nombre).replaceAll('{site_name}', siteName);
  const waShareMsg = buildMessage(shareConfig.waTemplate);
  const twShareMsg = buildMessage(shareConfig.twTemplate);
  const tgShareMsg = buildMessage(shareConfig.tgTemplate);
  const chatMsg = buildMessage(shareConfig.chatTemplate);
  const waDigits = normalizePhone(aviso.whatsapp);
  const telDigits = normalizePhone(aviso.telefono);
  const waHref = waDigits ? `https://api.whatsapp.com/send?phone=${waDigits}&text=${encodeURIComponent(chatMsg)}` : '';
  const telHref = telDigits ? `tel:+${telDigits}` : '';
  const shareUrl = `https://www.consexvip.cl/agencias/${agenciaSlug}/escort-${aviso.id}`;

  const servicios = (aviso.servicios || [])
    .map(ref => {
      const cat = serviciosCatalogo.find(s => s.id === ref.id);
      return cat ? { nombre: cat.nombre, incluido: ref.incluido } : null;
    })
    .filter((s): s is { nombre: string; incluido: number } => !!s);
  const serviciosInc = servicios.filter(s => s.incluido === 1);
  const serviciosAd = servicios.filter(s => s.incluido === 0);

  const idiomasTexto = (aviso.idiomas || [])
    .map(id => idiomasCatalogo.find(i => i.id === Number(id))?.nombre)
    .filter(Boolean)
    .join(', ');

  const giraTexto = aviso.en_gira === 1
    ? [formatFecha(aviso.gira_fecha_inicio), formatFecha(aviso.gira_fecha_fin)].filter(Boolean).join(' al ')
    : '';

  const detalles = [
    { k: 'EDAD', v: aviso.edad ? aviso.edad + ' Años' : '' },
    { k: 'ALTURA', v: aviso.altura ? aviso.altura + ' Cm' : '' },
    { k: 'PESO', v: aviso.peso ? aviso.peso + ' Kg' : '' },
    { k: 'MEDIDAS', v: aviso.medidas || '' },
    { k: 'NACIONALIDAD', v: aviso.nacionalidad || '' },
    { k: 'ETNIA', v: aviso.etnia || '' },
    { k: 'COLOR DE PELO', v: aviso.color_pelo || '' },
    { k: 'COLOR DE OJOS', v: aviso.color_ojos || '' },
    { k: 'ORIENTACION', v: aviso.orientacion || '' },
    { k: 'ESTILO', v: aviso.estilo || '' },
    { k: 'CIUDAD', v: ciudad },
    { k: 'IDIOMAS', v: idiomasTexto },
    { k: 'TARIFA', v: formatPrecio(aviso.precio) },
    { k: 'EN GIRA', v: giraTexto },
  ].filter(it => it.v && String(it.v).trim() !== '');

  const copyLink = async () => {
    try {
      await navigator.clipboard.writeText(shareUrl);
      alert('Enlace copiado');
    } catch {}
  };

  return (
    <div className="min-h-screen">
      <div className="max-w-6xl mx-auto px-4 py-6">
        <nav className="text-sm text-gray-400 mb-6">
          Inicio / {aviso.agencia?.publica ? (
            <a href={`/agencias/${agenciaSlug}`} className="hover:text-red-400 transition-colors">{aviso.agencia?.nombre}</a>
          ) : (
            <span className="text-gray-400">{aviso.agencia?.nombre}</span>
          )} / {nombre}
        </nav>

        <BannerRotativo ubicacion="agencia_aviso_top" />

        <div className="flex flex-col md:flex-row gap-8">
          <div className="relative mx-auto md:mx-0 flex-shrink-0">
            <div className="w-48 h-48 rounded-full overflow-hidden bg-gray-800">
              {foto
                ? <img src={foto} className="w-full h-full object-cover" alt={nombre} />
                : <div className="w-full h-full flex items-center justify-center"><i className="fas fa-user text-gray-500 text-5xl"></i></div>}
            </div>
            {aviso.en_gira === 1 && (
              <div className="absolute bottom-0 left-1/2 -translate-x-1/2 translate-y-1/2 flex gap-2 z-10">
                <span className="w-9 h-9 bg-purple-500 rounded-full border-2 border-[#0a0a0f] flex items-center justify-center text-white shadow-lg" title="En gira">
                  <i className="fas fa-plane text-xs"></i>
                </span>
              </div>
            )}
          </div>
          <div className="flex-1">
            <h1 className="text-2xl font-bold">{nombre} {aviso.edad ? <span className="text-gray-400">, {aviso.edad} Años</span> : null}</h1>
            {ciudad && <p className="text-gray-400 text-sm mt-1"><i className="fas fa-map-marker-alt mr-1"></i>{ciudad}</p>}
            {aviso.agencia?.publica ? (
              <a href={`/agencias/${agenciaSlug}`} className="text-orange-400 text-sm mt-1 flex items-center gap-1 hover:text-orange-300 transition-colors">
                <i className="fas fa-building text-red-400 text-xs" /> {aviso.agencia?.nombre}
              </a>
            ) : (
              <span className="text-gray-400 text-sm mt-1 flex items-center gap-1">
                <i className="fas fa-building text-red-400 text-xs" /> {aviso.agencia?.nombre}
              </span>
            )}
            <div className="flex gap-2 mt-4 flex-wrap">
              {telDigits && (
                <div className="relative group">
                  <a href={telHref} target="_blank" onClick={() => trackContacto('llamar')} className="w-10 h-10 rounded-lg bg-red-600 flex items-center justify-center cursor-pointer" aria-label="Llamar por teléfono">
                    <i className="fas fa-phone"></i>
                  </a>
                  <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Llamar por teléfono</span>
                </div>
              )}
              {waDigits && (
                <div className="relative group">
                  <a href={waHref} target="_blank" onClick={() => trackContacto('whatsapp')} className="w-10 h-10 rounded-lg bg-[#25D366] flex items-center justify-center cursor-pointer" aria-label="Contactar por WhatsApp">
                    <i className="fab fa-whatsapp"></i>
                  </a>
                  <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Contactar por WhatsApp</span>
                </div>
              )}
              <div className="relative group">
                <button onClick={() => setShowShare(true)} className="w-10 h-10 rounded-lg bg-red-600 flex items-center justify-center cursor-pointer" aria-label="Compartir aviso">
                  <i className="fas fa-share-alt"></i>
                </button>
                <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Compartir aviso</span>
              </div>
              <div className="relative group">
                <button onClick={() => setShowQR(true)} className="w-10 h-10 rounded-lg bg-purple-600 flex items-center justify-center cursor-pointer" aria-label="Mostrar código QR">
                  <i className="fas fa-qrcode"></i>
                </button>
                <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Mostrar código QR</span>
              </div>
              {aviso.audio_preview && (
                <div className="relative group">
                  <button onClick={() => setShowAudio(true)} className="w-10 h-10 rounded-lg bg-yellow-500 flex items-center justify-center cursor-pointer" aria-label="Escuchar presentación de audio">
                    <i className="fas fa-headphones text-black"></i>
                  </button>
                  <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Escuchar presentación</span>
                </div>
              )}
              {aviso.agencia?.publica && (
                <div className="relative group">
                  <a href={`/agencias/${agenciaSlug}`} className="px-4 py-2 rounded-lg text-sm bg-gray-700 flex items-center gap-1">
                    <i className="fas fa-building"></i> Ver agencia
                  </a>
                  <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Ver perfil de la agencia</span>
                </div>
              )}
            </div>
          </div>
        </div>

        {aviso.descripcion_corta && (
          <div className="text-gray-300 text-sm mt-2 line-clamp-3" dangerouslySetInnerHTML={{ __html: sanitizeHtml(aviso.descripcion_corta) }} />
        )}
        {aviso.descripcion_larga && (
          <div className="mt-8 text-gray-200" dangerouslySetInnerHTML={{ __html: sanitizeHtml(aviso.descripcion_larga) }} />
        )}

        {detalles.length > 0 && (
          <>
            <h2 className="mt-8 mb-4 font-bold flex items-center gap-2"><i className="fas fa-clipboard-list text-red-500" /> Detalles</h2>
            <div className="grid grid-cols-2 md:grid-cols-3 gap-4 text-sm">
              {detalles.map(it => (
                <div key={it.k} className="bg-gray-900/40 rounded p-3">
                  <div className="text-gray-400 text-xs">{it.k}</div>
                  <div className="text-white">{it.v}</div>
                </div>
              ))}
            </div>
          </>
        )}

        {(serviciosInc.length > 0 || serviciosAd.length > 0) && (
          <div className="mt-6">
            <div className="text-gray-400 text-xs mb-2">SERVICIOS INCLUIDOS</div>
            <div className="flex gap-2 flex-wrap">
              {serviciosInc.map(s => <span key={s.nombre} className="px-3 py-1 bg-red-600 rounded text-xs">{s.nombre}</span>)}
            </div>
            <div className="text-gray-400 text-xs mt-4 mb-2">SERVICIOS ADICIONALES</div>
            <div className="flex gap-2 flex-wrap">
              {serviciosAd.map(s => <span key={s.nombre} className="px-3 py-1 bg-red-900/50 rounded text-xs border border-red-700">{s.nombre}</span>)}
            </div>
          </div>
        )}

        <h2 className="mt-8 mb-2 font-bold flex items-center gap-2"><i className="fas fa-images text-red-500" /> Galería</h2>
        <div className="flex flex-wrap items-center gap-3 mb-4 text-sm">
          {aviso.en_gira === 1 && (
            <span className="inline-flex items-center gap-1.5 text-purple-400">
              <i className="fas fa-plane"></i> En gira {giraTexto ? `· ${giraTexto}` : ''}
            </span>
          )}
          {aviso.creado_en && (
            <span className="inline-flex items-center gap-1.5 text-gray-400">
              <i className="fas fa-calendar"></i> {new Date(aviso.creado_en.replace(' ', 'T')).toLocaleDateString('es-CL', { month: 'short', year: 'numeric' }).replace('.', '')}
            </span>
          )}
          {ciudad && (
            <span className="inline-flex items-center gap-1.5 text-gray-400">
              <i className="fas fa-map-marker-alt"></i> {ciudad}
            </span>
          )}
        </div>
        {aviso.fotos.length === 0 ? (
          <div className="bg-gray-900/40 rounded-xl p-6 text-gray-400">Este aviso aún no tiene fotos publicadas.</div>
        ) : (
          <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
            {aviso.fotos.map((f, i) => (
              <a key={f.id ?? i} data-fancybox={`gallery-aviso-${aviso.id}`} href={f.url} className="aspect-[3/4] overflow-hidden rounded-lg bg-gray-800 relative group">
                <img src={f.url} className="w-full h-full object-cover hover:scale-105 transition" alt={nombre} loading="lazy" />
              </a>
            ))}
          </div>
        )}

        <h2 className="mt-8 mb-4 font-bold flex items-center gap-2"><i className="fas fa-layer-group text-red-500" /> Otros avisos de {aviso.agencia?.nombre}</h2>
        {aviso.otros_avisos.length === 0 ? (
          <div className="bg-gray-900/40 rounded-xl p-6 text-gray-400">Esta agencia no tiene otros avisos activos.</div>
        ) : (
          <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
            {aviso.otros_avisos.map(o => (
              <a key={o.id} href={`/agencias/${agenciaSlug}/escort-${o.id}`} className="aspect-[3/4] overflow-hidden rounded-lg bg-gray-800 relative group block">
                {o.foto_principal
                  ? <img src={o.foto_principal} className="w-full h-full object-cover hover:scale-105 transition" alt={o.nombre_artistico || 'Aviso'} />
                  : <div className="w-full h-full flex items-center justify-center"><i className="fas fa-user text-gray-500 text-4xl"></i></div>}
                <div className="absolute inset-0 bg-black/40 flex items-end p-3 group-hover:bg-black/60 transition-colors">
                  <div className="min-w-0 w-full">
                    <span className="text-white text-sm font-semibold truncate block">{o.nombre_artistico || 'Aviso'}</span>
                    {o.ciudad && <span className="text-gray-300 text-xs truncate block">{o.ciudad}</span>}
                  </div>
                </div>
              </a>
            ))}
          </div>
        )}
        {/* Comentarios del aviso */}
        <h2 className="mt-10 mb-4 font-bold">Comentarios {comentariosTotal > 0 && `(${comentariosTotal})`}</h2>
        <div className="space-y-4">
          {comentarios.length === 0 && <div className="bg-gray-900/40 rounded-xl p-6 text-gray-400">No hay comentarios aún.</div>}
          {comentarios.map((c: any, i: number) => (
            <div key={i} className="bg-gray-900/40 border border-white/10 rounded-xl p-4">
              <div className="flex items-center gap-2 mb-1">
                <div className="w-7 h-7 rounded-full bg-red-500/10 flex items-center justify-center text-red-400 text-xs font-bold">{c.usuario?.charAt(0)?.toUpperCase()}</div>
                <span className="text-gray-300 text-sm font-medium">{c.usuario}</span>
                {c.cita_verificada && <span className="text-[10px] text-green-400 bg-green-500/10 px-1.5 py-0.5 rounded-full border border-green-500/20">Cita verificada</span>}
              </div>
              <div className="flex items-center gap-2 mb-2 pl-9">
                {c.puntuacion && <span className="text-yellow-400">{Array.from({ length: c.puntuacion }).map((_, k) => <i key={k} className="fas fa-star text-[10px]" />)}</span>}
                <span className="text-gray-500 text-xs">{new Date(c.created_at).toLocaleDateString('es-CL', { day: '2-digit', month: 'long', year: 'numeric' })}</span>
              </div>
              <p className="text-gray-300 text-sm">{c.comentario}</p>
            </div>
          ))}
        </div>
        <div className="mt-6">
          <DejarComentario
            targetId={aviso.id}
            targetNombre={aviso.nombre_artistico || 'el aviso'}
            endpoint="/api/agencias/avisos/comentarios/crear.php"
            idField="aviso_id"
            onEnviado={fetchComentarios}
          />
        </div>
      </div>

      {showShare && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" onClick={() => setShowShare(false)}>
          <div className="bg-[#0a0a0f] border border-white/10 rounded-2xl max-w-md w-full p-6 relative" onClick={e => e.stopPropagation()}>
            <button onClick={() => setShowShare(false)} className="absolute top-3 right-3 text-gray-400 hover:text-white"><i className="fa-solid fa-xmark text-xl"></i></button>
            <h3 className="text-white font-bold text-lg mb-1 flex items-center gap-2">
              <i className="fa-solid fa-share-nodes text-red-400"></i> Compartir aviso
            </h3>
            <p className="text-gray-400 text-sm mb-5">Comparte el aviso de {nombre} con quien quieras</p>
            <div className="grid grid-cols-3 gap-3">
              <a href={'https://wa.me/?text=' + encodeURIComponent(waShareMsg) + '%0A' + encodeURIComponent(shareUrl)} target="_blank" className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{ background: '#25D366' }}><i className="fab fa-whatsapp text-[20px]"></i></span>
                <span className="text-white text-xs font-medium">WhatsApp</span>
              </a>
              <a href={'https://twitter.com/intent/tweet?text=' + encodeURIComponent(twShareMsg) + '&url=' + encodeURIComponent(shareUrl)} target="_blank" className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{ background: '#000' }}><i className="fab fa-x-twitter text-[20px]"></i></span>
                <span className="text-white text-xs font-medium">X / Twitter</span>
              </a>
              <a href={'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(shareUrl)} target="_blank" className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{ background: '#1877F2' }}><i className="fab fa-facebook text-[20px]"></i></span>
                <span className="text-white text-xs font-medium">Facebook</span>
              </a>
              <a href={'https://t.me/share/url?url=' + encodeURIComponent(shareUrl) + '&text=' + encodeURIComponent(tgShareMsg)} target="_blank" className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{ background: '#229ED9' }}><i className="fab fa-telegram text-[20px]"></i></span>
                <span className="text-white text-xs font-medium">Telegram</span>
              </a>
              <a href={'mailto:?subject=' + encodeURIComponent(waShareMsg) + '&body=' + encodeURIComponent(waShareMsg + '\n' + shareUrl)} className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{ background: '#6b7280' }}><i className="fas fa-envelope"></i></span>
                <span className="text-white text-xs font-medium">Email</span>
              </a>
            </div>
            <button onClick={copyLink} className="mt-4 w-full flex items-center justify-center gap-2 px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white font-medium rounded-lg text-sm transition-all">
              <i className="fas fa-link"></i> Copiar enlace
            </button>
          </div>
        </div>
      )}

      {showQR && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" onClick={() => setShowQR(false)}>
          <div className="bg-[#0a0a0f] border border-white/10 rounded-xl p-6 max-w-sm w-full text-center" onClick={e => e.stopPropagation()}>
            <h3 className="text-white font-semibold mb-4">Código QR del aviso</h3>
            <QRCode url={shareUrl} title={nombre} size={260} />
            <p className="text-gray-400 text-xs mt-3">Escanea para abrir este aviso</p>
            <button onClick={() => setShowQR(false)} className="mt-4 px-4 py-2 bg-red-600 rounded-lg text-sm text-white">Cerrar</button>
          </div>
        </div>
      )}

      {/* Audio Modal */}
      {showAudio && aviso?.audio_preview && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-sm p-4" onClick={() => setShowAudio(false)}>
          <div className="bg-gradient-to-b from-[#14141b] to-[#0a0a0f] border border-white/10 rounded-[28px] max-w-md w-full p-7 relative shadow-2xl" onClick={e => e.stopPropagation()}>
            <button onClick={() => setShowAudio(false)} className="absolute top-4 right-4 text-gray-400 hover:text-white transition-colors">
              <i className="fa-solid fa-xmark text-xl"></i>
            </button>
            <div className="flex flex-col items-center text-center">
              <div className="w-16 h-16 rounded-2xl bg-gradient-to-br from-indigo-600 to-indigo-400 flex items-center justify-center mb-4 shadow-lg">
                <i className="fas fa-headphones text-white text-2xl"></i>
              </div>
              <h3 className="text-white font-bold text-xl mb-1">Presentación de {aviso.nombre_artistico}</h3>
              <p className="text-gray-400 text-sm mb-6">Escucha su mensaje de audio personalizado</p>
              <div className="w-full bg-gray-900/60 rounded-2xl p-4 border border-white/5">
                <audio controls className="w-full [&::-webkit-media-controls-panel]:bg-gray-800">
                  <source src={aviso.audio_preview} type="audio/mpeg" />
                  Tu navegador no soporta audio.
                </audio>
              </div>
            </div>
          </div>
        </div>
      )}

    </div>
  );
}
