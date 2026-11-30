"use client";
import { useState, useEffect } from 'react';
import { Skeleton } from '../ui/Skeleton';

interface AvisoStats {
  id: number;
  nombre_artistico: string;
  visitas_perfil: number;
  contactos_whatsapp: number;
  contactos_llamar: number;
  perfil_completo: number;
  estado: string;
  creado_en: string;
}

export default function AvisoEstadisticas({ avisoId }: { avisoId?: number }) {
  const [aviso, setAviso] = useState<AvisoStats | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    let id = avisoId;
    if (!id && typeof window !== 'undefined') {
      const m = window.location.pathname.match(/\/mi-agencia\/avisos\/estadisticas\/(\d+)/);
      if (m) id = Number(m[1]);
      else {
        const q = new URLSearchParams(window.location.search).get('id');
        if (q && /^\d+$/.test(q)) id = Number(q);
      }
    }
    if (!id) { setLoading(false); return; }

    const token = localStorage.getItem('agencia_token') || '';
    fetch(`/api/agencias/aviso-individual.php?id=${id}`, {
      headers: { 'Authorization': `Bearer ${token}` }
    })
      .then(r => r.json())
      .then(data => {
        if (data.success && data.aviso) {
          setAviso(data.aviso);
        } else {
          setError(data.error || 'Error al cargar');
        }
      })
      .catch(() => setError('Error de conexión'))
      .finally(() => setLoading(false));
  }, [avisoId]);

  if (loading) {
    return (
      <div className="space-y-4">
        <Skeleton height={32} width="60%" className="mb-4" />
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
          {Array.from({ length: 4 }).map((_, i) => (
            <div key={i} className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
              <Skeleton height={20} width="60%" className="mb-2" />
              <Skeleton height={32} width="40%" />
            </div>
          ))}
        </div>
      </div>
    );
  }

  if (error || !aviso) {
    return (
      <div className="bg-red-500/10 border border-red-500/30 rounded-2xl p-6 text-red-400">
        <i className="fas fa-exclamation-triangle mr-2"></i>
        {error || 'No se pudo cargar el aviso'}
      </div>
    );
  }

  const stats = [
    { label: 'Visitas al perfil', value: aviso.visitas_perfil ?? 0, icon: 'fa-eye', color: '#3b82f6' },
    { label: 'Contactos WhatsApp', value: aviso.contactos_whatsapp ?? 0, icon: 'fa-whatsapp', color: '#25D366' },
    { label: 'Contactos por llamada', value: aviso.contactos_llamar ?? 0, icon: 'fa-phone', color: '#ef4444' },
    { label: 'Perfil completo', value: (aviso.perfil_completo ?? 0) + '%', icon: 'fa-clipboard-check', color: '#f59e0b' },
  ];

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold text-white flex items-center gap-3">
          <i className="fas fa-chart-simple text-red-500"></i>
          Estadísticas del aviso
        </h1>
        <p className="text-gray-500 mt-1 text-sm">{aviso.nombre_artistico}</p>
      </div>

      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {stats.map((s, i) => (
          <div key={i} className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
            <div className="flex items-center gap-3 mb-2">
              <div className="w-10 h-10 rounded-xl flex items-center justify-center" style={{ background: s.color + '20' }}>
                <i className={`fas ${s.icon}`} style={{ color: s.color }}></i>
              </div>
              <span className="text-gray-400 text-xs uppercase tracking-wider">{s.label}</span>
            </div>
            <div className="text-2xl font-bold text-white">{s.value}</div>
          </div>
        ))}
      </div>

      <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
        <h2 className="text-sm font-bold text-amber-400 uppercase tracking-wider mb-3">Información del aviso</h2>
        <div className="grid grid-cols-2 gap-3 text-sm">
          <div>
            <span className="text-gray-400">Estado:</span>
            <span className="text-white ml-2">{aviso.estado}</span>
          </div>
          <div>
            <span className="text-gray-400">Creado:</span>
            <span className="text-white ml-2">{aviso.creado_en ? new Date(aviso.creado_en.replace(' ', 'T')).toLocaleDateString('es-CL') : '-'}</span>
          </div>
        </div>
      </div>
    </div>
  );
}
