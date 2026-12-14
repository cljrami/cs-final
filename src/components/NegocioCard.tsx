// src/components/NegocioCard.tsx
interface Negocio {
  id: number;
  uid?: string;
  origen?: 'negocio' | 'anuncio';
  nombre: string;
  slug: string;
  categoria: string;
  ciudad_nombre?: string | null;
  logo_url?: string | null;
  portada_url?: string | null;
  destacado?: number;
}

const humanizar = (slug: string) => {
  const texto = slug.replace(/[-_]/g, ' ').trim();
  return texto ? texto.charAt(0).toUpperCase() + texto.slice(1) : texto;
};

export default function NegocioCard({ negocio }: { negocio: Negocio }) {
  const imgSrc = negocio.portada_url || negocio.logo_url || '';
  const url = `/directorio/negocio/${negocio.slug}`;

  return (
    <a
      href={url}
      className="group block bg-surface rounded-xl overflow-hidden border border-white/5 hover:border-red-500/30 transition-all duration-300 hover:-translate-y-1 hover:shadow-xl hover:shadow-red-500/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 focus-visible:ring-offset-page"
    >
      <div className="relative aspect-[3/4] bg-gradient-to-b from-raised to-surface overflow-hidden">
        {imgSrc ? (
          <img
            src={imgSrc}
            alt={negocio.nombre}
            width={320}
            height={427}
            className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
            loading="lazy"
            decoding="async"
          />
        ) : (
          <div className="w-full h-full flex items-center justify-center bg-gray-800/50">
            <div className="w-20 h-20 rounded-full bg-raised flex items-center justify-center">
              <i className="fas fa-store text-3xl text-muted"></i>
            </div>
          </div>
        )}
        <div className="absolute top-3 left-3 bg-black/50 backdrop-blur-sm rounded-full px-2.5 py-1 flex items-center gap-1.5">
          <i className="fas fa-store text-red-400 text-xs"></i>
          <span className="text-white text-xs font-medium">{humanizar(negocio.categoria)}</span>
        </div>
        {Number(negocio.destacado) === 1 && (
          <div className="absolute top-3 right-3 bg-yellow-500 text-yellow-900 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide">
            Destacado
          </div>
        )}
      </div>
      <div className="p-3">
        <h3 className="text-white font-semibold text-sm leading-tight group-hover:text-red-300 transition-colors truncate">
          {negocio.nombre}
        </h3>
        <div className="flex items-center gap-2 mt-2 text-xs text-gray-500">
          {negocio.ciudad_nombre && (
            <span className="flex items-center gap-1">
              <i className="fas fa-map-marker-alt text-red-400"></i>
              {negocio.ciudad_nombre}
            </span>
          )}
        </div>
      </div>
    </a>
  );
}
