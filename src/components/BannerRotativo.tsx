"use client";
import { useEffect, useState } from 'react';
import BannerCarousel from './BannerCarousel';
import BannerPlaceholder from './BannerPlaceholder';

interface Banner {
    id: number;
    titulo: string;
    anunciante?: string;
    texto?: string | null;
    imagen_url: string;
    url: string;
    etiqueta: string;
    placement?: string;
    lane?: number;
    ciudad?: string | null;
}

interface BannerRotativoProps {
    ubicacion: string;
    ciudadSlug?: string | null;
    intervaloSegundos?: number;
}

export default function BannerRotativo({ ubicacion, ciudadSlug, intervaloSegundos = 5 }: BannerRotativoProps) {
    const [banners, setBanners] = useState<Banner[]>([]);
    const [cargando, setCargando] = useState(true);

    useEffect(() => {
        const url = new URL('/api/banners.php', window.location.origin);
        url.searchParams.set('placement', ubicacion);
        if (ciudadSlug) {
            url.searchParams.set('ciudad_slug', ciudadSlug);
        }

        setCargando(true);
        fetch(url.toString(), { cache: 'no-store', headers: { Accept: 'application/json' } })
            .then(async (r) => {
                if (!r.ok) return null;
                try {
                    return await r.json();
                } catch {
                    return null;
                }
            })
            .then((data) => {
                if (data && data.success && Array.isArray(data.banners)) {
                    setBanners(data.banners);
                } else {
                    setBanners([]);
                }
            })
            .catch(() => {
                setBanners([]);
            })
            .finally(() => setCargando(false));
    }, [ubicacion, ciudadSlug]);

    if (cargando) return null;

    if (banners.length === 0) {
        return <BannerPlaceholder />;
    }

    return <BannerCarousel banners={banners} placement={ubicacion} intervaloSegundos={intervaloSegundos} />;
}
