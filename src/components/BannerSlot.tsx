// src/components/BannerSlot.tsx
// Slot publicitario reutilizable. Carga todos los banners activos del placement/carril
// y los muestra rotando (o fijo si hay uno solo).

import { useEffect, useState } from 'react';
import BannerCarousel from './BannerCarousel';
import BannerPlaceholder from './BannerPlaceholder';

export interface BannerData {
  id: number;
  titulo: string;
  anunciante: string;
  categoria: string;
  texto?: string | null;
  imagen_url: string;
  placement: string;
  ciudad?: string | null;
  url: string;
  etiqueta: string;
}

interface Props {
  placement: string;
  ciudad?: string;
  /** Carril dentro de la posición (el footer tiene 2) */
  lane?: number;
  className?: string;
}

export default function BannerSlot({ placement, ciudad, lane = 1, className = '' }: Props) {
  const [banners, setBanners] = useState<BannerData[]>([]);

  useEffect(() => {
    let activo = true;
    setBanners([]);
    const params = new URLSearchParams({ placement, lane: String(lane) });
    if (ciudad) params.set('ciudad', ciudad);
    fetch(`/api/banners.php?${params.toString()}`, { headers: { Accept: 'application/json' } })
      .then((r) => r.json())
      .then((d) => {
        if (!activo || !d.success) return;
        const lista = Array.isArray(d.banners) ? d.banners : (d.banner ? [d.banner] : []);
        setBanners(lista);
      })
      .catch(() => {});
    return () => { activo = false; };
  }, [placement, ciudad, lane]);

  if (banners.length === 0) return <BannerPlaceholder className={className} />;

  return <BannerCarousel banners={banners} placement={placement} className={className} />;
}
