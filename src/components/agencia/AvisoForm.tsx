import { useEffect, useRef, useState } from 'react';

interface Props {
  idAviso?: number;
}

interface Foto {
  id: number;
  url: string;
  es_portada?: number;
  orden?: number;
}

interface FormState {
  nombre_artistico: string;
  edad: string;
  altura: string;
  peso: string;
  medidas: string;
  ciudad: string;
  whatsapp: string;
  telefono: string;
  descripcion_corta: string;
  descripcion_larga: string;
  precio: string;
  estado: string;
  servicios: string[];
  foto_principal: string;
}

interface Pendiente {
  archivo: File;
  vistaPrevia: string;
}

const API = '/api/agencias';
const SERVICIOS = [
  'Acompañamiento',
  'Cena',
  'Eventos',
  'Viajes',
  'Masajes',
  'Fotos',
  'Vídeo',
  'Lujo',
  'Privado',
  'Girlfriend Experience',
  'Naturista',
  'Alternativa',
  'BDSM',
  'Fetish',
  'Doble',
  'Show',
];

const formularioVacio: FormState = {
  nombre_artistico: '',
  edad: '',
  altura: '',
  peso: '',
  medidas: '',
  ciudad: '',
  whatsapp: '',
  telefono: '',
  descripcion_corta: '',
  descripcion_larga: '',
  precio: '',
  estado: 'pendiente_aprobacion',
  servicios: [],
  foto_principal: '',
};

function token(): string {
  if (typeof window === 'undefined') return '';
  return localStorage.getItem('agencia_token') || '';
}

function authHeaders(): Record<string, string> {
  return { Authorization: `Bearer ${token()}` };
}

function jsonHeaders(): Record<string, string> {
  return { ...authHeaders(), 'Content-Type': 'application/json' };
}

function parsearServicios(valor: unknown): string[] {
  if (!valor) return [];
  let datos = valor;
  if (typeof datos === 'string') {
    try {
      datos = JSON.parse(datos);
    } catch {
      return [datos].map(String).filter(Boolean);
    }
  }
  if (Array.isArray(datos)) {
    return datos
      .map((item) => (typeof item === 'string' ? item : (item as { nombre?: string })?.nombre || ''))
      .map((item) => item.trim())
      .filter(Boolean);
  }
  if (typeof datos === 'object' && datos !== null) {
    return Object.values(datos as Record<string, unknown>)
      .map((item) => String(item).trim())
      .filter(Boolean);
  }
  return [];
}

