import { useState, useEffect } from 'react';
import SearchAutocomplete from '../../components/ui/SearchAutocomplete';

export default function DirectorioAdminEditar() {
  const [anuncio, setAnuncio] = useState<any>(null);
  const [form, setForm] = useState({
    nombre_negocio: '',
    categoria: '',
    ciudad_id: '',
    descripcion: '',
    telefono: '',
    whatsapp: '',
    web: '',
    instagram: '',
    logo_url: '',
    estado: '',
  });
  const [categorias, setCategorias] = useState<{ id: number; nombre: string; slug: string }[]>([]);
  const [ciudades, setCiudades] = useState<{ id: number; nombre: string }[]>([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const getSlug = () => {
    if (typeof window === 'undefined') return '';
    const params = new URLSearchParams(window.location.search);
    return params.get('slug') || window.location.pathname.split('/').filter(Boolean).slice(-2, -1)[0] || window.location.pathname.split('/').filter(Boolean).pop() || '';
  };

  useEffect(() => {
    const slug = getSlug();
    if (!slug) { setError('Slug no especificado'); setLoading(false); return; }
    fetch('/api/admin/directorio-detalle.php?slug=' + encodeURIComponent(slug), { headers: { 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') } })
      .then((r) => r.json())
      .then((data) => {
        if (data.success) {
          const a = data.anuncio;
          setAnuncio(a);
          setForm({
            nombre_negocio: a.nombre_negocio || '',
            categoria: a.categoria || '',
            ciudad_id: String(a.ciudad_id || ''),
            descripcion: a.descripcion || '',
            telefono: a.telefono || '',
            whatsapp: a.whatsapp || '',
            web: a.web || '',
            instagram: a.instagram || '',
            logo_url: a.logo_url || '',
            estado: a.estado || 'pendiente',
          });
        } else {
          setError(data.error || 'Error al cargar anuncio');
        }
      })
      .catch(() => setError('Error de conexión'))
      .finally(() => setLoading(false));
  }, []);

  useEffect(() => {
    fetch('/api/directorio/categorias.php').then((r) => r.json()).then((d) => { if (d.success) setCategorias(d.categorias); });
    fetch('/api/directorio/ciudades.php').then((r) => r.json()).then((d) => { if (d.success) setCiudades(d.ciudades || d.data || []); });
  }, []);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!anuncio?.id) return;
    setSaving(true); setMessage(null); setError(null);
    try {
      const res = await fetch('/api/admin/directorio-editar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') },
        body: JSON.stringify({ id: anuncio.id, ...form, ciudad_id: form.ciudad_id ? Number(form.ciudad_id) : null }),
      });
      const data = await res.json();
      if (data.success) { setMessage('Anuncio actualizado correctamente.'); cargarDatos(); }
      else setError(data.error || 'Error al guardar');
    } catch { setError('Error de conexión'); }
    finally { setSaving(false); }
  };

  const cargarDatos = () => {
    const slug = getSlug();
    fetch('/api/admin/directorio-detalle.php?slug=' + encodeURIComponent(slug), { headers: { 'Authorization': 'Bearer ' + (localStorage.getItem('admin_token') || '') } })
      .then((r) => r.json())
      .then((data) => { if (data.success) setAnuncio(data.anuncio); });
  };

  if (loading) return (
    <div className="flex items-center justify-center min-h-screen py-12">
      <div className="flex flex-col items-center gap-3">
        <i className="fas fa-circle-notch fa-spin text-3xl text-red-500" />
        <p className="text-gray-400 text-sm">Cargando...</p>
      </div>
    </div>
  );
  if (error && !anuncio) return (
    <div className="max-w-4xl mx-auto px-4 py-12 text-center text-red-400">
      <p>{error}</p>
      <button onClick={() => window.history.back()} className="mt-4 text-sm text-red-400 hover:underline">Volver</button>
    </div>
  );

  return (
    <div className="max-w-4xl mx-auto px-4 py-8">
      <div className="flex items-center justify-between mb-8">
        <div>
          <a href="/admin/directorio" className="text-sm text-gray-400 hover:text-white">← Volver al listado</a>
          <h1 className="text-2xl font-bold text-white mt-2">Editar anuncio</h1>
        </div>
      </div>
      {message && <div className="mb-4 p-3 rounded-lg bg-green-500/10 border border-green-500/30 text-green-400 text-sm">{message}</div>}
      {error && <div className="mb-4 p-3 rounded-lg bg-red-500/10 border border-red-500/30 text-red-400 text-sm">{error}</div>}
      <form onSubmit={handleSubmit} className="space-y-5 bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-6">
        <div>
          <label className="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Nombre del negocio</label>
          <input className="w-full bg-[#0a0a0a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-red-500" value={form.nombre_negocio} onChange={e=>setForm({...form,nombre_negocio:e.target.value})} required />
        </div>
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label className="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Categoría</label>
            <SearchAutocomplete
              label="Categoría"
              icon="fa-tag"
              options={categorias.map(c => ({ id: c.id, nombre: c.nombre }))}
              value={form.categoria}
              onChange={(nombre) => setForm({ ...form, categoria: nombre })}
            />
          </div>
          <div>
            <label className="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Ciudad</label>
            <SearchAutocomplete
              label="Ciudad"
              icon="fa-map-marker-alt"
              options={ciudades.map(c => ({ id: c.id, nombre: c.nombre }))}
              value={form.ciudad_id || ''}
              onChange={(nombre) => setForm({ ...form, ciudad_id: nombre })}
              onSelect={(opt) => setForm({ ...form, ciudad_id: String(opt.id) })}
            />
          </div>
        </div>
        <div>
          <label className="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Descripción</label>
          <textarea className="w-full bg-[#0a0a0a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-red-500 min-h-[120px]" value={form.descripcion} onChange={e=>setForm({...form,descripcion:e.target.value})} />
        </div>
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label className="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Teléfono</label>
            <input className="w-full bg-[#0a0a0a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-red-500" value={form.telefono} onChange={e=>setForm({...form,telefono:e.target.value})} />
          </div>
          <div>
            <label className="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">WhatsApp</label>
            <input className="w-full bg-[#0a0a0a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-red-500" value={form.whatsapp} onChange={e=>setForm({...form,whatsapp:e.target.value})} />
          </div>
          <div>
            <label className="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Web</label>
            <input className="w-full bg-[#0a0a0a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-red-500" value={form.web} onChange={e=>setForm({...form,web:e.target.value})} />
          </div>
          <div>
            <label className="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Instagram</label>
            <input className="w-full bg-[#0a0a0a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-red-500" value={form.instagram} onChange={e=>setForm({...form,instagram:e.target.value})} />
          </div>
        </div>
        <div>
          <label className="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Logo URL</label>
          <input className="w-full bg-[#0a0a0a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-red-500" value={form.logo_url} onChange={e=>setForm({...form,logo_url:e.target.value})} />
        </div>
        <div>
          <label className="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Estado</label>
          <select className="w-full bg-[#0a0a0a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-red-500" value={form.estado} onChange={e=>setForm({...form,estado:e.target.value})}>
            <option value="pendiente">Pendiente</option>
            <option value="aprobado">Aprobado</option>
            <option value="rechazado">Rechazado</option>
            <option value="suspendido">Suspendido</option>
          </select>
        </div>
        <button disabled={saving} className="px-6 py-2.5 rounded-lg bg-red-600 hover:bg-red-500 text-white font-medium disabled:opacity-50 transition-colors">{saving ? 'Guardando...' : 'Guardar cambios'}</button>
      </form>
    </div>
  );
}