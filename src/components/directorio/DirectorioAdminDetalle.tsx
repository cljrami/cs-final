import { useState, useEffect } from 'react';

export default function DirectorioAdminDetalle() {
  const [anuncio, setAnuncio] = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    const slug = typeof window !== 'undefined'
      ? (new URLSearchParams(window.location.search).get('slug') || window.location.pathname.split('/').filter(Boolean).pop() || '')
      : '';
    if (!slug) { setError('Slug no especificado'); setLoading(false); return; }
    fetch('/api/admin/directorio-detalle.php?slug=' + encodeURIComponent(slug), {
      headers: { 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') }
    })
      .then((r) => r.json())
      .then((data) => {
        if (data.success) setAnuncio(data.anuncio);
        else setError(data.error || 'Error al cargar anuncio');
      })
      .catch(() => setError('Error de conexión'))
      .finally(() => setLoading(false));
  }, []);

  if (loading) return (
    <div className="flex items-center justify-center min-h-screen py-12">
      <div className="flex flex-col items-center gap-3">
        <i className="fas fa-circle-notch fa-spin text-3xl text-red-500" />
        <p className="text-gray-400 text-sm">Cargando anuncio...</p>
      </div>
    </div>
  );
  if (error) return (
    <div className="max-w-4xl mx-auto px-4 py-12 text-center text-red-400">
      <p>{error}</p>
      <button onClick={() => window.history.back()} className="mt-4 text-sm text-red-400 hover:underline">Volver atrás</button>
    </div>
  );
  if (!anuncio) return (
    <div className="max-w-4xl mx-auto px-4 py-12 text-center text-gray-400">
      <p>Anuncio no encontrado</p>
      <button onClick={() => window.history.back()} className="mt-4 text-sm text-red-400 hover:underline">Volver atrás</button>
    </div>
  );

  return (
    <div className="max-w-6xl mx-auto px-4 py-8">
      <div className="flex items-center justify-between mb-8">
        <div>
          <a href="/admin/directorio" className="text-sm text-gray-400 hover:text-white">← Volver al listado</a>
          <h1 className="text-2xl font-bold text-white mt-2">{anuncio.nombre_negocio}</h1>
          <p className="text-gray-400 text-sm">/{anuncio.slug}</p>
        </div>
        <a href={'/admin/directorio/editar?slug=' + encodeURIComponent(anuncio.slug)} className="px-4 py-2 rounded-lg bg-red-600 hover:bg-red-500 text-white text-sm font-medium">Editar</a>
      </div>
      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-6 space-y-4">
          <h2 className="text-white font-semibold text-sm uppercase tracking-wider mb-2">Datos del negocio</h2>
          <p className="text-sm text-gray-300"><span className="text-gray-500">Categoría:</span> <span className="text-white">{anuncio.categoria || '-'}</span></p>
          <p className="text-sm text-gray-300"><span className="text-gray-500">Ciudad:</span> <span className="text-white">{anuncio.ciudad || '-'}</span></p>
          <p className="text-sm text-gray-300"><span className="text-gray-500">Estado:</span> <span className={'text-white font-medium ' + (anuncio.estado === 'aprobado' ? 'text-green-400' : anuncio.estado === 'pendiente' ? 'text-yellow-400' : 'text-red-400')}>{anuncio.estado}</span></p>
          <p className="text-sm text-gray-300"><span className="text-gray-500">Plan:</span> <span className="text-white">{anuncio.plan?.nombre || '-'}</span></p>
          <p className="text-sm text-gray-300"><span className="text-gray-500">Expira:</span> <span className="text-white">{anuncio.fecha_expiracion || '-'}</span></p>
          <p className="text-sm text-gray-300"><span className="text-gray-500">Creado:</span> <span className="text-white">{anuncio.creado_en || '-'}</span></p>
        </div>
        <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-6 space-y-4">
          <h2 className="text-white font-semibold text-sm uppercase tracking-wider mb-2">Contacto</h2>
          <p className="text-sm text-gray-300"><span className="text-gray-500">Teléfono:</span> <span className="text-white">{anuncio.telefono || '-'}</span></p>
          <p className="text-sm text-gray-300"><span className="text-gray-500">WhatsApp:</span> <span className="text-white">{anuncio.whatsapp || '-'}</span></p>
          <p className="text-sm text-gray-300"><span className="text-gray-500">Web:</span> <span className="text-white">{anuncio.web || '-'}</span></p>
          <p className="text-sm text-gray-300"><span className="text-gray-500">Instagram:</span> <span className="text-white">{anuncio.instagram || '-'}</span></p>
          <p className="text-sm text-gray-300"><span className="text-gray-500">Email:</span> <span className="text-white">{anuncio.usuario_email || '-'}</span></p>
        </div>
        <div className="md:col-span-2 bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-6">
          <h2 className="text-white font-semibold text-sm uppercase tracking-wider mb-3">Foto / logo</h2>
          {anuncio.logo_url ? (
            <img src={anuncio.logo_url} alt={anuncio.nombre_negocio} className="max-w-md max-h-64 object-contain rounded-xl border border-[#2a2a3e] shadow-lg" />
          ) : (
            <p className="text-gray-500 text-sm">Sin foto</p>
          )}
        </div>
      </div>
      <div className="mt-6 bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-6">
        <h2 className="text-white font-semibold text-sm uppercase tracking-wider mb-3">Descripción</h2>
        <p className="text-sm text-gray-300 whitespace-pre-wrap">{anuncio.descripcion || '-'}</p>
      </div>
      {anuncio.motivo_rechazo && (
        <div className="mt-6 bg-red-500/10 border border-red-500/30 rounded-xl p-6">
          <h2 className="text-red-300 font-semibold text-sm uppercase tracking-wider mb-3">Motivo de rechazo</h2>
          <p className="text-sm text-red-200 whitespace-pre-wrap">{anuncio.motivo_rechazo}</p>
        </div>
      )}
    </div>
  );
}