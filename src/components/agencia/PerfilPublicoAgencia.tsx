"use client";
import { useEffect, useState } from 'react';
import { sanitizeHtml } from '../../lib/sanitize';
import { Skeleton } from '../ui/Skeleton';
import QRCode from '../escort/QRCode';
import { Swiper, SwiperSlide } from 'swiper/react';
import { FreeMode, Navigation } from 'swiper/modules';
import 'swiper/css';
import 'swiper/css/navigation';
import { AVISOS_CAROUSEL } from '../../lib/carousel';

interface Aviso {
  id:number; nombre_artistico:string|null; edad:number|null; ciudad:string|null;
  foto_principal:string|null; descripcion_corta:string|null; url?:string;
}

interface Agencia {
  id:number; nombre:string; slug:string; ciudad:string|null; descripcion:string|null;
  telefono:string|null; whatsapp:string|null; sitio_web:string|null; logo_url:string|null;
  redes_sociales:string|null; activa:number; cuenta_aprobada:number;
}

interface Redes {
  instagram?:string; facebook?:string; tiktok?:string; x?:string; twitter?:string;
}

export default function PerfilPublicoAgencia({ slug }: { slug?: string }) {
  const [agencia,setAgencia]=useState<Agencia|null>(null);
  const [avisos,setAvisos]=useState<Aviso[]>([]);
  const [loading,setLoading]=useState(true);
  const [shareConfig,setShareConfig]=useState({siteName:'ConsexVIP',waTemplate:'Te recomiendo el perfil de {nombre} en {site_name}',twTemplate:'Te recomiendo el perfil de {nombre} en {site_name}',tgTemplate:'Te recomiendo el perfil de {nombre} en {site_name}',chatTemplate:'Hola, vi tu perfil en {site_name}. Me interesa conocer más sobre {nombre}.'});
  const [showQR,setShowQR]=useState(false);
  const [showShare,setShowShare]=useState(false);

  const normalizePhone = (raw?: string|null) => {
    if(!raw) return '';
    const digits = raw.replace(/\D/g, '');
    if(!digits) return '';
    if(digits.startsWith('56')) return digits;
    if(digits.startsWith('9')) return '56' + digits;
    return digits;
  };

  const handleShare = () => { setShowShare(true); };
  const handleQR = () => { setShowQR(true); };
  const copyLink = async () => {
    try{ await navigator.clipboard.writeText(window.location.href); alert('Enlace copiado'); }catch{}
  };

  useEffect(()=>{
    let s=slug;
    if(!s){
      const path=window.location.pathname;
      if(path.startsWith('/agencias/')){
        s=path.substring('/agencias/'.length).split('/')[0];
      }
    }
    if(!s) { setLoading(false); return; }
    fetch('/api/agencias/publicas.php?slug=' + encodeURIComponent(s) + '&_t=' + Date.now())
      .then(r=>r.json())
      .then(d=>{
        if(d.success && d.agencia) {
          setAgencia(d.agencia);
          setAvisos(Array.isArray(d.avisos) ? d.avisos : []);
          const p = d.agencia;
          const siteName = shareConfig.siteName || 'ConsexVIP';
          fetch('/api/config/site.php', { cache: 'no-store' })
            .then(r=>r.json())
            .then(cfg=>{
              if(!cfg.success) return;
              const tpl = cfg.data?.seo_perfil_titulo || '';
              if(!tpl) {
                const fallback = p.nombre + ' | ' + siteName;
                document.title = fallback;
                const og = document.querySelector('meta[property="og:title"]');
                if(og) og.setAttribute('content', fallback);
                const tw = document.querySelector('meta[name="twitter:title"]');
                if(tw) tw.setAttribute('content', fallback);
                return;
              }
              const title = tpl.replace(/\{(\w+)\}/g, (m,k)=>{
                const map: Record<string,string> = {
                  nombre: p.nombre || '',
                  site_name: siteName,
                  ciudad: p.ciudad || '',
                };
                const v = map[k];
                return v !== undefined && v !== '' ? String(v) : m;
              });
              if(title.indexOf('{') === -1) {
                document.title = title;
                const og = document.querySelector('meta[property="og:title"]');
                if(og) og.setAttribute('content', title);
                const tw = document.querySelector('meta[name="twitter:title"]');
                if(tw) tw.setAttribute('content', title);
              }
            })
            .catch(()=>{});
        } else {
          setAgencia(null);
          setAvisos([]);
        }
        setLoading(false);
      })
      .catch(()=>{
        setLoading(false);
        setAgencia(null);
      });
  },[slug]);

  useEffect(()=>{
    let mounted=true;
    fetch('/api/config/public.php')
      .then(r=>r.json())
      .then(d=>{
        if(mounted && d.success && d.config){
          setShareConfig({
            siteName: d.config.share_site_name || 'ConsexVIP',
            waTemplate: d.config.share_whatsapp_template || 'Te recomiendo el perfil de {nombre} en {site_name}',
            twTemplate: d.config.share_twitter_template || 'Te recomiendo el perfil de {nombre} en {site_name}',
            tgTemplate: d.config.share_telegram_template || 'Te recomiendo el perfil de {nombre} en {site_name}',
            chatTemplate: d.config.chat_whatsapp_template || 'Hola, vi tu perfil en {site_name}. Me interesa conocer más sobre {nombre}.',
          });
        }
      })
      .catch(()=>{});
    return ()=>{mounted=false;};
  },[]);

  useEffect(()=>{
    if(!agencia) return;
    const isActive = Number(agencia.activa) === 1;
    const siteName = "ConsexVIP";
    const nombre = agencia.nombre || '';
    const ciudad = agencia.ciudad || '';
    const desc = agencia.descripcion || '';
    const logo = agencia.logo_url || '';

    let plain = '';
    if(desc){
      const tmp = document.createElement('div');
      tmp.innerHTML = sanitizeHtml(desc);
      plain = (tmp.textContent || '').replace(/\s+/g, ' ').trim();
    }
    const description = isActive && plain
      ? plain.slice(0, 160)
      : nombre + ', agencia en ' + ciudad + '. ' + siteName;
    const metaDesc = document.querySelector('meta[name="description"]') as HTMLMetaElement | null;
    if(metaDesc) metaDesc.content = description;
    const metaOgDesc = document.querySelector('meta[property="og:description"]') as HTMLMetaElement | null;
    if(metaOgDesc) metaOgDesc.content = description;

    const canonicalHref = window.location.origin + window.location.pathname;
    let linkCanon = document.querySelector('link[rel="canonical"]') as HTMLLinkElement | null;
    if(!linkCanon){
      linkCanon = document.createElement('link');
      linkCanon.rel = 'canonical';
      document.head.appendChild(linkCanon);
    }
    linkCanon.href = canonicalHref;

    const metaRobots = document.querySelector('meta[name="robots"]') as HTMLMetaElement | null;
    if(metaRobots){
      metaRobots.content = isActive ? 'INDEX, FOLLOW' : 'NOINDEX, FOLLOW';
    }

    const setMeta = (attr: 'name'|'property', key: string, content: string) => {
      let el = document.querySelector('meta[' + attr + '="' + key + '"]') as HTMLMetaElement | null;
      if(!el){
        el = document.createElement('meta');
        el.setAttribute(attr, key);
        document.head.appendChild(el);
      }
      el.setAttribute('content', content);
    };
    setMeta('property','og:url', canonicalHref);
    setMeta('property','og:type', 'profile');
    setMeta('name','twitter:description', description);
    if(logo){
      setMeta('property','og:image', logo);
      setMeta('name','twitter:image', logo);
      setMeta('name','twitter:card', 'summary_large_image');
    }

    const schemaId = 'perfil-agencia-schema';
    let script = document.getElementById(schemaId) as HTMLScriptElement | null;
    if(!script){
      script = document.createElement('script');
      script.id = schemaId;
      script.type = 'application/ld+json';
      document.head.appendChild(script);
    }
    const schema = {
      '@context': 'https://schema.org',
      '@type': 'Organization',
      name: nombre,
      image: logo || undefined,
      address: ciudad ? { '@type': 'PostalAddress', addressLocality: ciudad } : undefined,
      description: description,
      url: canonicalHref,
      ...(agencia.whatsapp ? { telephone: agencia.whatsapp } : {}),
    };
    script.textContent = JSON.stringify(schema);

  },[agencia?.id, agencia?.activa, agencia?.nombre, agencia?.ciudad, agencia?.descripcion, agencia?.logo_url, agencia?.whatsapp]);

  if(loading) {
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
                {Array.from({length:4}).map((_,i)=><Skeleton key={i} width={48} height={48} />)}
              </div>
            </div>
          </div>
          <div className="mt-8 space-y-3">
            <Skeleton width="100%" height={14} count={3} />
          </div>
          <Skeleton width={120} height={20} className="mt-8 mb-4" />
          <div className="grid grid-cols-2 md:grid-cols-3 gap-4">
            {Array.from({length:6}).map((_,i)=>
              <div key={i} className="bg-gray-900/40 rounded p-3 space-y-2">
                <Skeleton width={60} height={12} />
                <Skeleton width={100} height={14} />
              </div>
            )}
          </div>
          <Skeleton width={80} height={20} className="mt-8 mb-2" />
          <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
            {Array.from({length:8}).map((_,i)=>
              <Skeleton key={i} width="100%" height={240} style={{aspectRatio:'3/4'}} />
            )}
          </div>
        </div>
      </div>
    );
  }

  if(!agencia) return (
    <div className="min-h-screen bg-[#0a0a0f] flex items-center justify-center text-white px-4">
      <div className="text-center max-w-lg mx-auto">
        <div className="w-32 h-32 mx-auto mb-6 rounded-full bg-gray-700 flex items-center justify-center overflow-hidden border-2 border-gray-600">
          <i className="fas fa-building text-gray-400 text-4xl"></i>
        </div>
        <h1 className="text-2xl font-bold mb-1">Agencia no encontrada</h1>
        <p className="text-gray-400 text-sm mb-6">La agencia solicitada no existe o no está disponible.</p>
        <div className="flex flex-col sm:flex-row gap-3 justify-center">
          <button
            onClick={()=>window.history.length>1?window.history.back():window.location.href='/'}
            className="inline-flex items-center justify-center gap-2 px-6 py-3 bg-gray-800 hover:bg-gray-700 text-white border border-white/10 rounded-lg font-medium transition-all"
          >
            <i className="fas fa-arrow-left"></i> Volver
          </button>
        </div>
      </div>
    </div>
  );

  const isActive = Number(agencia.activa) === 1;
  const nombre = agencia.nombre || '';
  const ciudad = agencia.ciudad || '';
  const logo = agencia.logo_url || '';
  const siteName = shareConfig.siteName;
  const buildMessage = (template:string) => template.replaceAll('{nombre}', nombre).replaceAll('{site_name}', siteName);
  const waShareMsg = buildMessage(shareConfig.waTemplate);
  const twShareMsg = buildMessage(shareConfig.twTemplate);
  const tgShareMsg = buildMessage(shareConfig.tgTemplate);
  const chatMsg = buildMessage(shareConfig.chatTemplate);
  const waDigits = normalizePhone(agencia.whatsapp);
  const telDigits = normalizePhone(agencia.telefono);
  const waHref = waDigits ? 'https://api.whatsapp.com/send?phone=' + waDigits + '&text=' + encodeURIComponent(chatMsg) : '';
  const telHref = telDigits ? 'tel:+' + telDigits : '';
  const shareUrl = 'https://www.consexvip.cl/agencias/' + agencia.slug;

  let redes: Redes = {};
  if(agencia.redes_sociales){
    try{
      const parsed = JSON.parse(agencia.redes_sociales);
      if(parsed && typeof parsed === 'object') redes = parsed;
    }catch{}
  }
  const socialHref = (net:'instagram'|'facebook'|'tiktok'|'x', val?:string) => {
    if(!val) return '';
    const v = String(val).trim();
    if(v.indexOf('http://') === 0 || v.indexOf('https://') === 0) return v;
    const h = v.replace(/^@/, '');
    if(net === 'instagram') return 'https://instagram.com/' + h;
    if(net === 'facebook') return 'https://facebook.com/' + h;
    if(net === 'tiktok') return 'https://tiktok.com/@' + h;
    return 'https://x.com/' + h;
  };
  const instagramHref = socialHref('instagram', redes.instagram);
  const facebookHref = socialHref('facebook', redes.facebook);
  const tiktokHref = socialHref('tiktok', redes.tiktok);
  const xHref = socialHref('x', redes.x || redes.twitter);

  const detalles = [
    {k:'CIUDAD', v: ciudad},
    {k:'SITIO WEB', v: agencia.sitio_web || ''},
    {k:'TELÉFONO', v: agencia.telefono || ''},
    {k:'WHATSAPP', v: agencia.whatsapp || ''},
  ].filter(it=>it.v && String(it.v).trim() !== '');

  return (
    <div className="min-h-screen">
      <div className="max-w-6xl mx-auto px-4 py-6">
        <nav className="text-sm text-gray-400 mb-6">
          <a href="/" className="hover:text-red-400 transition-colors">Inicio</a>
          {' / '}
          <a href="/agencias/" className="hover:text-red-400 transition-colors">Agencias</a>
          {ciudad && (<> {' / '} <span>{ciudad}</span></>)}
          {' / '}
          <span className="text-gray-300">{nombre}</span>
        </nav>
        <div className="flex flex-col md:flex-row gap-8">
          <div className="relative mx-auto md:mx-0 flex-shrink-0">
            <div className="w-48 h-48 rounded-full overflow-hidden bg-gray-800 flex items-center justify-center">
              {logo
                ? <img src={logo} className="w-full h-full object-cover" alt={nombre}/>
                : <i className="fas fa-building text-gray-500 text-5xl"></i>}
            </div>
          </div>
          <div className="flex-1">
            <h1 className="text-2xl font-bold">{nombre}</h1>
            {ciudad && <p className="text-gray-400 text-sm mt-1">{ciudad}</p>}
            {agencia.sitio_web && (
              <a href={agencia.sitio_web} target="_blank" rel="noopener" className="text-red-400 hover:text-red-300 text-sm font-semibold flex items-center gap-1 mt-2">
                <i className="fas fa-globe"></i> Sitio web
              </a>
            )}
            <div className="flex gap-2 mt-4 flex-wrap">
              {telDigits && (
                <div className="relative group">
                  <a href={telHref} target="_blank" className="w-10 h-10 rounded-lg bg-red-600 flex items-center justify-center cursor-pointer" aria-label="Llamar por teléfono">
                    <i className="fas fa-phone"></i>
                  </a>
                  <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Llamar por teléfono</span>
                </div>
              )}
              {waDigits && (
                <div className="relative group">
                  <a href={waHref} target="_blank" className="w-10 h-10 rounded-lg bg-[#25D366] flex items-center justify-center cursor-pointer" aria-label="Contactar por WhatsApp">
                    <i className="fab fa-whatsapp"></i>
                  </a>
                  <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Contactar por WhatsApp</span>
                </div>
              )}
              <div className="relative group">
                <button onClick={handleShare} className="w-10 h-10 rounded-lg bg-red-600 flex items-center justify-center cursor-pointer" aria-label="Compartir perfil">
                  <i className="fas fa-share-alt"></i>
                </button>
                <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Compartir perfil</span>
              </div>
              <div className="relative group">
                <button onClick={handleQR} className="w-10 h-10 rounded-lg bg-purple-600 flex items-center justify-center cursor-pointer" aria-label="Mostrar código QR">
                  <i className="fas fa-qrcode"></i>
                </button>
                <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Mostrar código QR</span>
              </div>
              {avisos.length > 0 && (
                <div className="relative group">
                  <a href="#avisos" className="px-4 py-2 rounded-lg text-sm bg-gray-700 flex items-center gap-1">
                    <i className="fas fa-images"></i> Ver avisos
                  </a>
                  <span className="absolute left-1/2 -translate-x-1/2 bottom-full mb-2 whitespace-nowrap px-2 py-1 text-xs rounded-md bg-gray-900/90 text-white opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-10">Ver todos los avisos</span>
                </div>
              )}
            </div>
            {(instagramHref || facebookHref || tiktokHref || xHref) && (
              <div className="flex gap-2 mt-4">
                {instagramHref && (
                  <a href={instagramHref} target="_blank" rel="noopener" className="w-9 h-9 rounded-lg bg-gray-800 hover:bg-gray-700 flex items-center justify-center" aria-label="Instagram">
                    <i className="fab fa-instagram"></i>
                  </a>
                )}
                {facebookHref && (
                  <a href={facebookHref} target="_blank" rel="noopener" className="w-9 h-9 rounded-lg bg-gray-800 hover:bg-gray-700 flex items-center justify-center" aria-label="Facebook">
                    <i className="fab fa-facebook"></i>
                  </a>
                )}
                {tiktokHref && (
                  <a href={tiktokHref} target="_blank" rel="noopener" className="w-9 h-9 rounded-lg bg-gray-800 hover:bg-gray-700 flex items-center justify-center" aria-label="TikTok">
                    <i className="fab fa-tiktok"></i>
                  </a>
                )}
                {xHref && (
                  <a href={xHref} target="_blank" rel="noopener" className="w-9 h-9 rounded-lg bg-gray-800 hover:bg-gray-700 flex items-center justify-center" aria-label="X / Twitter">
                    <i className="fab fa-x-twitter"></i>
                  </a>
                )}
              </div>
            )}
          </div>
        </div>

        {agencia.descripcion && (
          <div className="mt-8 text-gray-200" dangerouslySetInnerHTML={{__html:sanitizeHtml(agencia.descripcion)}}/>
        )}

        <h2 className="mt-8 mb-4 font-bold flex items-center gap-2"><i className="fas fa-clipboard-list text-red-500"/> Detalles</h2>
        <div className="grid grid-cols-2 md:grid-cols-3 gap-4 text-sm">
          {detalles.map(it=>(
            <div key={it.k} className="bg-gray-900/40 rounded p-3">
              <div className="text-gray-400 text-xs">{it.k}</div>
              <div className="text-white">{it.v}</div>
            </div>
          ))}
        </div>

        <h2 id="avisos" className="mt-8 mb-2 font-bold flex items-center gap-2"><i className="fas fa-images text-red-500"/> Avisos de {nombre}</h2>
        <div className="flex flex-wrap items-center gap-3 mb-4 text-sm">
          {isActive && (
            <span className="inline-flex items-center gap-1.5 text-green-400">
              <i className="fas fa-check-circle"></i> Activa
            </span>
          )}
          {Number(agencia.cuenta_aprobada) === 1 && (
            <span className="inline-flex items-center text-amber-400">Cuenta aprobada</span>
          )}
          {ciudad && (
            <span className="inline-flex items-center gap-1.5 text-gray-400">
              <i className="fas fa-map-marker-alt"></i> {ciudad}
            </span>
          )}
          <span className="inline-flex items-center gap-1.5 text-gray-400">
            <i className="fas fa-user"></i> {avisos.length} {avisos.length === 1 ? 'aviso' : 'avisos'}
          </span>
        </div>
        {avisos.length === 0 ? (
          <div className="bg-gray-900/40 rounded-xl p-6 text-gray-400">Esta agencia aún no tiene avisos publicados.</div>
        ) : (
          <div className="relative">
            <Swiper
              modules={[FreeMode, Navigation]}
              freeMode={true}
              slidesPerView={AVISOS_CAROUSEL.slidesPerView}
              spaceBetween={8}
              grabCursor={true}
              navigation={true}
              className="pb-2 agencia-avisos-swiper"
              breakpoints={AVISOS_CAROUSEL.breakpoints}
            >
              {avisos.map(a=>(
                <SwiperSlide key={a.id}>
                  <a href={'/agencias/' + agencia.slug + '/escort-' + a.id} className="aspect-[3/4] overflow-hidden rounded-lg bg-gray-800 relative group block">
                    {a.foto_principal
                      ? <img src={a.foto_principal} className="w-full h-full object-cover hover:scale-105 transition" alt={a.nombre_artistico || 'Aviso'}/>
                      : <div className="w-full h-full flex items-center justify-center"><i className="fas fa-user text-gray-500 text-4xl"></i></div>}
                    <div className="absolute inset-0 bg-black/40 flex items-end p-3 group-hover:bg-black/60 transition-colors">
                      <div className="min-w-0 w-full">
                        <span className="text-white text-sm font-semibold truncate block">{a.nombre_artistico || 'Aviso'}</span>
                        {(a.edad || a.ciudad) && (
                          <span className="text-gray-300 text-xs truncate block">
                            {[a.edad ? a.edad + ' años' : '', a.ciudad || ''].filter(Boolean).join(' · ')}
                          </span>
                        )}
                      </div>
                    </div>
                  </a>
                </SwiperSlide>
              ))}
            </Swiper>
            <style>{`
              .agencia-avisos-swiper .swiper-button-next,
              .agencia-avisos-swiper .swiper-button-prev {
                width: 36px;
                height: 36px;
                background: rgba(20, 20, 30, 0.92);
                border: 1px solid rgba(255, 255, 255, 0.15);
                border-radius: 50%;
                color: #ef4444;
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.4);
              }
              .agencia-avisos-swiper .swiper-button-next:hover,
              .agencia-avisos-swiper .swiper-button-prev:hover {
                background: rgba(30, 30, 45, 0.95);
                border-color: rgba(239, 68, 68, 0.5);
              }
              .agencia-avisos-swiper .swiper-button-next::after,
              .agencia-avisos-swiper .swiper-button-prev::after {
                font-size: 14px;
                font-weight: 700;
              }
              .agencia-avisos-swiper .swiper-button-prev { left: 4px; }
              .agencia-avisos-swiper .swiper-button-next { right: 4px; }
            `}</style>
          </div>
        )}
      </div>

      {showShare && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" onClick={()=>setShowShare(false)}>
          <div className="bg-[#0a0a0f] border border-white/10 rounded-2xl max-w-md w-full p-6 relative" onClick={e=>e.stopPropagation()}>
            <button onClick={()=>setShowShare(false)} className="absolute top-3 right-3 text-gray-400 hover:text-white"><i className="fa-solid fa-xmark text-xl"></i></button>
            <h3 className="text-white font-bold text-lg mb-1 flex items-center gap-2">
              <i className="fa-solid fa-share-nodes text-red-400"></i> Compartir perfil
            </h3>
            <p className="text-gray-400 text-sm mb-5">Comparte el perfil de {nombre} con quien quieras</p>
            <div className="grid grid-cols-3 gap-3">
              <a href={'https://wa.me/?text=' + encodeURIComponent(waShareMsg) + '%0A' + encodeURIComponent(shareUrl)} target="_blank" className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{background:'#25D366'}}><i className="fab fa-whatsapp text-[20px]"></i></span>
                <span className="text-white text-xs font-medium">WhatsApp</span>
              </a>
              <a href={'https://twitter.com/intent/tweet?text=' + encodeURIComponent(twShareMsg) + '&url=' + encodeURIComponent(shareUrl)} target="_blank" className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{background:'#000'}}><i className="fab fa-x-twitter text-[20px]"></i></span>
                <span className="text-white text-xs font-medium">X / Twitter</span>
              </a>
              <a href={'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(shareUrl)} target="_blank" className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{background:'#1877F2'}}><i className="fab fa-facebook text-[20px]"></i></span>
                <span className="text-white text-xs font-medium">Facebook</span>
              </a>
              <a href={'https://t.me/share/url?url=' + encodeURIComponent(shareUrl) + '&text=' + encodeURIComponent(tgShareMsg)} target="_blank" className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{background:'#229ED9'}}><i className="fab fa-telegram text-[20px]"></i></span>
                <span className="text-white text-xs font-medium">Telegram</span>
              </a>
              <a href={'mailto:?subject=' + encodeURIComponent(waShareMsg) + '&body=' + encodeURIComponent(waShareMsg + '\n' + shareUrl)} className="flex flex-col items-center gap-2 p-3 bg-gray-800 hover:bg-gray-700 rounded-xl transition-all">
                <span className="w-11 h-11 rounded-full flex items-center justify-center text-white text-lg" style={{background:'#6b7280'}}><i className="fas fa-envelope"></i></span>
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
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" onClick={()=>setShowQR(false)}>
          <div className="bg-[#0a0a0f] border border-white/10 rounded-xl p-6 max-w-sm w-full text-center" onClick={e=>e.stopPropagation()}>
            <h3 className="text-white font-semibold mb-4">Código QR del perfil</h3>
            <QRCode url={shareUrl} title={nombre} size={260} />
            <p className="text-gray-400 text-xs mt-3">Escanea para abrir este perfil</p>
            <button onClick={()=>setShowQR(false)} className="mt-4 px-4 py-2 bg-red-600 rounded-lg text-sm text-white">Cerrar</button>
          </div>
        </div>
      )}
    </div>
  );
}
