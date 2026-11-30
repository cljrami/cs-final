"use client";
import { useState, useEffect } from 'react';
import { Skeleton } from '../ui/Skeleton';

interface AvisoData {
  id: number;
  nombre_artistico: string;
  edad: number | null;
  ciudad: string | null;
  whatsapp: string | null;
  telefono: string | null;
  precio: number | string;
  estado: string;
  foto_principal: string | null;
  perfil_completo: number;
}

export default function AvisoDatos({ avisoId }: { avisoId?: number }) {
  const [aviso, setAviso] = useState<AvisoData | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    let id = avisoId;
    if (!id && typeof window !== 'undefined') {
      const m = window.location.pathname.match(/\/mi-agencia\/avisos\/datos\/(\d+)/);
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
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5 space-y-3">
          {Array.from({ length: 6 }).map((_, i) => <Skeleton key={i} height={16} width="80%" />)}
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

  const formatPrecio = (p: number | string) => {
    const n = Number(p);
    if (!Number.isFinite(n) || n <= 0) return '-';
    return '$' + n.toLocaleString('es-CL');
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold text-white flex items-center gap-3">
          <i className="fas fa-id-card text-red-500"></i>
          Mis Datos del aviso
        </h1>
        <p className="text-gray-500 mt-1 text-sm">{aviso.nombre_artistico}</p>
      </div>

      <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-5">
        <h2 className="text-sm font-bold text-amber-400 uppercase tracking-wider mb-4">Información del aviso</h2>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
          <div>
            <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Nombre artístico</span>
            <span className="text-white">{aviso.nombre_artistico || '-'}</span>
          </div>
          <div>
            <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Edad</span>
            <span className="text-white">{aviso.edad ? aviso.edad + ' años' : '-'}</span>
          </div>
          <div>
            <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Ciudad</span>
            <span className="text-white">{aviso.ciudad || '-'}</span>
          </div>
          <div>
            <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">WhatsApp</span>
            <span className="text-white">{aviso.whatsapp || '-'}</span>
          </div>
          <div>
            <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Teléfono</span>
            <span className="text-white">{aviso.telefono || '-'}</span>
          </div>
          <div>
            <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Tarifa</span>
            <span className="text-white">{formatPrecio(aviso.precio)}</span>
          </div>
          <div>
            <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Estado</span>
            <span className="text-white">{aviso.estado}</span>
          </div>
          <div>
            <span className="text-gray-400 block text-xs uppercase tracking-wider mb-1">Perfil completo</span>
            <span className="text-white">{aviso.perfil_completo ?? 0}%</span>
          </div>
        </div>
      </div>

      <div className="flex gap-3">
        <a
          href={`/mi-agencia/avisos/editar/${aviso.id}`}
          className="px-5 py-2.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-sm font-medium transition-colors"
        >
          <i className="fas fa-edit mr-2"></i> Editar datos
        </a>
      </div>
    </div>
  );
}
