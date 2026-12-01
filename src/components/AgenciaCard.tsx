// src/components/AgenciaCard.tsx
interface Agencia {
  id: number;
  nombre: string;
  slug: string;
  ciudad: string | null;
  logo_url: string | null;
}

export default function AgenciaCard({ agencia }: { agencia: Agencia }) {
  const imgSrc = agencia.logo_url
    ? agencia.logo_url.split('?')[0] + '?w=320&q=70&fm=webp'
    : '';
  const srcSet = imgSrc
    ? [320, 480, 640]
        .map((w) => `${agencia.logo_url!.split('?')[0]}?w=${w}&q=65&fm=webp ${w}w`)
        .join(', ')
    : '';
  const url = `/agencias/${agencia.slug}`;

  return (
    <a
      href={url}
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
              alt={agencia.nombre}
              width={320}
              height={427}
              className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
              loading="lazy"
              decoding="async"
              style={{ opacity: 1 }}
            />
          </picture>
        ) : (
          <div className="w-full h-full flex items-center justify-center bg-gray-800/50">
            <div className="w-20 h-20 rounded-full bg-raised flex items-center justify-center">
              <i className="fas fa-building text-3xl text-muted"></i>
            </div>
          </div>
        )}
        <div className="absolute top-3 left-3 bg-black/50 backdrop-blur-sm rounded-full px-2.5 py-1 flex items-center gap-1.5">
          <i className="fas fa-building text-red-400 text-xs"></i>
          <span className="text-white text-xs font-medium">Agencia</span>
        </div>
      </div>
      <div className="p-3">
        <h3 className="text-white font-semibold text-sm leading-tight group-hover:text-red-300 transition-colors">
          {agencia.nombre}
        </h3>
        <div className="flex items-center gap-2 mt-2 text-xs text-gray-500">
          {agencia.ciudad && (
            <span className="flex items-center gap-1">
              <i className="fas fa-map-marker-alt text-red-400"></i>
              {agencia.ciudad}
            </span>
          )}
        </div>
      </div>
    </a>
  );
}
