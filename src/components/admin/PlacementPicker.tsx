// src/components/admin/PlacementPicker.tsx
// Selector visual de ubicación del banner: carrusel horizontal de tarjetas,
// cada una con una mini-maqueta (CSS) que resalta la posición del banner.

import type { KeyboardEvent, ReactNode } from 'react';
import { Swiper, SwiperSlide } from 'swiper/react';
import { Navigation, Pagination } from 'swiper/modules';
import 'swiper/css';
import 'swiper/css/navigation';
import 'swiper/css/pagination';

export const PLACEMENTS: Record<string, string> = {
  home_top: 'Home · Banner superior',
  home_entre_secciones: 'Home · Entre secciones',
  home_entre_secciones_2: 'Home · Entre secciones 2',
  ciudad_top: 'Ciudad · Banner superior',
  ciudades_top: 'Ciudades · Banner superior',
  perfil_top: 'Perfil · Banner superior',
  perfil_pre_footer: 'Perfil · Antes del pie',
  blog_top: 'Blog · Banner superior',
  blog_articulo: 'Blog · En el artículo',
  agencias_top: 'Agencias · Banner superior',
  agencia_aviso_top: 'Aviso de agencia · Banner superior',
  directorio_top: 'Directorio · Banner superior',
  directorio_aviso_top: 'Aviso de directorio · Banner superior',
  selector_ciudad: 'Entrada · Selector ciudad',
  footer: 'Footer',
};

/** Carriles disponibles por ubicación (el footer tiene 2 para vender 2 anunciantes) */
export const LANES: Record<string, number> = {
  home_top: 1,
  home_entre_secciones: 1,
  home_entre_secciones_2: 1,
  ciudad_top: 1,
  ciudades_top: 1,
  perfil_top: 1,
  perfil_pre_footer: 1,
  blog_top: 1,
  blog_articulo: 1,
  agencias_top: 1,
  agencia_aviso_top: 1,
  directorio_top: 1,
  directorio_aviso_top: 1,
  selector_ciudad: 1,
  footer: 2,
};

export const LANE_LABEL: Record<number, string> = {
  1: 'Carril 1 (arriba)',
  2: 'Carril 2 (abajo)',
};

type Mock = 'home_top' | 'home_mid' | 'ciudad' | 'perfil' | 'selector' | 'footer' | 'pre_footer' | 'blog';

interface PlacementMeta {
  key: string;
  group: string;
  short: string;
  desc: string;
  active: boolean;
  mock: Mock;
}

const META: PlacementMeta[] = [
  { key: 'home_top', group: 'Home', short: 'Banner superior', desc: 'Visible al entrar a la home', active: true, mock: 'home_top' },
  { key: 'home_entre_secciones', group: 'Home', short: 'Entre secciones', desc: 'En el medio de la home', active: true, mock: 'home_mid' },
  { key: 'home_entre_secciones_2', group: 'Home', short: 'Entre secciones 2', desc: 'Segundo espacio entre secciones de la home', active: true, mock: 'home_mid' },
  { key: 'ciudad_top', group: 'Ciudad', short: 'Banner superior', desc: 'Arriba en la página de la ciudad', active: true, mock: 'ciudad' },
  { key: 'ciudades_top', group: 'Ciudad', short: 'Listado de ciudades', desc: 'Arriba en el listado de ciudades', active: true, mock: 'ciudad' },
  { key: 'agencias_top', group: 'Agencias', short: 'Listado superior', desc: 'Arriba en el listado de agencias', active: true, mock: 'ciudad' },
  { key: 'agencia_aviso_top', group: 'Agencias', short: 'Aviso superior', desc: 'Arriba en el aviso de agencia', active: true, mock: 'perfil' },
  { key: 'directorio_top', group: 'Directorio', short: 'Listado superior', desc: 'Arriba en el directorio de negocios', active: true, mock: 'ciudad' },
  { key: 'directorio_aviso_top', group: 'Directorio', short: 'Aviso superior', desc: 'Arriba en la ficha del negocio', active: true, mock: 'perfil' },
  { key: 'blog_top', group: 'Blog', short: 'Listado superior', desc: 'Arriba en el listado del blog', active: true, mock: 'home_top' },
  { key: 'blog_articulo', group: 'Blog', short: 'En el artículo', desc: 'Dentro del artículo del blog', active: true, mock: 'blog' },
  { key: 'perfil_top', group: 'Perfil', short: 'Banner superior', desc: 'En el perfil de escort o agencia', active: true, mock: 'perfil' },
  { key: 'perfil_pre_footer', group: 'Perfil', short: 'Antes del pie', desc: 'Al final del perfil, antes del pie del sitio', active: true, mock: 'pre_footer' },
  { key: 'selector_ciudad', group: 'Entrada', short: 'Selector de ciudad', desc: 'Pantalla de entrada al sitio', active: true, mock: 'selector' },
  { key: 'footer', group: 'Footer', short: 'Pie del sitio', desc: '2 carriles independientes; los banners activos de cada carril rotan automáticamente', active: true, mock: 'footer' },
];

