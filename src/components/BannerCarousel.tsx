import { useEffect, useMemo, useRef } from 'react';
import { Swiper, SwiperSlide } from 'swiper/react';
import { Autoplay, EffectFade } from 'swiper/modules';
import swiperCssUrl from 'swiper/css?url';
import swiperEffectFadeCssUrl from 'swiper/css/effect-fade?url';

export interface BannerCarouselItem {
  id: number;
  titulo: string;
  anunciante?: string;
  texto?: string | null;
  imagen_url: string;
  url: string;
  etiqueta: string;
  enlace_url?: string;
}

interface Props {
  banners: BannerCarouselItem[];
  placement: string;
  intervaloSegundos?: number;
  className?: string;
}

const imgStyle = {
  display: 'block',
  width: 'auto',
  height: 'auto',
  maxWidth: 'min(1216px, 100%)',
  maxHeight: 'clamp(140px, 18vw, 280px)',
  margin: '0 auto',
} as const;

export default function BannerCarousel({ banners, placement, intervaloSegundos = 5, className = '' }: Props) {
  const items = useMemo(() => {
    const arr = [...banners];
    for (let i = arr.length - 1; i > 0; i--) {
      const j = Math.floor(Math.random() * (i + 1));
      [arr[i], arr[j]] = [arr[j], arr[i]];
    }
    return arr;
  }, [banners]);

  const rootRef = useRef<HTMLDivElement>(null);
  const visibleRef = useRef(false);
  const activeRef = useRef(0);
  const itemsRef = useRef(items);
  const enviadosRef = useRef<Set<number>>(new Set());
  itemsRef.current = items;

  const registrarImpresion = (index: number) => {
    const b = itemsRef.current[index];
    if (!b || enviadosRef.current.has(b.id)) return;
    enviadosRef.current.add(b.id);
    fetch('/api/banners/impresion.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ banner_id: b.id, placement }),
      keepalive: true,
    }).catch(() => {});
  };

  useEffect(() => {
    [swiperCssUrl, swiperEffectFadeCssUrl].forEach((href) => {
      if (document.querySelector(`link[data-swiper-css="${href}"]`)) return;
      const link = document.createElement('link');
      link.rel = 'stylesheet';
      link.href = href;
      link.dataset.swiperCss = href;
      document.head.appendChild(link);
    });
  }, []);

  useEffect(() => {
    if (!rootRef.current) return;
    let io: IntersectionObserver | null = null;
    try {
      io = new IntersectionObserver(
        (entradas) => {
          const visible = !!entradas[0]?.isIntersecting;
          visibleRef.current = visible;
          if (visible) registrarImpresion(activeRef.current);
        },
        { threshold: 0.25 }
      );
      io.observe(rootRef.current);
    } catch {
      // Sin IntersectionObserver: no se registra impresión
    }
    return () => { io?.disconnect(); };
  }, [placement]);

  if (items.length === 0) return null;

  const contenido = (b: BannerCarouselItem) => (
    <>
      <img
        src={b.imagen_url}
        alt={b.titulo || b.anunciante || 'Publicidad'}
        loading="lazy"
        decoding="async"
        className="mx-auto block"
        style={imgStyle}
      />
      {b.texto && (
        <span className="block mt-1 text-[11px] text-gray-400">{b.texto}</span>
      )}
      <span className="block mt-1 text-[10px] uppercase tracking-wider text-gray-600">
        {b.etiqueta || 'Publicidad'}
      </span>
    </>
  );

  const renderEnlace = (b: BannerCarouselItem) => {
    const enlace = b.enlace_url;
    if (enlace) {
      return (
        <a
          href={enlace}
          target="_blank"
          rel="sponsored nofollow noopener"
          className="block group"
          data-banner-id={b.id}
        >
          {contenido(b)}
        </a>
      );
    }
    return (
      <div className="block group" data-banner-id={b.id} style={{ cursor: 'default' }}>
        {contenido(b)}
      </div>
    );
  };

  if (items.length === 1) {
    const b = items[0];
    return (
      <div ref={rootRef} className={`banners-slot ${className}`} data-placement={placement}>
        {renderEnlace(b)}
      </div>
    );
  }

  return (
    <div ref={rootRef} className={`banners-slot ${className}`} data-placement={placement}>
      <Swiper
        key={items.map((b) => b.id).join('|')}
        modules={[Autoplay, EffectFade]}
        slidesPerView={1}
        effect="fade"
        fadeEffect={{ crossFade: true }}
        speed={500}
        rewind
        allowTouchMove={false}
        autoHeight
        autoplay={{ delay: Math.max(1, intervaloSegundos) * 1000, disableOnInteraction: false }}
        onSlideChange={(sw) => {
          activeRef.current = sw.realIndex;
          if (visibleRef.current) registrarImpresion(activeRef.current);
        }}
        className="banners-swiper"
        style={{ width: '100%' }}
      >
        {items.map((b) => (
          <SwiperSlide key={b.id}>{renderEnlace(b)}</SwiperSlide>
        ))}
      </Swiper>
    </div>
  );
}
