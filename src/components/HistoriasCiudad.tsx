import { useState, useEffect } from 'react';
import StoryViewer from './escort/StoryViewer';

interface HistoriaItem {
  tipo: 'foto' | 'video';
  url: string;
}

interface HistoriaEscort {
  escort_id: number;
  nombre: string;
  foto_portada: string | null;
  foto_principal: string | null;
  vip: number;
  verificado: number;
  destacado: number;
  sticky: number;
  historias: HistoriaItem[];
  verificado_vigente?: number;
  vip_vigente?: number;
  destacado_vigente?: number;
  sticky_vigente?: number;
  activa_vigente?: number;
  plan_vencido?: boolean;
  tipo?: 'escort';
}

interface HistoriaAgencia {
  agencia_id: number;
  aviso_id: number;
  nombre: string;
  nombre_artistico: string | null;
  foto_portada: string | null;
  foto_principal: string | null;
  ciudad: string | null;
  historias: HistoriaItem[];
  tipo?: 'agencia';
}

interface StoryForViewer {
  id: number;
  url: string;
  tipo: 'imagen' | 'video';
  expiraEn: string;
  vistas: number;
}

interface ApiResponse {
  success: boolean;
  data: any[];
}

export default function HistoriasCiudad({ ciudad }: { ciudad?: string }) {
  const [escorts, setEscorts] = useState<HistoriaEscort[]>([]);
  const [agencias, setAgencias] = useState<HistoriaAgencia[]>([]);
  const [loading, setLoading] = useState(true);
  const [showViewer, setShowViewer] = useState(false);
  const [viewerStories, setViewerStories] = useState<StoryForViewer[]>([]);
  const [viewerNombre, setViewerNombre] = useState('');

  useEffect(() => {
    const params = new URLSearchParams();
    if (ciudad) params.set('ciudad', ciudad);

    Promise.all([
      fetch(`/api/escorts/historias.php?${params.toString()}`)
        .then(r => r.json())
        .then((d: ApiResponse) => {
          if (d.success && d.data?.length) setEscorts(d.data);
        })
        .catch(() => {}),

      fetch(`/api/agencias/historias.php?${params.toString()}`)
        .then(r => r.json())
        .then((d: ApiResponse) => {
          if (d.success && d.data?.length) setAgencias(d.data.map((a: any) => ({ ...a, tipo: 'agencia' })));
        })
        .catch(() => {}),
    ]).finally(() => setLoading(false));
  }, [ciudad]);

  if (loading || (escorts.length === 0 && agencias.length === 0)) return null;

  const abrir = (tipo: 'escort' | 'agencia', idx: number) => {
    if (tipo === 'escort') {
      const esc = escorts[idx];
      if (!esc || !esc.historias?.length) return;
      const stories: StoryForViewer[] = esc.historias.map((h, i) => ({
        id: i,
        url: h.url,
        tipo: (h.tipo === 'imagen' || h.tipo === 'foto') ? 'imagen' : 'video',
        expiraEn: '',
        vistas: 0,
      }));
      setViewerStories(stories);
      setViewerNombre(esc.nombre);
    } else {
      const ag = agencias[idx];
      if (!ag || !ag.historias?.length) return;
      const stories: StoryForViewer[] = ag.historias.map((h, i) => ({
        id: i,
        url: h.url,
        tipo: (h.tipo === 'imagen' || h.tipo === 'foto') ? 'imagen' : 'video',
        expiraEn: '',
        vistas: 0,
      }));
      setViewerStories(stories);
      setViewerNombre(ag.nombre || ag.nombre_artistico || 'Agencia');
    }
    setShowViewer(true);
    document.body.style.overflow = 'hidden';
  };

  const cerrar = () => {
    setShowViewer(false);
    document.body.style.overflow = '';
  };

  return (
    <>
      {/* Historias row */}
      <section className="pt-4 pb-2">
        <div className="flex gap-3 overflow-x-auto pb-2 scrollbar-thin">
          {escorts.map((esc, idx) => {
            const avatar = esc.foto_portada || esc.foto_principal;
            return (
              <button
                key={`esc-${esc.escort_id}`}
                onClick={() => abrir('escort', idx)}
                className="flex flex-col items-center gap-1.5 shrink-0 w-24 focus:outline-none"
              >
                <span className="w-20 h-20 rounded-full p-[2.5px] bg-gradient-to-tr from-red-500 via-pink-500 to-yellow-500">
                  <span className="block w-full h-full rounded-full overflow-hidden bg-surface border-2 border-page">
                    {avatar ? (
                      <img src={avatar} alt={esc.nombre} className="w-full h-full object-cover" loading="lazy" onError={(e) => { (e.target as HTMLImageElement).style.display = 'none'; }} />
                    ) : (
                      <div className="w-full h-full flex items-center justify-center">
                        <i className="fas fa-user text-muted text-xl"></i>
                      </div>
                    )}
                  </span>
                </span>
                <span className="text-muted text-xs truncate w-full text-center">{esc.nombre}</span>
              </button>
            );
          })}
          {agencias.map((ag, idx) => {
            const avatar = ag.foto_portada || ag.foto_principal;
            return (
              <button
                key={`ag-${ag.agencia_id}`}
                onClick={() => abrir('agencia', idx)}
                className="flex flex-col items-center gap-1.5 shrink-0 w-24 focus:outline-none"
              >
                <span className="w-20 h-20 rounded-full p-[2.5px] bg-gradient-to-tr from-blue-500 via-purple-500 to-pink-500">
                  <span className="block w-full h-full rounded-full overflow-hidden bg-surface border-2 border-page">
                    {avatar ? (
                      <img src={avatar} alt={ag.nombre || ag.nombre_artistico} className="w-full h-full object-cover" loading="lazy" onError={(e) => { (e.target as HTMLImageElement).style.display = 'none'; }} />
                    ) : (
                      <div className="w-full h-full flex items-center justify-center">
                        <i className="fas fa-building text-muted text-xl"></i>
                      </div>
                    )}
                  </span>
                </span>
                <span className="text-muted text-xs truncate w-full text-center">{ag.nombre || ag.nombre_artistico}</span>
              </button>
            );
          })}
        </div>
      </section>

      {/* Story Viewer (Instagram style) */}
      {showViewer && viewerStories.length > 0 && (
        <StoryViewer
          stories={viewerStories}
          startIndex={0}
          nombre={viewerNombre}
          onClose={cerrar}
        />
      )}
    </>
  );
}
