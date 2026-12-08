import { useCallback, useEffect, useState } from 'react';
import { getNegocioToken, clearNegocioSession } from '../../lib/negocioAuth';
import ImageDropzone from '../../components/ui/ImageDropzone';
import SearchAutocomplete from '../../components/ui/SearchAutocomplete';

export default function DirectorioRegistroAnuncio() {
  const [editMode, setEditMode] = useState(false);
  const [anuncioId, setAnuncioId] = useState<number | null>(null);
  const [initialLoading, setInitialLoading] = useState(true);
  const [form, setForm] = useState({
    nombre_negocio: '',
    categoria: '',
    ciudad_id: '',
    descripcion: '',
    telefono: '',
    whatsapp: '',
    web: '',
    instagram: '',
    facebook: '',
    tiktok: '',
    x_twitter: '',
    logo_url: '',
    direccion: '',
  });
  const [loading, setLoading] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [generalError, setGeneralError] = useState('');
  const [categorias, setCategorias] = useState<{ id: number; nombre: string; slug: string }[]>([]);
  const [ciudades, setCiudades] = useState<{ id: number; nombre: string }[]>([]);
  const [ciudadName, setCiudadName] = useState('');
  const [uploadingLogo, setUploadingLogo] = useState(false);
  const [bloqueado, setBloqueado] = useState(false);
  const [bloqueoMensaje, setBloqueoMensaje] = useState('');

  const categoriaDisplayName = categorias.find(c => c.slug === form.categoria)?.nombre || '';

  const esUrlImagenValida = (u: string) =>
    !u ||
    /^https?:\/\//i.test(u) ||
    /^\/uploads\/[\w./-]+\.(jpe?g|png|gif|webp)$/i.test(u);

  const subirLogo = useCallback(
    (file: File, onProgress: (pct: number) => void): Promise<string> =>
      new Promise((resolve, reject) => {
        const datos = new FormData();
        datos.append('logo', file);
        const xhr = new XMLHttpRequest();
        xhr.open('POST', '/api/negocio/subir-logo.php');
        xhr.setRequestHeader('Authorization', `Bearer ${getNegocioToken()}`);
        xhr.upload.onprogress = (evento) => {
          if (evento.lengthComputable) {
            onProgress(Math.round((evento.loaded / evento.total) * 100));
          }
        };
        xhr.onload = () => {
          if (xhr.status === 401) {
            clearNegocioSession();
            window.location.replace('/negocio/login');
            reject('Sesión expirada');
            return;
          }
          try {
            const data = JSON.parse(xhr.responseText);
            if (data.success && data.url) {
              resolve(data.url);
            } else {
              reject(data.error || 'No se pudo subir la imagen');
            }
          } catch {
            reject('Respuesta inválida del servidor');
          }
        };
        xhr.onerror = () => reject('Error de conexión');
        xhr.send(datos);
      }),
    []
  );

  const onCiudadChange = (v: string) => {
    setCiudadName(v);
    if (!v) setForm((prev) => ({ ...prev, ciudad_id: '' }));
    setErrors((prev) => ({ ...prev, ciudad_id: '' }));
    setGeneralError('');
  };

  const onCiudadSelect = (opt: { id: number; nombre: string }) => {
    setCiudadName(opt.nombre || '');
    setForm((prev) => ({ ...prev, ciudad_id: opt.id ? String(opt.id) : '' }));
    setErrors((prev) => ({ ...prev, ciudad_id: '' }));
    setGeneralError('');
  };

  useEffect(() => {
    (async () => {
      const params = new URLSearchParams(window.location.search);
      const editar = params.get('editar') === '1';
      setEditMode(editar);

      try {
        const [catRes, cityRes, planRes] = await Promise.all([
          fetch('/api/directorio/categorias.php'),
          fetch('/api/directorio/ciudades.php'),
          fetch('/api/directorio/mi-plan.php', {
            headers: { Authorization: `Bearer ${getNegocioToken()}` },
          }),
        ]);
        const catData = await catRes.json();
        const cityData = await cityRes.json();
        const planData = await planRes.json();

        if (catData.success) setCategorias(catData.categorias);
        if (cityData.success) setCiudades(cityData.ciudades);

        // Gating: solo puede crear/editar anuncio si su plan está aprobado
        if (planData.success) {
          const puede = planData.puede_gestionar_anuncio === true;
          setBloqueado(!puede);
          setBloqueoMensaje(puede
            ? ''
            : planData.plan_estado_pago === 'rechazado'
              ? 'Tu plan fue rechazado. Selecciona un plan nuevo y vuelve a subir el comprobante en Mi Plan.'
              : planData.plan_estado_pago === 'pendiente_comprobante' || planData.plan_estado_pago === 'comprobante_subido'
                ? 'Tu plan está pendiente de aprobación del administrador. Espera a que sea aprobado para crear tu anuncio.'
                : 'Primero selecciona tu plan en Mi Plan y espera a que sea aprobado.');
        } else {
          setBloqueado(true);
          setBloqueoMensaje('Primero selecciona tu plan en Mi Plan y espera a que sea aprobado.');
        }

        if (editar) {
          const res = await fetch('/api/directorio/anuncio-mio.php', {
            headers: { Authorization: `Bearer ${getNegocioToken()}` },
          });
          const data = await res.json();
          if (data.success && data.anuncio) {
            const a = data.anuncio;
            setAnuncioId(a.id);
            setForm({
              nombre_negocio: a.nombre_negocio || '',
              categoria: a.categoria || '',
              ciudad_id: a.ciudad_id ? String(a.ciudad_id) : '',
              descripcion: a.descripcion || '',
              telefono: a.telefono || '',
              whatsapp: a.whatsapp || '',
              web: a.web || '',
              instagram: a.instagram || '',
              facebook: a.facebook || '',
              tiktok: a.tiktok || '',
              x_twitter: a.x_twitter || '',
              logo_url: a.logo_url || '',
              direccion: a.direccion || '',
            });
            if (a.ciudad_id && !ciudades.some((c) => String(c.id) === String(a.ciudad_id))) {
              setCiudades((prev) => [...prev, { id: Number(a.ciudad_id), nombre: a.ciudad || '' }]);
              setCiudadName(a.ciudad || '');
            } else {
              const c = ciudades.find((city) => String(city.id) === String(a.ciudad_id));
              setCiudadName(c ? c.nombre : '');
            }
          } else {
            window.location.replace('/directorio/panel');
            return;
          }
        }
      } catch {
        setGeneralError('No pudimos cargar tus datos. Recarga la página.');
      } finally {
        setInitialLoading(false);
      }
    })();
  }, []);

  useEffect(() => {
    if (!editMode) {
      setCiudadName('');
      return;
    }
    const c = ciudades.find((city) => String(city.id) === String(form.ciudad_id));
    setCiudadName(c ? c.nombre : '');
  }, [ciudades, form.ciudad_id, editMode]);

  const handleChange = (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => {
    setForm({ ...form, [e.target.name]: e.target.value });
    setErrors({ ...errors, [e.target.name]: '' });
    setGeneralError('');
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setGeneralError('');

    const errs: Record<string, string> = {};
    if (form.nombre_negocio.trim().length < 3) errs.nombre_negocio = 'El nombre debe tener al menos 3 caracteres';
    if (!form.categoria) errs.categoria = 'Selecciona una categoría';
    if (!form.ciudad_id) errs.ciudad_id = 'Selecciona una ciudad';
    if (form.descripcion.trim().length < 10) errs.descripcion = 'La descripción debe tener al menos 10 caracteres';
    if (form.telefono && !/^\+?\d{7,20}$/.test(form.telefono.replace(/[\s\-()]/g, ''))) errs.telefono = 'Teléfono inválido';
    if (form.whatsapp && !/^\+?\d{7,20}$/.test(form.whatsapp.replace(/[\s\-()]/g, ''))) errs.whatsapp = 'WhatsApp inválido';
    if (form.web && !/^https?:\/\//.test(form.web)) errs.web = 'URL inválida';
    if (form.instagram && !/^[a-zA-Z0-9_.]{1,30}$/.test(form.instagram.replace(/^@/, ''))) errs.instagram = 'Usuario de Instagram inválido';
    if (form.logo_url && !esUrlImagenValida(form.logo_url)) errs.logo_url = 'URL de imagen inválida';

    setErrors(errs);
    if (Object.keys(errs).length) return;

    setLoading(true);
    try {
      const isEdit = editMode && anuncioId !== null;
      const res = await fetch(
        isEdit ? '/api/directorio/anuncio-actualizar.php' : '/api/directorio/anuncio-crear.php',
        {
          method: isEdit ? 'PUT' : 'POST',
          headers: {
            Authorization: `Bearer ${getNegocioToken()}`,
            'Content-Type': 'application/json',
          },
          body: JSON.stringify({
            ...form,
            ...(isEdit ? { id: anuncioId } : {}),
            ciudad_id: form.ciudad_id ? Number(form.ciudad_id) : null,
          }),
        }
      );
      const data = await res.json();
      if (data.success) {
        window.location.href = `/directorio/panel?${isEdit ? 'actualizado' : 'creado'}=1`;
      } else {
        const detalle = Array.isArray(data.errores) ? data.errores.join(' ') : '';
        setErrors(data.fieldErrors || {});
        setGeneralError(detalle || data.error || 'Error al guardar el anuncio');
      }
    } catch {
      setGeneralError('Error de conexión');
    } finally {
      setLoading(false);
    }
  };

  if (initialLoading) {
    return (
      <div className="flex items-center justify-center min-h-[50vh]">
        <div className="flex flex-col items-center gap-3">
          <i className="fas fa-circle-notch fa-spin text-3xl text-red-500" />
          <p className="text-gray-400 text-sm">Cargando...</p>
        </div>
      </div>
    );
  }

  // Bloqueado: no tiene plan aprobado
  if (bloqueado) {
    return (
      <div className="max-w-2xl mx-auto py-12 text-center">
        <div className="w-16 h-16 mx-auto mb-4 rounded-2xl bg-red-500/10 flex items-center justify-center">
          <i className="fas fa-lock text-red-400 text-2xl" />
        </div>
        <h2 className="text-xl font-bold text-white mb-2">Plan no aprobado aún</h2>
        <p className="text-gray-400 text-sm max-w-md mx-auto mb-6">
          {bloqueoMensaje}
        </p>
        <a href="/directorio/mi-plan" className="inline-flex items-center justify-center gap-2 bg-gradient-to-r from-red-500 to-red-600 text-white px-6 py-3 rounded-xl font-bold hover:opacity-90 transition-all">
          <i className="fas fa-credit-card" />
          Ir a Mi Plan
        </a>
      </div>
    );
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-6">
      {generalError && (
        <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-lg text-sm">
          {generalError}
        </div>
      )}
      <div className="rounded-2xl bg-negocio-card border border-negocio-border p-5 md:p-6 space-y-6">
        <div className="grid md:grid-cols-2 gap-6">
          <div>
            <label className="block text-gray-400 text-sm mb-1.5">Nombre del negocio *</label>
            <input
              name="nombre_negocio"
              value={form.nombre_negocio}
              onChange={handleChange}
              placeholder="Nombre del negocio"
              className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
            />
            {errors.nombre_negocio && <p className="text-red-400 text-xs mt-1">{errors.nombre_negocio}</p>}
          </div>
          <div>
            <SearchAutocomplete
              label="Categoría"
              icon="fa-tag"
              options={categorias.map(c => ({ id: c.id, nombre: c.nombre, slug: c.slug }))}
              value={categoriaDisplayName}
              onChange={(nombre) => {
                const opt = categorias.find(c => c.nombre === nombre);
                setForm({ ...form, categoria: opt?.slug || '' });
              }}
              onSelect={(opt) => setForm({ ...form, categoria: opt.slug || '' })}
              error={errors.categoria}
            />
            {errors.categoria && <p className="text-red-400 text-xs mt-1">{errors.categoria}</p>}
          </div>
          <div className="md:col-span-2">
            <SearchAutocomplete
              label="Ciudad"
              icon="fa-map-marker-alt"
              itemIcon="fa-city"
              placeholder="Selecciona ciudad"
              options={ciudades}
              value={ciudadName}
              onChange={onCiudadChange}
              onSelect={onCiudadSelect}
              error={errors.ciudad_id}
            />
          </div>
          <div>
            <label className="block text-gray-400 text-sm mb-1.5">Dirección</label>
            <input
              name="direccion"
              value={form.direccion}
              onChange={handleChange}
              placeholder="Calle, número, comuna..."
              className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
            />
            {errors.direccion && <p className="text-red-400 text-xs mt-1">{errors.direccion}</p>}
          </div>
          <div className="md:col-span-2">
            <label className="block text-gray-400 text-sm mb-1.5">Descripción *</label>
            <textarea
              name="descripcion"
              value={form.descripcion}
              onChange={handleChange}
              rows={4}
              placeholder="Describe tu negocio, servicios y horarios..."
              className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
            />
            {errors.descripcion && <p className="text-red-400 text-xs mt-1">{errors.descripcion}</p>}
          </div>
          <div>
            <label className="block text-gray-400 text-sm mb-1.5">Teléfono *</label>
            <input
              name="telefono"
              value={form.telefono}
              onChange={handleChange}
              placeholder="+56 9 1234 5678"
              className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
            />
            {errors.telefono && <p className="text-red-400 text-xs mt-1">{errors.telefono}</p>}
          </div>
          <div>
            <label className="block text-gray-400 text-sm mb-1.5">WhatsApp *</label>
            <input
              name="whatsapp"
              value={form.whatsapp}
              onChange={handleChange}
              placeholder="+56 9 1234 5678"
              className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
            />
            {errors.whatsapp && <p className="text-red-400 text-xs mt-1">{errors.whatsapp}</p>}
          </div>
          <div>
            <label className="block text-gray-400 text-sm mb-1.5">Sitio web (opcional)</label>
            <input
              name="web"
              value={form.web}
              onChange={handleChange}
              placeholder="https://tuweb.com"
              className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
            />
            {errors.web && <p className="text-red-400 text-xs mt-1">{errors.web}</p>}
          </div>
          <div>
            <label className="block text-gray-400 text-sm mb-1.5">Instagram (opcional)</label>
            <input
              name="instagram"
              value={form.instagram}
              onChange={handleChange}
              placeholder="tu_usuario"
              className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
            />
            {errors.instagram && <p className="text-red-400 text-xs mt-1">{errors.instagram}</p>}
          </div>
          <div>
            <label className="block text-gray-400 text-sm mb-1.5">Facebook (opcional)</label>
            <input
              name="facebook"
              value={form.facebook}
              onChange={handleChange}
              placeholder="facebook.com/tunegocio"
              className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
            />
            {errors.facebook && <p className="text-red-400 text-xs mt-1">{errors.facebook}</p>}
          </div>
          <div>
            <label className="block text-gray-400 text-sm mb-1.5">TikTok (opcional)</label>
            <input
              name="tiktok"
              value={form.tiktok}
              onChange={handleChange}
              placeholder="@tu_usuario"
              className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
            />
            {errors.tiktok && <p className="text-red-400 text-xs mt-1">{errors.tiktok}</p>}
          </div>
          <div>
            <label className="block text-gray-400 text-sm mb-1.5">X / Twitter (opcional)</label>
            <input
              name="x_twitter"
              value={form.x_twitter}
              onChange={handleChange}
              placeholder="@tu_usuario"
              className="w-full bg-[#0a0a0f] border border-negocio-border rounded-lg px-4 py-3 text-white text-sm focus:outline-none focus:border-red-500/60 transition-colors"
            />
            {errors.x_twitter && <p className="text-red-400 text-xs mt-1">{errors.x_twitter}</p>}
          </div>
          <div className="md:col-span-2">
            <ImageDropzone
              value={form.logo_url || undefined}
              onChange={(url) => {
                setForm((prev) => ({ ...prev, logo_url: url }));
                setErrors((prev) => ({ ...prev, logo_url: '' }));
                setGeneralError('');
              }}
              onUpload={subirLogo}
              label="Foto / logo del negocio (opcional)"
              help="JPG, PNG, GIF o WEBP. Máximo 5MB"
              disabled={loading || uploadingLogo}
            />
            {errors.logo_url && <p className="text-red-400 text-xs mt-1">{errors.logo_url}</p>}
          </div>
        </div>

        <button
          type="submit"
          disabled={loading || uploadingLogo}
          className="w-full bg-gradient-to-r from-red-500 to-red-600 text-white py-3 rounded-xl font-bold flex items-center justify-center gap-2 hover:opacity-90 transition-opacity disabled:opacity-50"
        >
          <i className={`fas ${loading || uploadingLogo ? 'fa-circle-notch fa-spin' : 'fa-save'}`} />
          {loading || uploadingLogo ? 'Guardando...' : editMode ? 'Guardar cambios' : 'Crear anuncio'}
        </button>
      </div>
    </form>
  );
}
