"use client";
import { Swiper, SwiperSlide } from 'swiper/react';
import { FreeMode, Navigation } from 'swiper/modules';
import 'swiper/css';
import 'swiper/css/navigation';

interface EscortItem {
  id: number;
  nombre: string;
  edad: number;
  ciudad: string;
  foto_principal: string | null;
  rating: number;
  total_valoraciones: number;
}

export default function EscortsRecomendadas({
  escorts,
  title = "Te podría gustar",
  limit = 6,
}: {
  escorts: EscortItem[];
  title?: string;
  limit?: number;
}) {
  const items = escorts.slice(0, limit);

  if (items.length === 0) return null;

  return (
    <>
      <h2 className="mt-10 mb-4 font-bold flex items-center gap-2">
        <i className="fas fa-heart text-yellow-400" />
        {title}
      </h2>
      <div className="relative">
        <Swiper
          modules={[FreeMode, Navigation]}
          freeMode={true}
          slidesPerView={3}
          spaceBetween={8}
          grabCursor={true}
          navigation={true}
          className="pb-2"
          breakpoints={{
            640: { slidesPerView: 4 },
            1024: { slidesPerView: 5 },
          }}
        >
          {items.map((e) => (
            <SwiperSlide key={e.id}>
              <a href={`/escort-${e.id}`} className="flex flex-col gap-2">
                <div className="aspect-[3/4] overflow-hidden rounded-lg bg-gray-800 relative group">
                  <img src={e.foto_principal || '/favicon.svg'} className="w-full h-full object-cover hover:scale-105 transition" />
                </div>
                <div className="flex items-center justify-between">
                  <span className="text-sm text-white font-semibold">{e.nombre}</span>
                  <span className="text-xs text-gray-400">{e.edad} años</span>
                </div>
                <div className="flex items-center gap-1">
                  <span className="text-xs text-yellow-400">{e.ciudad}</span>
                  {e.rating > 0 && <span className="text-xs text-yellow-400">{'★'.repeat(Math.round(e.rating))}</span>}
                </div>
              </a>
            </SwiperSlide>
          ))}
        </Swiper>
      </div>
    </>
  );
}