export default function AvisoForm({ idAviso: idAvisoProp = 0 }: Props) {
  const idAviso = idAvisoProp > 0
    ? idAvisoProp
    : typeof window !== 'undefined'
      ? Number(new URLSearchParams(window.location.search).get('id') || 0)
      : 0;
  const [form, setForm] = useState<FormState>(formularioVacio);
  const [fotos, setFotos] = useState<Foto[]>([]);
  const [pendientes, setPendientes] = useState<Pendiente[]>([]);
  const [servicioCustom, setServicioCustom] = useState('');
  const [maxFotos, setMaxFotos] = useState(5);
  const [cupoTexto, setCupoTexto] = useState('');
  const [cargando, setCargando] = useState(true);
  const [guardando, setGuardando] = useState(false);
  const [progreso, setProgreso] = useState(0);
  const [error, setError] = useState('');
  const [mensaje, setMensaje] = useState('');
  const inputFotos = useRef<HTMLInputElement>(null);
  const zonaDrop = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!token()) {
      window.location.href = '/login-agencia';
      return;
    }

    const cargar = async () => {
      setCargando(true);
      setError('');
      try {
        const resStatus = await fetch(`${API}/micuenta-status.php`, { headers: authHeaders() });
        const status = await resStatus.json();
        if (status.success === false && (resStatus.status === 401 || resStatus.status === 403)) {
          localStorage.removeItem('agencia_token');
          window.location.href = '/login-agencia';
          return;
        }
        if (status.success) {
          const max = Number(status.max_fotos_por_aviso || 5);
          setMaxFotos(max > 0 ? max : 5);
          setCupoTexto(
            status.puede_crear_avisos === false
              ? 'Necesitas un plan activo con cupo disponible para publicar.'
              : status.es_ilimitado
                ? 'Plan ilimitado: puedes crear todos los avisos que necesites.'
                : `Cupo de avisos: ${status.cupo_disponible ?? 0} disponibles de ${status.max_avisos ?? 0}.`,
          );
        }

        if (!idAviso) {
          setCargando(false);
          return;
        }

        const resAvisos = await fetch(`${API}/avisos.php`, { headers: authHeaders() });
        const dataAvisos = await resAvisos.json();
        const aviso = (dataAvisos.avisos || []).find((item: { id: number }) => Number(item.id) === Number(idAviso));
        if (!aviso) {
          setError('No se encontró el aviso');
          setCargando(false);
          return;
        }

        setForm({
          nombre_artistico: aviso.nombre_artistico || '',
          edad: aviso.edad ? String(aviso.edad) : '',
          altura: aviso.altura ? String(aviso.altura) : '',
          peso: aviso.peso ? String(aviso.peso) : '',
          medidas: aviso.medidas || '',
          ciudad: aviso.ciudad || '',
          whatsapp: aviso.whatsapp || '',
          telefono: aviso.telefono || '',
          descripcion_corta: aviso.descripcion_corta || '',
          descripcion_larga: aviso.descripcion_larga || '',
          precio: aviso.precio ? String(aviso.precio) : '',
          estado: aviso.estado || 'pendiente_aprobacion',
          servicios: parsearServicios(aviso.servicios),
          foto_principal: aviso.foto_principal || '',
        });

        const resFotos = await fetch(`${API}/avisos/fotos.php?aviso_id=${idAviso}`, { headers: authHeaders() });
        const dataFotos = await resFotos.json();
        if (dataFotos.success) setFotos(dataFotos.fotos || []);
      } catch {
        setError('No se pudieron cargar los datos del aviso');
      } finally {
        setCargando(false);
      }
    };

    cargar();
  }, [idAviso]);

  useEffect(() => {
    return () => {
      pendientes.forEach((item) => URL.revokeObjectURL(item.vistaPrevia));
    };
  }, [pendientes]);

  const actualizar = (campo: keyof FormState, valor: string | string[]) => {
    setForm((previo) => ({ ...previo, [campo]: valor }));
  };

  const alternarServicio = (nombre: string) => {
    setForm((previo) => ({
      ...previo,
      servicios: previo.servicios.includes(nombre)
        ? previo.servicios.filter((servicio) => servicio !== nombre)
        : [...previo.servicios, nombre],
    }));
  };

  const agregarServicio = () => {
    const nombre = servicioCustom.trim();
    if (!nombre) return;
    if (!form.servicios.includes(nombre)) actualizar('servicios', [...form.servicios, nombre]);
    setServicioCustom('');
  };

  const libreFotos = Math.max(0, maxFotos - fotos.length - pendientes.length);

  const agregarArchivos = (archivos: FileList | File[]) => {
    const lista = Array.from(archivos).filter((archivo) => archivo.type.startsWith('image/'));
    if (!lista.length) {
      setError('Solo se permiten imágenes');
      return;
    }
    if (!libreFotos) {
      setError(`Tu plan permite hasta ${maxFotos} fotos por aviso`);
      return;
    }
    const nuevos = lista.slice(0, libreFotos).map((archivo) => ({
      archivo,
      vistaPrevia: URL.createObjectURL(archivo),
    }));
    setPendientes((previo) => [...previo, ...nuevos]);
    setError('');
  };

  const subirArchivo = (id: number, archivo: File): Promise<string> => {
    return new Promise((resolve, reject) => {
      const datos = new FormData();
      datos.append('aviso_id', String(id));
      datos.append('foto', archivo);
      const xhr = new XMLHttpRequest();
      xhr.open('POST', `${API}/avisos/subir-foto.php`);
      xhr.setRequestHeader('Authorization', authHeaders().Authorization);
      xhr.upload.onprogress = (evento) => {
        if (evento.lengthComputable) setProgreso(Math.round((evento.loaded / evento.total) * 100));
      };
      xhr.onload = () => {
        try {
          const data = JSON.parse(xhr.responseText);
          if (!data.success || !data.url) throw new Error(data.error || 'No se pudo subir la foto');
          resolve(data.url);
        } catch (err) {
          reject(err instanceof Error ? err : new Error('No se pudo subir la foto'));
        }
      };
      xhr.onerror = () => reject(new Error('Error de conexión al subir la foto'));
      xhr.send(datos);
    });
  };

  const registrarFoto = async (id: number, url: string, portada: boolean) => {
    const res = await fetch(`${API}/avisos/fotos.php`, {
      method: 'POST',
      headers: jsonHeaders(),
      body: JSON.stringify({ aviso_id: id, url, es_portada: portada ? 1 : 0, orden: fotos.length }),
    });
    const data = await res.json();
    if (!data.success) throw new Error(data.error || 'No se pudo registrar la foto');
    return Number(data.id || 0);
  };

  const marcarPortada = async (id: number, fotoId: number) => {
    const res = await fetch(`${API}/avisos/portada.php`, {
      method: 'POST',
      headers: jsonHeaders(),
      body: JSON.stringify({ aviso_id: id, foto_id: fotoId }),
    });
    const data = await res.json();
    if (!data.success) throw new Error(data.error || 'No se pudo actualizar la portada');
  };

  const subirFotosPendientes = async (id: number) => {
    if (!pendientes.length) return;
    const sinPortada = fotos.length === 0 && !form.foto_principal;
    for (let index = 0; index < pendientes.length; index += 1) {
      const pendiente = pendientes[index];
      setMensaje(`Subiendo foto ${index + 1} de ${pendientes.length}...`);
      const url = await subirArchivo(id, pendiente.archivo);
      const fotoId = await registrarFoto(id, url, sinPortada && index === 0);
      if (sinPortada && index === 0 && fotoId > 0) await marcarPortada(id, fotoId);
    }
    setProgreso(0);
  };

  const enviar = async (evento: React.FormEvent) => {
    evento.preventDefault();
    setError('');
    setMensaje('');

    if (!form.nombre_artistico.trim()) {
      setError('El nombre del aviso es obligatorio');
      return;
    }
    if (!form.ciudad.trim()) {
      setError('La ciudad es obligatoria');
      return;
    }

    const payload = {
      nombre_artistico: form.nombre_artistico.trim(),
      edad: form.edad ? Number(form.edad) : null,
      altura: form.altura ? Number(form.altura) : null,
      peso: form.peso ? Number(form.peso) : null,
      medidas: form.medidas.trim() || null,
      ciudad: form.ciudad.trim(),
      whatsapp: form.whatsapp.trim() || null,
      telefono: form.telefono.trim() || null,
      descripcion_corta: form.descripcion_corta.trim() || null,
      descripcion_larga: form.descripcion_larga.trim() || null,
      servicios: form.servicios,
      foto_principal: form.foto_principal || null,
      precio: form.precio ? Number(form.precio) : 0,
      estado: idAviso ? form.estado : undefined,
    };

    setGuardando(true);
    try {
      let id = idAviso;
      if (idAviso) {
        const res = await fetch(`${API}/avisos/editar.php`, {
          method: 'PUT',
          headers: jsonHeaders(),
          body: JSON.stringify({ ...payload, id: idAviso }),
        });
        const data = await res.json();
        if (!data.success) throw new Error(data.error || 'No se pudo actualizar el aviso');
      } else {
        const res = await fetch(`${API}/avisos/crear.php`, {
          method: 'POST',
          headers: jsonHeaders(),
          body: JSON.stringify(payload),
        });
        const data = await res.json();
        if (!data.success) throw new Error(data.error || 'No se pudo crear el aviso');
        id = Number(data.id || 0);
      }

      if (!id) throw new Error('No se obtuvo el ID del aviso');
      await subirFotosPendientes(id);
      window.location.href = '/mi-agencia/avisos';
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Error al guardar el aviso');
      setGuardando(false);
      setMensaje('');
      setProgreso(0);
    }
  };

  const eliminarFoto = async (foto: Foto) => {
    if (!window.confirm('¿Eliminar esta foto del aviso?')) return;
    try {
      const res = await fetch(`${API}/avisos/fotos.php?id=${foto.id}`, {
        method: 'DELETE',
        headers: authHeaders(),
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'No se pudo eliminar la foto');
      setFotos((previo) => previo.filter((item) => Number(item.id) !== Number(foto.id)));
      setMensaje('Foto eliminada');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No se pudo eliminar la foto');
    }
  };

  const hacerPortada = async (foto: Foto) => {
    if (!idAviso) return;
    try {
      await marcarPortada(idAviso, Number(foto.id));
      setFotos((previo) => previo.map((item) => ({ ...item, es_portada: Number(item.id) === Number(foto.id) ? 1 : 0 })));
      actualizar('foto_principal', foto.url);
      setMensaje('Foto principal actualizada');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No se pudo actualizar la portada');
    }
  };

  const quitarPendiente = (indice: number) => {
    setPendientes((previo) => {
      URL.revokeObjectURL(previo[indice].vistaPrevia);
      return previo.filter((_,posicion) => posicion !== indice);
    });
  };

  if (cargando) {
    return (
      <div className="bg-agencia-card border border-agencia-border rounded-2xl p-10 text-center text-agencia-muted">
        <i className="fas fa-circle-notch fa-spin text-amber-400 text-2xl mb-3"></i>
        <p>Cargando formulario...</p>
      </div>
    );
  }

  return (
    <form onSubmit={enviar} className="space-y-6">
      <div className="bg-agencia-card border border-agencia-border rounded-2xl p-6">
        <div className="flex items-center gap-3 mb-5">
          <div className="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center">
            <i className="fas fa-id-card text-amber-400"></i>
          </div>
          <div>
            <h2 className="text-lg font-semibold text-agencia-text">Datos principales</h2>
            <p className="text-xs text-agencia-muted">Así se mostrará tu aviso públicamente</p>
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div className="md:col-span-2">
            <label className="block text-sm text-agencia-muted mb-2"><i className="fas fa-star mr-2 text-amber-400"></i>Nombre artístico *</label>
            <input
              value={form.nombre_artistico}
              onChange={(evento) => actualizar('nombre_artistico', evento.target.value)}
              className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none"
              placeholder="Ej. Valentina"
            />
          </div>
          <div>
            <label className="block text-sm text-agencia-muted mb-2"><i className="fas fa-birthday-cake mr-2 text-amber-400"></i>Edad</label>
            <input type="number" min="18" max="99" value={form.edad} onChange={(evento) => actualizar('edad', evento.target.value)} className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none" placeholder="25" />
          </div>
          <div>
            <label className="block text-sm text-agencia-muted mb-2"><i className="fas fa-map-marker-alt mr-2 text-amber-400"></i>Ciudad *</label>
            <input value={form.ciudad} onChange={(evento) => actualizar('ciudad', evento.target.value)} className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none" placeholder="Santiago" />
          </div>
          <div>
            <label className="block text-sm text-agencia-muted mb-2"><i className="fas fa-ruler-vertical mr-2 text-amber-400"></i>Altura (cm)</label>
            <input type="number" min="100" max="230" value={form.altura} onChange={(evento) => actualizar('altura', evento.target.value)} className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none" placeholder="170" />
          </div>
          <div>
            <label className="block text-sm text-agencia-muted mb-2"><i className="fas fa-weight-scale mr-2 text-amber-400"></i>Peso (kg)</label>
            <input type="number" min="30" max="200" value={form.peso} onChange={(evento) => actualizar('peso', evento.target.value)} className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none" placeholder="58" />
          </div>
          <div>
            <label className="block text-sm text-agencia-muted mb-2"><i className="fas fa-vector-square mr-2 text-amber-400"></i>Medidas</label>
            <input value={form.medidas} onChange={(evento) => actualizar('medidas', evento.target.value)} className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none" placeholder="90-60-90" />
          </div>
          <div>
            <label className="block text-sm text-agencia-muted mb-2"><i className="fas fa-dollar-sign mr-2 text-amber-400"></i>Precio</label>
            <input type="number" min="0" value={form.precio} onChange={(evento) => actualizar('precio', evento.target.value)} className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none" placeholder="50000" />
          </div>
          <div>
            <label className="block text-sm text-agencia-muted mb-2"><i className="fab fa-whatsapp mr-2 text-amber-400"></i>WhatsApp</label>
            <input value={form.whatsapp} onChange={(evento) => actualizar('whatsapp', evento.target.value)} className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none" placeholder="+56 9 1234 5678" />
          </div>
          <div>
            <label className="block text-sm text-agencia-muted mb-2"><i className="fas fa-phone mr-2 text-amber-400"></i>Teléfono</label>
            <input value={form.telefono} onChange={(evento) => actualizar('telefono', evento.target.value)} className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none" placeholder="+56 2 1234 5678" />
          </div>
          {idAviso > 0 && (
            <div>
              <label className="block text-sm text-agencia-muted mb-2"><i className="fas fa-toggle-on mr-2 text-amber-400"></i>Estado</label>
              <select value={form.estado} onChange={(evento) => actualizar('estado', evento.target.value)} className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none">
                <option value="pendiente_aprobacion">Pendiente de aprobación</option>
                <option value="activo">Activo</option>
                <option value="pausado">Pausado</option>
              </select>
            </div>
          )}
        </div>
      </div>

      <div className="bg-agencia-card border border-agencia-border rounded-2xl p-6">
        <div className="flex items-center gap-3 mb-5">
          <div className="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center">
            <i className="fas fa-align-left text-amber-400"></i>
          </div>
          <div>
            <h2 className="text-lg font-semibold text-agencia-text">Descripciones</h2>
            <p className="text-xs text-agencia-muted">Una síntesis y una descripción completa</p>
          </div>
        </div>
        <div className="space-y-4">
          <div>
            <label className="block text-sm text-agencia-muted mb-2">Descripción corta</label>
            <textarea rows={3} value={form.descripcion_corta} onChange={(evento) => actualizar('descripcion_corta', evento.target.value)} className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none" placeholder="Un resumen atractivo..." />
          </div>
          <div>
            <label className="block text-sm text-agencia-muted mb-2">Descripción larga</label>
            <textarea rows={6} value={form.descripcion_larga} onChange={(evento) => actualizar('descripcion_larga', evento.target.value)} className="w-full bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none" placeholder="Cuenta todo sobre este aviso..." />
          </div>
        </div>
      </div>

      <div className="bg-agencia-card border border-agencia-border rounded-2xl p-6">
        <div className="flex items-center gap-3 mb-5">
          <div className="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center">
            <i className="fas fa-list-check text-amber-400"></i>
          </div>
          <div>
            <h2 className="text-lg font-semibold text-agencia-text">Servicios</h2>
            <p className="text-xs text-agencia-muted">Selecciona los servicios incluidos</p>
          </div>
        </div>
        <div className="flex flex-wrap gap-2 mb-4">
          {SERVICIOS.map((servicio) => {
            const activo = form.servicios.includes(servicio);
            return (
              <button
                type="button"
                key={servicio}
                onClick={() => alternarServicio(servicio)}
                className={`px-3 py-1.5 rounded-full border text-xs font-semibold transition-colors ${
                  activo
                    ? 'bg-amber-500 text-black border-amber-500'
                    : 'bg-[#252538] text-agencia-muted border-agencia-border hover:border-amber-500/50'
                }`}
              >
                {servicio}
              </button>
            );
          })}
          {form.servicios
            .filter((servicio) => !SERVICIOS.includes(servicio))
            .map((servicio) => (
              <button
                type="button"
                key={servicio}
                onClick={() => alternarServicio(servicio)}
                className="px-3 py-1.5 rounded-full border text-xs font-semibold bg-amber-500 text-black border-amber-500"
              >
                {servicio} <i className="fas fa-times ml-1"></i>
              </button>
            ))}
        </div>
        <div className="flex gap-2">
          <input
            value={servicioCustom}
            onChange={(evento) => setServicioCustom(evento.target.value)}
            onKeyDown={(evento) => {
              if (evento.key === 'Enter') {
                evento.preventDefault();
                agregarServicio();
              }
            }}
            className="flex-1 bg-[#252538] border border-agencia-border rounded-xl px-4 py-3 text-agencia-text focus:border-amber-500 focus:outline-none"
            placeholder="Agregar otro servicio"
          />
          <button type="button" onClick={agregarServicio} className="px-4 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-400 font-semibold hover:bg-amber-500/20">
            <i className="fas fa-plus"></i>
          </button>
        </div>
      </div>

      <div className="bg-agencia-card border border-agencia-border rounded-2xl p-6">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center">
              <i className="fas fa-images text-amber-400"></i>
            </div>
            <div>
              <h2 className="text-lg font-semibold text-agencia-text">Fotos del aviso</h2>
              <p className="text-xs text-agencia-muted">Máximo {maxFotos} fotos</p>
            </div>
          </div>
          <span className="text-xs text-agencia-muted">{fotos.length + pendientes.length} / {maxFotos}</span>
        </div>

        <input
          ref={inputFotos}
          type="file"
          multiple
          accept="image/jpeg,image/png,image/gif,image/webp,image/avif"
          className="hidden"
          onChange={(evento) => {
            if (evento.target.files) agregarArchivos(evento.target.files);
            evento.target.value = '';
          }}
        />

        <div
          ref={zonaDrop}
          onClick={() => inputFotos.current?.click()}
          onDragOver={(evento) => {
            evento.preventDefault();
            zonaDrop.current?.classList.add('border-amber-500', 'bg-amber-500/5');
          }}
          onDragLeave={() => zonaDrop.current?.classList.remove('border-amber-500', 'bg-amber-500/5')}
          onDrop={(evento) => {
            evento.preventDefault();
            zonaDrop.current?.classList.remove('border-amber-500', 'bg-amber-500/5');
            if (evento.dataTransfer.files) agregarArchivos(evento.dataTransfer.files);
          }}
          className="border-2 border-dashed border-agencia-border rounded-2xl p-7 text-center cursor-pointer hover:border-amber-500/60 hover:bg-amber-500/5 transition-colors"
        >
          <div className="w-12 h-12 mx-auto mb-3 rounded-full bg-amber-500/10 flex items-center justify-center">
            <i className="fas fa-cloud-upload-alt text-amber-400 text-xl"></i>
          </div>
          <p className="text-agencia-text text-sm font-semibold">Arrastra las fotos aquí</p>
          <p className="text-agencia-muted text-xs mt-1">o haz clic para seleccionar · JPG, PNG, WEBP, GIF · máx. 10MB c/u</p>
        </div>

        {progreso > 0 && (
          <div className="mt-4">
            <div className="h-2 bg-agencia-border rounded-full overflow-hidden">
              <div className="h-full bg-gradient-to-r from-amber-500 to-orange-500 transition-all" style={{ width: `${progreso}%` }}></div>
            </div>
            <p className="text-xs text-agencia-muted mt-1 text-right">{progreso}%</p>
          </div>
        )}

        {(fotos.length > 0 || pendientes.length > 0) && (
          <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 mt-5">
            {fotos.map((foto) => (
              <div key={foto.id} className={`relative aspect-3/4 rounded-xl overflow-hidden border ${Number(foto.es_portada) === 1 ? 'border-amber-500 ring-2 ring-amber-500/40' : 'border-agencia-border'}`}>
                <img src={foto.url} alt="Foto del aviso" className="w-full h-full object-cover" />
                {Number(foto.es_portada) === 1 && (
                  <span className="absolute top-2 left-2 bg-amber-500 text-black text-[10px] font-bold px-2 py-1 rounded-full">
                    <i className="fas fa-star mr-1"></i>PORTADA
                  </span>
                )}
                <div className="absolute inset-x-2 bottom-2 flex gap-2">
                  <button type="button" onClick={() => hacerPortada(foto)} title="Usar como portada" className="w-8 h-8 rounded-lg bg-black/70 text-amber-400 hover:bg-amber-500 hover:text-black flex items-center justify-center">
                    <i className="fas fa-star text-xs"></i>
                  </button>
                  <button type="button" onClick={() => eliminarFoto(foto)} title="Eliminar foto" className="w-8 h-8 rounded-lg bg-black/70 text-red-400 hover:bg-red-500 hover:text-white flex items-center justify-center">
                    <i className="fas fa-trash text-xs"></i>
                  </button>
                </div>
              </div>
            ))}
            {pendientes.map((pendiente, indice) => (
              <div key={`pendiente-${indice}`} className="relative aspect-3/4 rounded-xl overflow-hidden border border-amber-500/40">
                <img src={pendiente.vistaPrevia} alt="Vista previa" className="w-full h-full object-cover" />
                <button
                  type="button"
                  onClick={() => quitarPendiente(indice)}
                  className="absolute top-2 right-2 w-8 h-8 rounded-lg bg-black/70 text-red-400 hover:bg-red-500 hover:text-white flex items-center justify-center"
                >
                  <i className="fas fa-times text-xs"></i>
                </button>
                <span className="absolute bottom-2 left-2 bg-black/70 text-white text-[10px] px-2 py-1 rounded-full">Nueva</span>
              </div>
            ))}
          </div>
        )}
      </div>

      {cupoTexto && (
        <div className="text-sm text-amber-300 bg-amber-500/5 border border-amber-500/20 rounded-xl px-4 py-3">
          <i className="fas fa-info-circle mr-2"></i>{cupoTexto}
        </div>
      )}
      {error && (
        <div className="text-sm text-red-400 bg-red-500/10 border border-red-500/20 rounded-xl px-4 py-3">
          <i className="fas fa-exclamation-circle mr-2"></i>{error}
        </div>
      )}
      {mensaje && (
        <div className="text-sm text-green-400 bg-green-500/10 border border-green-500/20 rounded-xl px-4 py-3">
          <i className="fas fa-check-circle mr-2"></i>{mensaje}
        </div>
      )}

      <div className="flex flex-col sm:flex-row gap-3">
        <a href="/mi-agencia/avisos" className="sm:w-auto px-5 py-3 rounded-xl border border-agencia-border text-agencia-muted hover:text-agencia-text hover:border-agencia-muted text-center font-semibold">
          Cancelar
        </a>
        <button type="submit" disabled={guardando} className="flex-1 bg-gradient-to-r from-amber-500 to-orange-600 hover:from-amber-400 hover:to-orange-500 text-white py-3.5 rounded-xl font-bold flex items-center justify-center gap-2 transition-all shadow-lg shadow-amber-500/20 disabled:opacity-60">
          <i className={`fas ${guardando ? 'fa-circle-notch fa-spin' : 'fa-save'}`}></i>
          {guardando ? 'Guardando...' : idAviso ? 'Guardar Cambios' : 'Crear Aviso'}
        </button>
      </div>
    </form>
  );
}
