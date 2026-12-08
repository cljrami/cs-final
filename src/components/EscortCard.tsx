// src/components/EscortCard.tsx
import type { Escort, EscortCardProps } from '../types/escort';
import { isNueva } from '../utils/fecha';
import { Skeleton } from './ui/Skeleton';
import { useSiteTexts } from '../hooks/useSiteTexts';
import AudioPreviewPlayer from './escort/AudioPreviewPlayer';

function getImageSrcSet(src: string): string {
  if (!src) return '';
  const base = src.split('?')[0];
  const ext = base.split('.').pop()?.toLowerCase();
  if (ext === 'gif') return '';
  if (!['jpg', 'jpeg', 'png', 'webp'].includes(ext || '')) return '';
  
  const widths = [320, 480, 640];
  return widths
    .map(w => `${base}?w=${w}&q=65&fm=webp ${w}w`)
    .join(', ');
}

function getResizedSrc(src: string): string {
  if (!src) return '';
  const base = src.split('?')[0];
  const ext = base.split('.').pop()?.toLowerCase();
  if (ext === 'gif') return base;
  if (!['jpg', 'jpeg', 'png', 'webp'].includes(ext || '')) return src;
  return `${base}?w=640&q=65&fm=webp`;
}

function getBlurDataURL(src: string): string {
  if (!src) return '';
  // Very small base64 placeholder - 10px blurred version
  return `data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFUlEQVR42mNk+M9Qz0AEYBxVSF+FAAh5DwHEEwKLAAAAABJRU5ErkJggg==`;
}