const GROUP_ORDER = ['Home', 'Ciudad', 'Agencias', 'Directorio', 'Blog', 'Perfil', 'Entrada', 'Footer', 'Sin espacio activo'];

const Gray = ({ className = '' }: { className?: string }) => (
  <div className={`rounded-sm bg-white/10 ${className}`} />
);

interface BannerBarProps {
  active: boolean;
  imagenUrl?: string;
  onClick?: () => void;
}

function BannerBar({ active, imagenUrl, onClick }: BannerBarProps) {
  const hasImg = active && !!imagenUrl;
  const cls = [
    'w-full h-3 rounded-sm border transition-colors',
    active ? 'border-blue-400 ring-1 ring-blue-400/70' : 'border-red-500/70',
    hasImg ? 'bg-cover bg-center' : 'bg-red-500/75',
  ].join(' ');
  const style = hasImg ? { backgroundImage: `url(${imagenUrl})` } : undefined;
  if (onClick) {
    return <button type="button" aria-label="Elegir este carril" style={style} onClick={onClick} className={cls} />;
  }
  return <div style={style} className={cls} />;
}

interface MockProps {
  variant: Mock;
  selected: boolean;
  lane: number;
  imagenUrl?: string;
  onLane?: (n: number) => void;
}

function Mock({ variant, selected, lane, imagenUrl, onLane }: MockProps) {
  const bar = (n?: number) => (
    <BannerBar
      active={selected && (n === undefined || n === lane)}
      imagenUrl={imagenUrl}
      onClick={n && onLane ? () => onLane(n) : undefined}
    />
  );

  let content: ReactNode = null;
  switch (variant) {
    case 'home_top':
      content = (
        <>
          <div className="flex items-center gap-1">
            <Gray className="h-2 w-6" />
            <Gray className="h-1.5 w-10 ml-auto" />
            <Gray className="h-1.5 w-8" />
          </div>
          {bar()}
          <Gray className="flex-1 w-full min-h-3" />
          <div className="flex gap-1">
            <Gray className="h-4 flex-1" />
            <Gray className="h-4 flex-1" />
            <Gray className="h-4 flex-1" />
          </div>
        </>
      );
      break;
    case 'home_mid':
      content = (
        <>
          <div className="flex items-center gap-1">
            <Gray className="h-2 w-6" />
            <Gray className="h-1.5 w-10 ml-auto" />
          </div>
          <Gray className="h-6 w-full" />
          {bar()}
          <Gray className="h-5 w-full" />
          <div className="flex gap-1">
            <Gray className="h-3 flex-1" />
            <Gray className="h-3 flex-1" />
          </div>
        </>
      );
      break;
    case 'ciudad':
      content = (
        <>
          <Gray className="h-2.5 w-1/2" />
          <Gray className="h-2 w-2/3" />
          {bar()}
          <div className="grid grid-cols-4 gap-1 flex-1 min-h-0">
            <Gray className="h-full" />
            <Gray className="h-full" />
            <Gray className="h-full" />
            <Gray className="h-full" />
          </div>
        </>
      );
      break;
    case 'perfil':
      content = (
        <div className="flex gap-1 flex-1 min-h-0">
          <div className="w-1/4 flex flex-col gap-1">
            <Gray className="aspect-square w-full" />
            <Gray className="h-1.5 w-full" />
            <Gray className="h-1.5 w-3/4" />
          </div>
          <div className="flex-1 flex flex-col gap-1">
            {bar()}
            <Gray className="h-1.5 w-full" />
            <Gray className="h-1.5 w-5/6" />
            <Gray className="h-1.5 w-4/6" />
          </div>
        </div>
      );
      break;
    case 'selector':
      content = (
        <>
          <Gray className="h-2 w-1/3 mx-auto" />
          <div className="mx-auto w-4/5 rounded border border-white/10 bg-white/5 p-1 flex flex-col gap-1">
            <Gray className="h-1.5 w-1/2 mx-auto" />
            <div className="flex gap-1 justify-center">
              <Gray className="h-2.5 w-10 rounded-full" />
              <Gray className="h-2.5 w-10 rounded-full" />
              <Gray className="h-2.5 w-10 rounded-full" />
            </div>
          </div>
          {bar()}
          <Gray className="h-1.5 w-1/2 mx-auto" />
        </>
      );
      break;
    case 'footer':
      content = (
        <>
          <div className="flex gap-1 flex-1 min-h-0">
            {[0, 1, 2].map((i) => (
              <div key={i} className="flex-1 flex flex-col gap-1">
                <Gray className="h-1.5 w-2/3" />
                <Gray className="h-1.5 w-full" />
                <Gray className="h-1.5 w-3/5" />
              </div>
            ))}
          </div>
          {bar(1)}
          {bar(2)}
        </>
      );
      break;
    case 'pre_footer':
      content = (
        <div className="flex gap-1 flex-1 min-h-0">
          <div className="w-1/4 flex flex-col gap-1">
            <Gray className="aspect-square w-full" />
            <Gray className="h-1.5 w-full" />
          </div>
          <div className="flex-1 flex flex-col gap-1">
            <Gray className="h-1.5 w-full" />
            <Gray className="h-1.5 w-5/6" />
            <Gray className="h-1.5 w-4/6" />
            <Gray className="h-1.5 w-full" />
          </div>
        </div>
      );
      break;
    case 'blog':
      content = (
        <>
          <Gray className="h-1.5 w-1/4" />
          <Gray className="h-2.5 w-2/3" />
          <Gray className="h-1.5 w-full" />
          <Gray className="h-1.5 w-11/12" />
          {bar()}
          <Gray className="h-1.5 w-full" />
          <Gray className="h-1.5 w-5/6" />
        </>
      );
      break;
  }

  return (
    <div className="aspect-[16/9] rounded-md border border-white/10 bg-black/30 p-1.5 flex flex-col gap-1 overflow-hidden">
      {content}
    </div>
  );
}

