// src/components/BannerPlaceholder.tsx
// Espacio publicitario vacío: caja oscura con enlace a /publicidad.
// Se usa en BannerRotativo y BannerSlot cuando no hay banner vendido.

interface Props {
  className?: string;
}

export default function BannerPlaceholder({ className = '' }: Props) {
  return (
    <a href="/publicidad" target="_blank" rel="noopener noreferrer" className={`block no-underline ${className}`}>
      <div
        className="aspect-[1216/280] flex flex-col items-center justify-center rounded-xl border border-dashed border-white/10 bg-[#101017] hover:border-red-500/30 transition-colors text-center"
        style={{ width: '100%', maxWidth: '1216px', margin: '0 auto' }}
      >
        <div className="font-bold text-white/90 mb-1 text-sm">PUBLICITA AQUÍ</div>
        <div className="text-xs text-gray-400 mb-1.5">Tu anuncio en consexvip.cl</div>
        <div className="text-[11px] text-gray-600">[Espacio disponible]</div>
      </div>
    </a>
  );
}