export default function EscortCard({ escort, skeleton = false, priority = false }: EscortCardProps) {
  const imgSrc = getResizedSrc(escort.foto_principal);
  const srcSet = getImageSrcSet(imgSrc || '');
  const blurDataURL = getBlurDataURL(imgSrc || '');
  const texts = useSiteTexts();

  const T = {
    disponible: texts?.badge_disponible || 'Disponible',
    gira: texts?.badge_gira || 'En gira',
    giraCiudad: texts?.badge_gira_ciudad || 'En gira en {ciudad}',
    nueva: texts?.badge_nueva || 'Nueva',
    verificada: texts?.badge_verificada || 'Verificada',
    vips: texts?.badge_vip || 'VIP',
    anios: texts?.badge_anios || '{edad} años',
    valoracion: texts?.badge_valoracion || 'Valoración: {rating} estrellas, {reseñas} reseñas',
  };

  const fmt = (tpl: string, vars: Record<string, string>) => tpl.replace(/\{(\w+)\}/g, (m, k) => vars[k] ?? m);

  if (skeleton) {
    return (
      <a className="group block bg-surface rounded-xl overflow-hidden border border-white/5 animate-pulse pointer-events-none">
        <div className="relative aspect-[3/4] bg-gradient-to-b from-raised to-surface overflow-hidden">
          <Skeleton className="w-full h-full !rounded-none" />
        </div>
        <div className="p-3">
          <div className="mb-1.5">
            <Skeleton width="60%" height={20} />
          </div>
          <Skeleton width="40%" height={14} />
        </div>
      </a>
    );
  }

  return (
    <a
      href={escort.url || `/escort-${escort.id}`}
      className="group block bg-surface rounded-xl overflow-hidden border border-white/5 hover:border-red-500/30 transition-all duration-300 hover:-translate-y-1 hover:shadow-xl hover:shadow-red-500/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 focus-visible:ring-offset-page"
    >
      <div className="relative aspect-[3/4] bg-gradient-to-b from-raised to-surface overflow-hidden">
        {imgSrc ? (
          <picture>
            <source
              srcSet={srcSet}
              sizes="(max-width: 640px) 320px, (max-width: 1024px) 480px, 640px"
              type="image/webp"
            />
            <img
              src={imgSrc}
              srcSet={srcSet}
              alt={escort.nombre}
              width={320}
              height={427}
              className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
              loading={priority ? 'eager' : 'lazy'}
              fetchPriority={priority ? 'high' : 'auto'}
              decoding="async"
              style={{ opacity: 1 }}
              onError={(e) => { (e.target as HTMLImageElement).style.display = 'none'; }}
            />
          </picture>
        ) : (
          <div className="w-full h-full flex items-center justify-center" aria-hidden="true">
            <div className="w-20 h-20 rounded-full bg-raised flex items-center justify-center">
              <i className="fas fa-user text-3xl text-muted"></i>
            </div>
          </div>
        )}

        {/* Audio preview play button */}
        <AudioPreviewPlayer audioUrl={escort.audio_preview ?? null} size="md" />

        {escort.disponible_ahora === 1 && (
          <span className="absolute top-2 left-2 z-10 flex items-center justify-center w-4 h-4 rounded-full bg-green-500 shadow-lg shadow-green-600/50 animate-pulse" title={T.disponible}>
          </span>
        )}

        {escort.gira_activa === 1 && (
          <span
            className="absolute bottom-2 left-2 z-10
              bg-gradient-to-r from-purple-500 to-fuchsia-600
              text-white text-[0.6rem] sm:text-xs font-semibold px-2 py-0.5
              rounded-full flex items-center gap-1
              shadow-md shadow-purple-500/30
              border border-white/20"
            title={escort.gira_ciudad ? fmt(T.giraCiudad, { ciudad: escort.gira_ciudad }) : T.gira}
          >
            <i className="fas fa-plane-departure text-[0.5rem]"></i>{escort.gira_ciudad || T.gira}
          </span>
        )}

        {(escort.es_nueva === 1 || isNueva(escort.fecha_aprobacion)) && (
          <span
            className="absolute top-2 right-2 z-10
              bg-gradient-to-r from-amber-400 via-amber-500 to-orange-500
              text-white text-[0.6rem] sm:text-xs font-semibold px-2 py-0.5
              rounded-full flex items-center gap-1
              shadow-md shadow-amber-500/30
              border border-white/20"
            title={T.nueva}
          >
            <i className="fas fa-star text-[0.5rem]"></i>{T.nueva}
          </span>
        )}

      </div>

      <div className="p-3">
        <div className="flex items-start justify-between mb-1.5">
          <div className="flex items-center gap-1 min-w-0">
            <h3 className="text-ink font-semibold text-sm leading-tight truncate">{escort.nombre}</h3>
            {escort.agencia_nombre && (
              <p className="text-muted text-[0.65rem] leading-tight truncate">{escort.agencia_nombre}</p>
            )}
            {escort.verificado_vigente === 1 && (
              <span className="w-4 h-4 rounded-full bg-blue-500 flex items-center justify-center shrink-0" title={T.verificada}>
                <i className="fas fa-check text-[0.55rem] text-white"></i>
              </span>
            )}
            {escort.verificado === 1 && escort.verificado_vigente === 0 && (
              <span className="w-4 h-4 rounded-full bg-amber-500 flex items-center justify-center shrink-0" title="Verificada (expirada)">
                <i className="fas fa-exclamation-triangle text-[0.55rem] text-white"></i>
              </span>
            )}
            {escort.vip_vigente === 1 && (
              <span className="w-4 h-4 rounded-full bg-amber-400 flex items-center justify-center shrink-0" title={T.vips}>
                <i className="fas fa-crown text-[0.55rem] text-black"></i>
              </span>
            )}
            {escort.vip === 1 && escort.vip_vigente === 0 && (
              <span className="w-4 h-4 rounded-full bg-amber-500 flex items-center justify-center shrink-0" title="VIP (expirado)">
                <i className="fas fa-exclamation-triangle text-[0.55rem] text-white"></i>
              </span>
            )}
          </div>
          {(escort.total_valoraciones ?? 0) > 0 && (
            <div className="flex items-center gap-1 text-yellow-400 text-xs flex-shrink-0" aria-label={fmt(T.valoracion, {
              rating: Number(escort.rating).toFixed(1),
              reseñas: String(escort.total_valoraciones),
            })}>
              <i className="fas fa-star text-[0.55rem]" aria-hidden="true"></i>
              <span>{Number(escort.rating).toFixed(1)}</span>
            </div>
          )}
        </div>
        <div className="flex items-center gap-1.5 text-xs text-muted">
          <i className="fas fa-map-marker-alt text-[0.55rem] flex-shrink-0" aria-hidden="true"></i>
          <span className="truncate">{escort.ciudad}</span>
          <span className="text-gray-700" aria-hidden="true">•</span>
          <span className="text-red-400">{fmt(T.anios, { edad: String(escort.edad) })}</span>
        </div>
      </div>
    </a>
  );
}