interface CardProps {
  meta: PlacementMeta;
  selected: boolean;
  lane: number;
  imagenUrl?: string;
  onSelect: () => void;
  onLane: (n: number) => void;
}

function Card({ meta, selected, lane, imagenUrl, onSelect, onLane }: CardProps) {
  const handleKey = (e: KeyboardEvent<HTMLDivElement>) => {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      onSelect();
    }
  };

  return (
    <div
      role="radio"
      aria-checked={selected}
      tabIndex={0}
      onClick={onSelect}
      onKeyDown={handleKey}
      className={`relative cursor-pointer rounded-xl border p-2.5 text-left transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-400 ${
        selected
          ? 'border-blue-500 bg-blue-500/10 ring-1 ring-blue-500/40'
          : 'border-[#2a2a3e] bg-[#252538] hover:border-blue-500/40'
      }`}
    >
      {selected && (
        <span className="absolute -top-2 -right-2 z-10 flex h-5 w-5 items-center justify-center rounded-full bg-blue-500 text-white shadow">
          <i className="fas fa-check text-[10px]"></i>
        </span>
      )}
      <span className="inline-block mb-1 px-1.5 py-0.5 rounded bg-white/5 text-[9px] font-medium text-gray-400 uppercase tracking-tighter">
        {meta.group}
      </span>
      <Mock variant={meta.mock} selected={selected} lane={lane} imagenUrl={imagenUrl} onLane={onLane} />
      <div className="mt-2 flex items-center gap-1.5 flex-wrap">
        <span className="text-xs font-semibold text-white">{meta.short}</span>
        {!meta.active && (
          <span className="rounded bg-white/10 px-1.5 py-0.5 text-[9px] uppercase tracking-wide text-gray-400">
            Sin espacio activo
          </span>
        )}
      </div>
      <p className="text-[11px] text-gray-500 leading-snug mt-0.5">{meta.desc}</p>
      {meta.key === 'footer' && (
        <div className="mt-1.5 flex gap-1">
          {[1, 2].map((n) => (
            <button
              key={n}
              type="button"
              onClick={(e) => {
                e.stopPropagation();
                onLane(n);
              }}
              className={`flex-1 rounded border px-1 py-1 text-[10px] transition-colors ${
                selected && lane === n
                  ? 'border-blue-400 bg-blue-500/20 text-blue-300'
                  : 'border-[#2a2a3e] bg-[#1a1a2e] text-gray-400 hover:border-blue-500/40'
              }`}
            >
              {LANE_LABEL[n]}
            </button>
          ))}
        </div>
      )}
    </div>
  );
}

interface PlacementPickerProps {
  value: string;
  lane: number;
  onChange: (placement: string, lane: number) => void;
  imagenUrl?: string;
}

export default function PlacementPicker({ value, lane, onChange, imagenUrl }: PlacementPickerProps) {
  const slides = [...META].sort(
    (a, b) => GROUP_ORDER.indexOf(a.group) - GROUP_ORDER.indexOf(b.group),
  );

  return (
    <div role="radiogroup" aria-label="Ubicación del banner" className="space-y-2">
      <p className="text-[10px] text-gray-600 mb-1 px-1 uppercase tracking-wider">
        Desliza para ver todas las ubicaciones
      </p>
      <Swiper
        modules={[Navigation, Pagination]}
        navigation
        pagination={{ clickable: true }}
        spaceBetween={12}
        slidesPerView="auto"
        autoHeight
        className="px-1 pb-8"
        style={{ '--swiper-navigation-size': '16px' }}
      >
        {slides.map((m) => (
          <SwiperSlide key={m.key} style={{ width: 224 }}>
            <Card
              meta={m}
              selected={value === m.key}
              lane={lane}
              imagenUrl={imagenUrl}
              onSelect={() => onChange(m.key, value === m.key ? lane : 1)}
              onLane={(n) => onChange(m.key, n)}
            />
          </SwiperSlide>
        ))}
      </Swiper>
    </div>
  );
}
