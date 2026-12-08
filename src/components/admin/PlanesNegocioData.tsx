import { useEffect, useState } from 'react';

import PlanesNegocioTable from './PlanesNegocioTable';
import StatCard from '../ui/StatCard';

interface Stats {
  total: number;
  activos: number;
  inactivos: number;
  destacados: number;
}

interface PlanNegocio {
  id: number;
  nombre: string;
  duracion_dias: number;
  max_fotos: number;
  max_videos: number;
  precio: number;
  destacada: number;
  activo: number;
  creado_en: string;
  total_anuncios: number;
}

const statConfig = [
  { key: 'total' as keyof Stats, icon: 'fa-layer-group', label: 'Total Planes', color: '#3b82f6' },
  { key: 'activos' as keyof Stats, icon: 'fa-check-circle', label: 'Activos', color: '#10b981' },
  { key: 'inactivos' as keyof Stats, icon: 'fa-times-circle', label: 'Inactivos', color: '#ef4444' },
  { key: 'destacados' as keyof Stats, icon: 'fa-star', label: 'Destacados', color: '#f59e0b' },
];

export default function PlanesNegocioData() {
  const [stats, setStats] = useState<Stats | null>(null);
  const [planes, setPlanes] = useState<PlanNegocio[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const fetchData = () => {
    setLoading(true);
    const token = localStorage.getItem('admin_token');

    fetch('/api/admin/directorio-planes.php', {
      headers: { 'Authorization': 'Bearer ' + token }
    })
      .then(async r => {
        const text = await r.text();
        try { return JSON.parse(text); } catch (e) { throw new Error('No es JSON'); }
      })
      .then(data => {
        if (data.success) {
          setStats(data.stats);
          setPlanes(data.planes);
        } else {
          setError(data.error || 'Error');
        }
      })
      .catch(err => setError('Error: ' + err.message))
      .finally(() => setLoading(false));
  };

  useEffect(() => { fetchData(); }, []);

  if (error) {
    return (
      <div className="bg-red-500/10 border border-red-500/20 rounded-xl p-6 text-red-400">
        <i className="fas fa-exclamation-circle mr-2"></i>{error}
      </div>
    );
  }

  return (
    <div>
      <h1 className="text-2xl md:text-3xl font-bold mb-2">Gestión de Planes de Negocio</h1>
      <p className="text-admin-muted mb-8">Administra planes de suscripción para negocios del directorio</p>

      <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
        {statConfig.map((stat) => (
          <StatCard key={stat.key} icon={stat.icon} value={stats?.[stat.key] ?? 0} label={stat.label} color={stat.color} loading={loading} />
        ))}
      </div>

      <PlanesNegocioTable planes={planes} loading={loading} onRefresh={fetchData} />
    </div>
  );
}
