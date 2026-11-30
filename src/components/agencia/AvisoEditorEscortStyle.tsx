import { useState, useEffect, useRef } from 'react';
import SearchAutocomplete from '../ui/SearchAutocomplete';
import { showToast } from '../ui/Toast';
import { decodeHtml } from '../../lib/sanitize';
import GiraActivacionPopup from '../escort/GiraActivacionPopup';

interface AvisoEditorEscortStyleProps {
  avisoId?: number | null;
  onSave?: (id: number) => void;
  onClose?: () => void;
  apiBase?: string;
  tokenKey?: string;
}

interface Servicio {
  id: number;
  nombre: string;
  grupo: string;
  color: string;
  icono: string;
  tipicamente_adicional: number;
}

interface AvisoPerfil {
  id: number;
  nombre: string;
  altura: number;
  peso: number;
  medidas: string;
  edad: number;
  ciudad: string;
  whatsapp: string;
  telefono: string;
  descripcion_corta: string;
  descripcion_larga: string;
  servicios: Servicio[];
  en_gira?: number;
  gira_ciudad_id?: number;
  gira_ciudad_nombre?: string;
  gira_fecha_inicio?: string;
  gira_fecha_fin?: string;
  nacionalidad?: string;
  etnia?: string;
  color_ojos?: string;
  color_pelo?: string;
  orientacion?: string;
  estilo?: string;
  categoria_id?: number;
  idiomas?: number[];
  privacidad?: string[];
}

interface Ciudad {
  id: number;
  nombre: string;
  icono: string;
}

const GRUPOS_SERVICIOS: Record<string, { label: string; icon: string }> = {
  sexual: { label: 'Sexual', icon: 'fa-heart' },
  relajacion: { label: 'Relajación', icon: 'fa-spa' },
  acompanamiento: { label: 'Acompañamiento', icon: 'fa-glass-cheers' },
  experiencia: { label: 'Experiencia', icon: 'fa-star' },
  adicional: { label: 'Adicional', icon: 'fa-plus-circle' },
  lugar: { label: 'Lugar', icon: 'fa-map-marker-alt' },
  tiempo: { label: 'Tiempo', icon: 'fa-clock' },
  especial: { label: 'Especial', icon: 'fa-fire' },
  virtual: { label: 'Virtual', icon: 'fa-video' },
};

// ============ UTILIDADES DE VALIDACIÓN ============

const PAIS_FLAG = '🇨🇱';
const PAIS_CODIGO = '+56';
const TELEFONO_MIN = 11;
const TELEFONO_MAX = 15;

function validarTelefono(valor: string): { valido: boolean; error?: string } {
  if (!valor.trim()) return { valido: false, error: 'Número requerido' };
  if (!valor.startsWith('+')) return { valido: false, error: 'Debe comenzar con +' };
  const soloNumsYPlus = /^\+[\d\s]+$/.test(valor);
  if (!soloNumsYPlus) return { valido: false, error: 'Solo números y espacios después del +' };
  const nums = valor.replace(/\D/g, '');
  if (nums.length < TELEFONO_MIN) return { valido: false, error: `Mínimo ${TELEFONO_MIN} dígitos` };
  if (nums.length > TELEFONO_MAX) return { valido: false, error: `Máximo ${TELEFONO_MAX} dígitos` };
  return { valido: true };
}

function formatearTelefono(valor: string): string {
  const limpio = valor.replace(/\D/g, '');
  if (limpio.startsWith('56') && limpio.length >= 11) {
    const resto = limpio.slice(2);
    if (resto.length === 9) {
      return `+56 ${resto.slice(0, 1)} ${resto.slice(1, 5)} ${resto.slice(5)}`;
    }
  }
  return valor;
}

function soloNumerosYPlus(valor: string): string {
  let result = valor.replace(/[^\d\s+]/g, '');
  const parts = result.split('+');
  if (parts.length > 1) {
    result = '+' + parts.slice(1).join('');
  }
  return result;
}

// ============ COMPONENT ============

export default function AvisoEditorEscortStyle({
  avisoId: avisoIdProp = 0,
  onSave,
  onClose,
  apiBase = '/api/agencias',
  tokenKey = 'agencia_token'
}: AvisoEditorEscortStyleProps) {

  const avisoId = (() => {
    const propId = Number(avisoIdProp);
    if (Number.isFinite(propId) && propId > 0) return propId;
    if (typeof window !== 'undefined') {
      const queryId = new URLSearchParams(window.location.search).get('id');
      if (queryId && /^\d+$/.test(queryId)) return Number(queryId);
      const pathMatch = window.location.pathname.match(/\/avisos\/editar\/(\d+)/);
      if (pathMatch) return Number(pathMatch[1]);
    }
    return 0;
  })();

  // State declarations (moved inside component)
  const [aviso, setAviso] = useState<AvisoPerfil | null>(null);
  const [ciudades, setCiudades] = useState<Ciudad[]>([]);
  const [servicios, setServicios] = useState<Servicio[]>([]);
  const [serviciosLoaded, setServiciosLoaded] = useState(false);
  const [opciones, setOpciones] = useState<Record<string, { id: number; nombre: string; icono?: string }[]>>({});
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [successMsg] = useState('');
  const setSuccessMsg = (m: string) => showToast(m);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const [showGiraPopup, setShowGiraPopup] = useState(false);
  const giraPopupOpening = useRef<'activate' | 'edit' | null>(null);

  const [form, setForm] = useState({
    nombre: '',
    altura: '',
    peso: '',
    medidas: '',
    edad: '',
    ciudadId: '',
    ciudadNombre: '',
    categoriaId: '',
    enGira: false,
    giraCiudadId: '',
    giraCiudadNombre: '',
    giraFechaInicio: '',
    giraFechaFin: '',
    nacionalidad: '',
    etnia: '',
    color_ojos: '',
    color_pelo: '',
    orientacion: '',
    estilo: '',
    whatsapp: '',
    telefono: '',
    descripcionCorta: '',
    descripcionLarga: '',
    servicios: [] as { id: number; incluido: number }[],
    idiomas: [] as number[],
    privacidad: [] as string[],
  });

  const [showServicioModal, setShowServicioModal] = useState(false);
  const [selectedServicioForModal, setSelectedServicioForModal] = useState<Servicio | null>(null);

  // Estados de validación en tiempo real
  const [edadTouched, setEdadTouched] = useState(false);
  const [whatsappTouched, setWhatsappTouched] = useState(false);
  const [telefonoTouched, setTelefonoTouched] = useState(false);

  // Editor HTML (Quill)
  const editorRef = useRef<HTMLDivElement | null>(null);
  const quillRef = useRef<any>(null);
  const [quillReady, setQuillReady] = useState(false);
  const contenidoCargadoRef = useRef(false);

  // Refs para foco y scroll a campos obligatorios
  const nombreRef = useRef<HTMLInputElement>(null);
  const edadRef = useRef<HTMLInputElement>(null);
  const ciudadRef = useRef<HTMLDivElement>(null);
  const whatsappRef = useRef<HTMLInputElement>(null);
  const telefonoRef = useRef<HTMLInputElement>(null);
  const serviciosRef = useRef<HTMLDivElement>(null);
  // Refs de sección
  const informacionBasicaRef = useRef<HTMLDivElement>(null);
  const ubicacionRef = useRef<HTMLDivElement>(null);
  // Errores por sección
  const [sectionErrors, setSectionErrors] = useState<Record<string, string>>({});

  const cargarQuill = () => {
    if ((window as any).Quill) { setQuillReady(true); return; }
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = 'https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css';
    document.head.appendChild(link);
    const script = document.createElement('script');
    script.src = 'https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js';
    script.onload = () => setQuillReady(true);
    document.body.appendChild(script);
  };

  useEffect(() => {
    fetchData();
    cargarQuill();
  }, []);

  useEffect(() => {
    if (!quillReady || !editorRef.current || quillRef.current) return;
    const Quill = (window as any).Quill;
    const quill = new Quill(editorRef.current, {
      theme: 'snow',
      placeholder: 'Describe tu personalidad, lo que te gusta, horarios de atención, etc...',
      modules: {
        toolbar: [
          [{ header: [1, 2, 3, false] }],
          [{ font: [] }],
          [{ size: ['small', false, 'large', 'huge'] }],
          ['bold', 'italic', 'underline', 'strike'],
          [{ color: [] }, { background: [] }],
          [{ align: [] }],
          [{ list: 'ordered' }, { list: 'bullet' }],
          ['blockquote', 'code-block'],
          ['link', 'image', 'video'],
          ['table'],
          ['clean']
        ]
      }
    });
    quill.on('text-change', () => {
      setForm((prev) => ({ ...prev, descripcionLarga: quill.root.innerHTML }));
    });
    quillRef.current = quill;
  }, [quillReady]);

  // Cargar el contenido guardado en Quill SOLO cuando ya esté disponible
  // y no haya sido cargado previamente (evita duplicados y pérdida de datos)
  useEffect(() => {
    if (!quillRef.current || contenidoCargadoRef.current) return;
    if (!form.descripcionLarga) return;
    const decoded = decodeHtml(form.descripcionLarga);
    quillRef.current.clipboard.dangerouslyPasteHTML(decoded);
    contenidoCargadoRef.current = true;
  }, [quillReady, form.descripcionLarga]);

  // Validación en tiempo real por sección y campos
  useEffect(() => {
    const sectionErrs: Record<string, string> = {};
    const fieldErrs: Record<string, string> = {};

    // Información Básica
    if (!form.nombre.trim()) {
      sectionErrs.informacionBasica = 'Nombre artístico requerido';
      fieldErrs.nombre = 'Nombre artístico requerido';
    } else if (!form.edad || parseInt(form.edad) < 18) {
      sectionErrs.informacionBasica = 'Debes ser mayor de 18 años';
      fieldErrs.edad = 'Debes ser mayor de 18 años';
    } else {
      const waVal = form.whatsapp ? validarTelefono(form.whatsapp) : { valido: false };
      const telVal = form.telefono ? validarTelefono(form.telefono) : { valido: false };
      const whatsappValido = form.whatsapp && waVal.valido;
      const telefonoValido = form.telefono && telVal.valido;
      if (!whatsappValido && !telefonoValido) {
        sectionErrs.informacionBasica = 'Debes proporcionar al menos un teléfono válido (WhatsApp o Teléfono)';
        fieldErrs.telefono = 'Debes proporcionar al menos un teléfono válido (WhatsApp o Teléfono)';
      }
    }

    // Ubicación
    if (!form.ciudadId) {
      sectionErrs.ubicacion = 'Selecciona una ciudad';
      fieldErrs.ciudad = 'Selecciona una ciudad';
    }

    // Servicios
    if (form.servicios.length === 0) {
      sectionErrs.servicios = 'Selecciona al menos un servicio';
      fieldErrs.servicios = 'Selecciona al menos un servicio';
    }

    setSectionErrors(sectionErrs);
    setFieldErrors(fieldErrs);
  }, [form.nombre, form.edad, form.whatsapp, form.telefono, form.ciudadId, form.servicios]);

  function getAuthHeaders(): Record<string, string> {
    const token = localStorage.getItem(tokenKey) || '';
    return {
      'Content-Type': 'application/json',
      'Authorization': `Bearer ${token}`
    };
  }

  // ========== HANDLERS DE TELÉFONO ==========
  const handleWhatsappChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const raw = e.target.value;
    if (!raw.trim()) {
      setForm(prev => ({ ...prev, whatsapp: '' }));
      return;
    }
    let valor = raw;
    if (!valor.startsWith('+')) {
      valor = '+' + valor.replace(/^\+/, '');
    }
    valor = soloNumerosYPlus(valor);
    setForm(prev => ({ ...prev, whatsapp: valor }));
  };

  const handleTelefonoChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const raw = e.target.value;
    if (!raw.trim()) {
      setForm(prev => ({ ...prev, telefono: '' }));
      return;
    }
    let valor = raw;
    if (!valor.startsWith('+')) {
      valor = '+' + valor.replace(/^\+/, '');
    }
    valor = soloNumerosYPlus(valor);
    setForm(prev => ({ ...prev, telefono: valor }));
  };

  const handleWhatsappBlur = () => {
    setWhatsappTouched(true);
    const formateado = formatearTelefono(form.whatsapp);
    setForm(prev => ({ ...prev, whatsapp: formateado }));
  };

  const handleTelefonoBlur = () => {
    setTelefonoTouched(true);
    const formateado = formatearTelefono(form.telefono);
    setForm(prev => ({ ...prev, telefono: formateado }));
  };

  // ========== HANDLER EDAD ==========
  const handleEdadChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const val = e.target.value;
    const nums = val.replace(/\D/g, '');
    setForm(prev => ({ ...prev, edad: nums }));
    if (fieldErrors.edad) {
      setFieldErrors(prev => { const { edad, ...r } = prev; return r; });
    }
  };

  const edadError = edadTouched && (form.edad && parseInt(form.edad) < 18) 
    ? 'Debes ser mayor de 18 años' 
    : null;
  const edadNum = parseInt(form.edad || '0');
  const edadInvalida = edadTouched && edadNum > 0 && edadNum < 18;

  const whatsappValidacion = whatsappTouched ? validarTelefono(form.whatsapp) : { valido: true };
  const telefonoValidacion = telefonoTouched ? validarTelefono(form.telefono) : { valido: true };

  const showNotification = (msg: string) => {
    setSuccessMsg(msg);
    setTimeout(() => setSuccessMsg(''), 3000);
  };

  // Scroll y foco al primer campo con error
  const scrollToFirstError = (errors: Record<string, string>) => {
    const priority = ['nombre', 'edad', 'ciudad', 'whatsapp', 'telefono', 'servicios'];
    const firstError = priority.find(k => errors[k]);
    if (!firstError) return;

    const refMap: Record<string, React.RefObject<HTMLElement | null>> = {
      nombre: nombreRef,
      edad: edadRef,
      ciudad: ciudadRef,
      whatsapp: whatsappRef,
      telefono: telefonoRef,
      servicios: serviciosRef,
    };

    let sectionRef: React.RefObject<HTMLElement | null> | null = null;
    if (['nombre', 'edad', 'whatsapp', 'telefono'].includes(firstError)) {
      sectionRef = informacionBasicaRef;
    } else if (firstError === 'ciudad') {
      sectionRef = ubicacionRef;
    } else if (firstError === 'servicios') {
      sectionRef = serviciosRef;
    }

    const fieldEl = refMap[firstError]?.current;
    const sectionEl = sectionRef?.current;

    const doScroll = (el: HTMLElement) => {
      try { 
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
      } catch {}
    };

    if (sectionEl) {
      doScroll(sectionEl);
      if (fieldEl) {
        const focusable = fieldEl instanceof HTMLElement && (fieldEl.tagName === 'INPUT' || fieldEl.tagName === 'TEXTAREA' || fieldEl.tagName === 'SELECT' || fieldEl.getAttribute('tabindex') !== null);
        if (focusable) {
          setTimeout(() => {
            try { fieldEl.focus(); } catch {}
          }, 300);
        }
      }
    } else if (fieldEl) {
      const focusable = fieldEl instanceof HTMLElement && (fieldEl.tagName === 'INPUT' || fieldEl.tagName === 'TEXTAREA' || fieldEl.tagName === 'SELECT' || fieldEl.getAttribute('tabindex') !== null);
      if (focusable) {
        try { fieldEl.focus(); } catch {}
      }
      doScroll(fieldEl);
    } else {
      console.warn('AvisoEditorEscortStyle: ref no encontrado para', firstError, errors);
    }
  };

  // Cargar datos del aviso individual
  const fetchData = async () => {
    try {
      const [avisoRes, ciudadesRes, serviciosRes, opcionesRes] = await Promise.all([
        avisoId > 0 ? fetch(`${apiBase}/aviso-individual.php?id=${avisoId}`, { headers: getAuthHeaders() }) : Promise.resolve(null),
        fetch('/api/ciudades.php'),
        fetch('/api/servicios.php?activos=1'),
        fetch(`${apiBase}/opciones-perfil.php`)
      ]);

      const avisoData = avisoRes ? await avisoRes.json() : { success: false };
      const ciudadesData = await ciudadesRes.json();
      const serviciosData = await serviciosRes.json();
      const opcionesData = await opcionesRes.json();

      if (avisoData.success && avisoData.aviso) {
        const a = avisoData.aviso;
        setAviso(a);

        const ciudadEncontrada = ciudadesData.ciudades?.find((c: Ciudad) => c.nombre === a.ciudad);

        const whatsappFormateado = a.whatsapp ? formatearTelefono(a.whatsapp) : '';
        const telefonoFormateado = a.telefono ? formatearTelefono(a.telefono) : '';

        setForm({
          nombre: a.nombre_artistico || a.nombre || '',
          altura: a.altura?.toString() || '',
          peso: a.peso?.toString() || '',
          medidas: a.medidas || '',
          edad: a.edad?.toString() || '',
          ciudadId: ciudadEncontrada?.id?.toString() || '',
          ciudadNombre: ciudadEncontrada?.nombre || a.ciudad || '',
          categoriaId: a.categoria_id != null ? a.categoria_id.toString() : '',
          enGira: (a as any).en_gira == 1,
          giraCiudadId: (a as any).gira_ciudad_id != null ? (a as any).gira_ciudad_id.toString() : '',
          giraCiudadNombre: (a as any).gira_ciudad_id ? (ciudadesData.ciudades?.find((c: Ciudad) => c.id == (a as any).gira_ciudad_id)?.nombre || '') : '',
          giraFechaInicio: (a as any).gira_fecha_inicio || '',
          giraFechaFin: (a as any).gira_fecha_fin || '',
          nacionalidad: a.nacionalidad || '',
          etnia: a.etnia || '',
          color_ojos: a.color_ojos || '',
          color_pelo: a.color_pelo || '',
          orientacion: a.orientacion || '',
          estilo: a.estilo || '',
          whatsapp: whatsappFormateado,
          telefono: telefonoFormateado,
          descripcionCorta: a.descripcion_corta || '',
          descripcionLarga: a.descripcion_larga || '',
          servicios: a.servicios?.map((s: any) => ({
            id: typeof s === 'object' ? s.id : s,
            incluido: typeof s === 'object' ? (s.incluido ?? 1) : 1
          })) || [],
          idiomas: Array.isArray((a as any).idiomas) ? (a as any).idiomas.map((i: any) => (typeof i === 'object' ? i.id : i)) : [],
          privacidad: a.privacidad ? (typeof a.privacidad === 'string' ? JSON.parse(a.privacidad) : a.privacidad) : [],
        });
      }

      if (ciudadesData.success) setCiudades(ciudadesData.ciudades || []);
      if (serviciosData.success) {
        setServicios(serviciosData.servicios || []);
      }
      setServiciosLoaded(true);

      if (opcionesData.success) setOpciones(opcionesData);

    } catch (err: any) {
      setError(err.message);
    }
  };

  // Cargar opciones aparte para no bloquear el formulario
  useEffect(() => {
    try {
      fetch(`${apiBase}/opciones-perfil.php`, { headers: getAuthHeaders() })
        .then(res => res.json())
        .then(data => {
          if (data.success) setOpciones(data);
          else console.error('❌ opciones-perfil.php error:', data.error);
        })
        .catch(err => {
          console.error('❌ Error al cargar opciones-perfil.php:', err);
        });
    } catch (err) {
      console.error('❌ Error al cargar opciones-perfil.php:', err);
    }
  }, [apiBase, tokenKey]);

  const addServicio = (servicioId: number, incluido: number) => {
    const yaExiste = form.servicios.some(s => s.id === servicioId);
    if (!yaExiste) {
      setForm(prev => ({ 
        ...prev, 
        servicios: [...prev.servicios, { id: servicioId, incluido }] 
      }));
      setSectionErrors(prev => { const { servicios, ...rest } = prev; return rest; });
    }
  };

  const removeServicio = (servicioId: number) => {
    setForm(prev => ({
      ...prev,
      servicios: prev.servicios.filter(s => s.id !== servicioId)
    }));
  };

  const toggleServicioTipo = (servicioId: number) => {
    setForm(prev => ({
      ...prev,
      servicios: prev.servicios.map(s => 
        s.id === servicioId 
          ? { ...s, incluido: s.incluido === 1 ? 0 : 1 } 
          : s
      )
    }));
  };


  const saveForm = async (showMsg = true, overrides?: Partial<typeof form>) => {
    const dataToSave = overrides ? { ...form, ...overrides } : form;
    const latestHtml = quillRef.current ? quillRef.current.root.innerHTML : dataToSave.descripcionLarga;

    setSaving(true);
    setError('');

    try {
      // Si tiene avisoId, es edición; si no, es creación
      const method = avisoId ? 'PUT' : 'POST';
      const endpoint = `${apiBase}/avisos/${avisoId ? 'editar.php' : 'crear.php'}`;

      const res = await fetch(endpoint, {
        method,
        headers: getAuthHeaders(),
        body: JSON.stringify({
          ...(avisoId > 0 ? { id: avisoId } : {}),
          nombre_artistico: dataToSave.nombre.trim(),
          edad: dataToSave.edad ? Number(dataToSave.edad) : null,
          altura: dataToSave.altura ? Number(dataToSave.altura) : null,
          peso: dataToSave.peso ? Number(dataToSave.peso) : null,
          medidas: dataToSave.medidas.trim() || null,
          ciudad: dataToSave.ciudadNombre.trim() || ciudades.find(c => String(c.id) === dataToSave.ciudadId)?.nombre || '',
          nacionalidad: dataToSave.nacionalidad.trim() || null,
          etnia: dataToSave.etnia.trim() || null,
          color_ojos: dataToSave.color_ojos.trim() || null,
          color_pelo: dataToSave.color_pelo.trim() || null,
          orientacion: dataToSave.orientacion.trim() || null,
          estilo: dataToSave.estilo.trim() || null,
          categoria_id: dataToSave.categoriaId ? Number(dataToSave.categoriaId) : null,
          whatsapp: dataToSave.whatsapp.trim() || null,
          telefono: dataToSave.telefono.trim() || null,
          descripcion_corta: dataToSave.descripcionCorta.trim() || null,
          descripcion_larga: latestHtml || null,
          servicios: dataToSave.servicios,
          en_gira: dataToSave.enGira ? 1 : 0,
          gira_ciudad_id: dataToSave.enGira && dataToSave.giraCiudadId ? Number(dataToSave.giraCiudadId) : null,
          gira_fecha_inicio: dataToSave.enGira && dataToSave.giraFechaInicio ? dataToSave.giraFechaInicio : null,
          gira_fecha_fin: dataToSave.enGira && dataToSave.giraFechaFin ? dataToSave.giraFechaFin : null,
          idiomas: dataToSave.idiomas,
          privacidad: dataToSave.privacidad
        })
      });
      const data = await res.json();

      if (!data.success) {
        if (data.fieldErrors) {
          setFieldErrors(data.fieldErrors);
          setSaving(false);
          return false;
        }
        throw new Error(data.error || 'Error al guardar');
      }

      if (showMsg) showNotification(avisoId ? 'Aviso actualizado correctamente' : 'Aviso creado correctamente');
      
      if (onSave && avisoId) {
        onSave(data.id || avisoId);
      }
      
      if (onClose) {
        onClose();
      } else if (!avisoId) {
        // Después de crear, navegar a la lista
        window.location.href = '/mi-agencia/avisos';
      }

      return true;
    } catch (err: any) {
      setError(err.message);
      return false;
    } finally {
      setSaving(false);
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    
    const errors: Record<string, string> = {};
    
    if (!form.nombre.trim()) errors.nombre = 'Nombre artístico requerido';
    
    if (!form.edad || parseInt(form.edad) < 18) {
      errors.edad = 'Debes ser mayor de 18 años';
    }
    
    if (!form.ciudadId) errors.ciudad = 'Selecciona una ciudad';
    
    // Validar al menos un teléfono (WhatsApp o Teléfono)
    const waVal = form.whatsapp ? validarTelefono(form.whatsapp) : { valido: false, error: 'WhatsApp requerido' };
    const telVal = form.telefono ? validarTelefono(form.telefono) : { valido: false, error: 'Teléfono requerido' };
    
    const whatsappValido = form.whatsapp && waVal.valido;
    const telefonoValido = form.telefono && telVal.valido;
    
    if (!whatsappValido && !telefonoValido) {
      errors.telefono = 'Debes proporcionar al menos un teléfono válido (WhatsApp o Teléfono)';
    } else {
      if (form.whatsapp && !waVal.valido) errors.whatsapp = waVal.error!;
      if (form.telefono && !telVal.valido) errors.telefono = telVal.error!;
    }
    
    if (form.servicios.length === 0) errors.servicios = 'Selecciona al menos un servicio';

    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors);
      const sectionErrs: Record<string, string> = {};
      if (errors.nombre || errors.edad || errors.telefono) {
        if (errors.nombre) sectionErrs.informacionBasica = errors.nombre;
        else if (errors.edad) sectionErrs.informacionBasica = errors.edad;
        else if (errors.telefono) sectionErrs.informacionBasica = errors.telefono;
      }
      if (errors.ciudad) {
        sectionErrs.ubicacion = errors.ciudad;
      }
      if (errors.servicios) {
        sectionErrs.servicios = errors.servicios;
      }
      setSectionErrors(sectionErrs);
      setEdadTouched(true);
      setWhatsappTouched(true);
      setTelefonoTouched(true);
      
      console.log('AvisoEditorEscortStyle: Validación fallida', errors);
      
      setError('Por favor completa los campos obligatorios marcados * ' + Object.keys(errors).join(', '));
      try {
        showToast('Por favor completa los campos obligatorios marcados', 'error');
      } catch (e) {
        console.error('Error mostrando toast', e);
      }
      
      setTimeout(() => scrollToFirstError(errors), 100);
      setTimeout(() => scrollToFirstError(errors), 500);
      setTimeout(() => scrollToFirstError(errors), 1000);
      
      return;
    }

    setFieldErrors({});
    setSectionErrors({});
    await saveForm();
  };

  // Servicios seleccionados con datos completos
  const serviciosSeleccionados = servicios
    .filter(s => form.servicios.some(fs => fs.id === s.id))
    .map(s => {
      const formServicio = form.servicios.find(fs => fs.id === s.id)!;
      return { ...s, incluido: formServicio.incluido };
    });

  const serviciosIncluidos = serviciosSeleccionados.filter(s => s.incluido === 1);
  const serviciosAdicionales = serviciosSeleccionados.filter(s => s.incluido === 0);

  const groupByGrupo = (servs: typeof serviciosSeleccionados) => {
    return servs.reduce((acc, s) => {
      if (!acc[s.grupo]) acc[s.grupo] = [];
      acc[s.grupo].push(s);
      return acc;
    }, {} as Record<string, typeof servs>);
  };

  const incluidosGrouped = groupByGrupo(serviciosIncluidos);
  const adicionalesGrouped = groupByGrupo(serviciosAdicionales);

  return (
    <div className="space-y-6 md:space-y-8 w-full max-w-full">
      {/* On Tour - En Gira */}
      <div className="bg-gradient-to-r from-purple-900/40 via-fuchsia-900/30 to-purple-900/40 border border-purple-500/30 rounded-2xl p-5 md:p-7">
        <div className="flex flex-col md:flex-row items-start md:items-center gap-4">
          <div className="w-12 h-12 md:w-14 md:h-14 bg-gradient-to-br from-purple-500 to-fuchsia-600 rounded-xl flex items-center justify-center flex-shrink-0 shadow-lg shadow-purple-500/20">
            <i className="fas fa-plane-departure text-white text-xl md:text-2xl"></i>
          </div>
          <div className="flex-1 min-w-0">
            <h2 className="text-base md:text-lg font-bold text-white flex items-center gap-2">
              ¿Vas a visitar otra ciudad?
              <span className="text-xs font-normal text-purple-300 bg-purple-500/20 px-2 py-0.5 rounded-full">NUEVO</span>
            </h2>
            <p className="text-sm text-gray-400 mt-1">
              ¿Vas a estar en otra ciudad por algún tiempo? Actívalo y durante ese período tu aviso
              aparecerá en la <strong className="text-purple-300">ciudad destino</strong>. Al terminar, volverás 
              automáticamente a tu ciudad.
            </p>
          </div>
          <label className="relative inline-flex items-center cursor-pointer flex-shrink-0">
            <input
              type="checkbox"
              className="sr-only peer"
              checked={form.enGira}
              onChange={(e) => {
                if (e.target.checked) {
                  giraPopupOpening.current = 'activate';
                  setShowGiraPopup(true);
                } else {
                  const giraClear = { enGira: false, giraCiudadId: '', giraCiudadNombre: '', giraFechaInicio: '', giraFechaFin: '' };
                  setForm(prev => ({ ...prev, ...giraClear }));
                  saveForm(false, giraClear).then(ok => {
                    if (ok) showNotification('Has vuelto a tu ciudad');
                  });
                }
              }}
            />
            <div className="w-11 h-6 bg-gray-700 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-gradient-to-r peer-checked:from-purple-500 peer-checked:to-fuchsia-600"></div>
            <span className="ms-3 text-sm font-medium text-purple-300">En otra ciudad</span>
          </label>
        </div>

        {/* Resumen cuando está en gira */}
        {form.enGira && form.giraCiudadNombre && (
          <div className="mt-5 pt-5 border-t border-purple-500/20">
            <div className="flex flex-wrap items-center gap-3 text-sm">
              <span className="inline-flex items-center gap-1.5 text-purple-300 bg-purple-500/10 px-3 py-1.5 rounded-lg">
                <i className="fas fa-map-marker-alt"></i>{form.giraCiudadNombre}
              </span>
              <span className="inline-flex items-center gap-1.5 text-gray-400">
                <i className="fas fa-calendar"></i>{form.giraFechaInicio}
              </span>
              <span className="text-gray-600">–</span>
              <span className="inline-flex items-center gap-1.5 text-gray-400">
                <i className="fas fa-calendar-check"></i>{form.giraFechaFin}
              </span>
              <button
                type="button"
                onClick={() => { giraPopupOpening.current = 'edit'; setShowGiraPopup(true); }}
                className="ml-auto text-xs text-purple-400 hover:text-purple-300 underline"
              >
                Editar
              </button>
            </div>
          </div>
        )}

        {/* Popup de activación */}
        <GiraActivacionPopup
          open={showGiraPopup}
          onClose={() => {
            setShowGiraPopup(false);
            if (giraPopupOpening.current === 'activate' && !form.enGira) {
              setForm(prev => ({ ...prev, enGira: false }));
            }
            giraPopupOpening.current = null;
          }}
          onConfirm={async (data) => {
            giraPopupOpening.current = null;
            const ciudad = ciudades.find(c => c.id.toString() === data.ciudadId);
            const giraOverrides = {
              enGira: true,
              giraCiudadId: data.ciudadId,
              giraCiudadNombre: ciudad?.nombre || '',
              giraFechaInicio: data.fechaInicio,
              giraFechaFin: data.fechaFin,
            };
            setForm(prev => ({ ...prev, ...giraOverrides }));
            setShowGiraPopup(false);
            await saveForm(false, giraOverrides);
            showNotification('Ciudad de visita activada correctamente');
          }}
          initialCiudadId={form.giraCiudadId}
          initialFechaInicio={form.giraFechaInicio}
          initialFechaFin={form.giraFechaFin}
          ciudades={ciudades}
          miCiudadId={form.ciudadId}
        />
      </div>

      {/* Alerts */}
      {successMsg && (
        <div className="bg-amber-500/10 border border-amber-500/30 text-amber-400 px-4 py-3 rounded-xl flex items-center gap-2 animate-pulse text-sm">
          <i className="fas fa-check-circle"></i>{successMsg}
        </div>
      )}
      {error && (
        <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl flex items-center gap-2 text-sm">
          <i className="fas fa-exclamation-triangle"></i>{error}
          <button onClick={() => setError('')} className="ml-auto text-red-400 hover:text-red-300">
            <i className="fas fa-times"></i>
          </button>
        </div>
      )}

      <form onSubmit={handleSubmit} className="space-y-4 md:space-y-6">
        {/* Sección 1: Información básica */}
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-4 md:p-6" ref={informacionBasicaRef}>
          <h2 className="text-amber-400 text-sm font-bold uppercase tracking-wider mb-4 md:mb-6 flex items-center gap-2">
            <span className="w-6 h-6 rounded-full bg-amber-500/20 flex items-center justify-center text-xs">1</span>
            Información Básica*
          </h2>
          {sectionErrors.informacionBasica && (
            <p className="text-amber-400 text-xs mb-4 md:mb-6 flex items-center gap-1.5 animate-pulse">
              <i className="fas fa-exclamation-circle"></i>{sectionErrors.informacionBasica}
            </p>
          )}

          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 md:gap-5">
            {/* Nombre */}
            <div>
              <label className="block text-gray-400 text-xs uppercase tracking-wider mb-2">Nombre Artístico*</label>
              <div className="relative">
                <i className="fas fa-star absolute left-4 top-1/2 -translate-y-1/2 text-gray-500"></i>
                <input
                  ref={nombreRef}
                  type="text"
                  value={form.nombre}
                  onChange={(e) => {
                    setForm({ ...form, nombre: e.target.value });
                    if (fieldErrors.nombre) {
                      setFieldErrors(prev => { const { nombre, ...r } = prev; return r; });
                    }
                    if (sectionErrors.informacionBasica) {
                      setSectionErrors(prev => { const { informacionBasica, ...r } = prev; return r; });
                    }
                  }}
                  placeholder="Cómo te verán los clientes"
                  className={`w-full bg-[#1a1a24] border ${fieldErrors.nombre ? 'border-amber-500 ring-1 ring-amber-500/20' : 'border-gray-700'} rounded-xl py-3 pl-11 pr-4 text-white placeholder-gray-600 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500/30 transition-all text-sm`}
                />
              </div>
              {fieldErrors.nombre && (
                <p className="text-amber-400 text-xs mt-1.5 flex items-center gap-1.5 animate-pulse">
                  <i className="fas fa-exclamation-circle"></i>{fieldErrors.nombre}
                </p>
              )}
            </div>

            {/* EDAD con validación visual */}
            <div>
              <label className="block text-gray-400 text-xs uppercase tracking-wider mb-2">Edad*</label>
              <div className="relative">
                <i className="fas fa-birthday-cake absolute left-4 top-1/2 -translate-y-1/2 text-gray-500"></i>
                <input
                  ref={edadRef}
                  type="text"
                  inputMode="numeric"
                  value={form.edad}
                  onChange={handleEdadChange}
                  onBlur={() => setEdadTouched(true)}
                  placeholder="25"
                  className={`w-full bg-[#1a1a24] border ${
                    edadInvalida || fieldErrors.edad
                      ? 'border-amber-500 ring-1 ring-amber-500/20' 
                      : edadTouched && edadNum >= 18 
                        ? 'border-green-500/50' 
                        : 'border-gray-700'
                  } rounded-xl py-3 pl-11 pr-4 text-white placeholder-gray-600 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500/30 transition-all text-sm`}
                />
                {/* Icono de validación */}
                {edadTouched && edadNum >= 18 && (
                  <i className="fas fa-check-circle absolute right-4 top-1/2 -translate-y-1/2 text-green-500 text-sm"></i>
                )}
                {edadInvalida && (
                  <i className="fas fa-exclamation-circle absolute right-4 top-1/2 -translate-y-1/2 text-amber-500 text-sm animate-bounce"></i>
                )}
              </div>
              {/* Mensaje de error animado */}
              <div className={`overflow-hidden transition-all duration-300 ${edadInvalida || fieldErrors.edad ? 'max-h-8 opacity-100 mt-1.5' : 'max-h-0 opacity-0'}`}>
                <p className="text-amber-400 text-xs flex items-center gap-1.5">
                  <i className="fas fa-ban"></i>
                  {fieldErrors.edad || edadError}
                </p>
              </div>
              {/* Hint cuando es válido */}
              {edadTouched && edadNum >= 18 && (
                <p className="text-green-500/70 text-xs mt-1 flex items-center gap-1">
                  <i className="fas fa-check"></i> Edad válida
                </p>
              )}
            </div>

            {/* Altura */}
            <div>
              <label className="block text-gray-400 text-xs uppercase tracking-wider mb-2">Altura (cm)</label>
              <div className="relative">
                <i className="fas fa-ruler-vertical absolute left-4 top-1/2 -translate-y-1/2 text-gray-500"></i>
                <input
                  type="number"
                  value={form.altura}
                  onChange={(e) => setForm({ ...form, altura: e.target.value })}
                  placeholder="170"
                  className="w-full bg-[#1a1a24] border border-gray-700 rounded-xl py-3 pl-11 pr-4 text-white placeholder-gray-600 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500/30 transition-all text-sm"
                />
              </div>
            </div>

            {/* Peso */}
            <div>
              <label className="block text-gray-400 text-xs uppercase tracking-wider mb-2">Peso (kg)</label>
              <div className="relative">
                <i className="fas fa-weight-scale absolute left-4 top-1/2 -translate-y-1/2 text-gray-500"></i>
                <input
                  type="number"
                  value={form.peso}
                  onChange={(e) => setForm({ ...form, peso: e.target.value })}
                  placeholder="60"
                  className="w-full bg-[#1a1a24] border border-gray-700 rounded-xl py-3 pl-11 pr-4 text-white placeholder-gray-600 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500/30 transition-all text-sm"
                />
              </div>
            </div>

            {/* Medidas */}
            <div>
              <label className="block text-gray-400 text-xs uppercase tracking-wider mb-2">Medidas</label>
              <div className="relative">
                <i className="fas fa-ruler-combined absolute left-4 top-1/2 -translate-y-1/2 text-gray-500"></i>
                <input
                  type="text"
                  value={form.medidas}
                  onChange={(e) => setForm({ ...form, medidas: e.target.value })}
                  placeholder="90-60-90"
                  className="w-full bg-[#1a1a24] border border-gray-700 rounded-xl py-3 pl-11 pr-4 text-white placeholder-gray-600 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500/30 transition-all text-sm"
                />
              </div>
            </div>

            {/* WHATSAPP con bandera y validación */}
            <div>
              <label className="block text-gray-400 text-xs uppercase tracking-wider mb-2">WhatsApp*</label>
              <div className="relative">
                {/* Bandera del país */}
                <span className="absolute left-3 top-1/2 -translate-y-1/2 text-lg select-none" title="Chile">
                  {PAIS_FLAG}
                </span>
                <input
                  ref={whatsappRef}
                  type="text"
                  value={form.whatsapp}
                  onChange={handleWhatsappChange}
                  onBlur={handleWhatsappBlur}
                  placeholder="+56 9 1234 5678"
                  className={`w-full bg-[#1a1a24] border ${
                    !whatsappValidacion.valido && whatsappTouched
                      ? 'border-amber-500 ring-1 ring-amber-500/20'
                      : whatsappTouched && whatsappValidacion.valido && form.whatsapp
                        ? 'border-green-500/50'
                        : 'border-gray-700'
                  } rounded-xl py-3 pl-11 pr-10 text-white placeholder-gray-600 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500/30 transition-all text-sm`}
                />
                {/* Icono estado */}
                {whatsappTouched && form.whatsapp && (
                  <i className={`fas ${whatsappValidacion.valido ? 'fa-check-circle text-green-500' : 'fa-exclamation-circle text-amber-500 animate-bounce'} absolute right-4 top-1/2 -translate-y-1/2 text-sm`}></i>
                )}
              </div>
              {/* Error animado */}
              <div className={`overflow-hidden transition-all duration-300 ${!whatsappValidacion.valido && whatsappTouched ? 'max-h-8 opacity-100 mt-1.5' : 'max-h-0 opacity-0'}`}>
                <p className="text-amber-400 text-xs flex items-center gap-1.5">
                  <i className="fas fa-phone-slash"></i>{whatsappValidacion.error}
                </p>
              </div>
              {/* Hint */}
              {whatsappTouched && whatsappValidacion.valido && form.whatsapp && (
                <p className="text-green-500/70 text-xs mt-1 flex items-center gap-1">
                  <i className="fas fa-check"></i> Formato correcto
                </p>
              )}
              <p className="text-gray-600 text-[10px] mt-1">Incluye el código de país (ej: +56)</p>
              {fieldErrors.telefono && (
                <p className="text-amber-400 text-xs mt-1.5 flex items-center gap-1.5 animate-pulse">
                  <i className="fas fa-exclamation-circle"></i>{fieldErrors.telefono}
                </p>
              )}
            </div>

            {/* TELÉFONO con bandera y validación */}
            <div className="sm:col-span-2 lg:col-span-1">
              <label className="block text-gray-400 text-xs uppercase tracking-wider mb-2">Teléfono Llamadas*</label>
              <div className="relative">
                <span className="absolute left-3 top-1/2 -translate-y-1/2 text-lg select-none" title="Chile">
                  {PAIS_FLAG}
                </span>
                <input
                  ref={telefonoRef}
                  type="text"
                  value={form.telefono}
                  onChange={handleTelefonoChange}
                  onBlur={handleTelefonoBlur}
                  placeholder="+56 9 1234 5678"
                  className={`w-full bg-[#1a1a24] border ${
                    !telefonoValidacion.valido && telefonoTouched
                      ? 'border-amber-500 ring-1 ring-amber-500/20'
                      : telefonoTouched && telefonoValidacion.valido && form.telefono
                        ? 'border-green-500/50'
                        : 'border-gray-700'
                  } rounded-xl py-3 pl-11 pr-10 text-white placeholder-gray-600 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500/30 transition-all text-sm`}
                />
                {telefonoTouched && form.telefono && (
                  <i className={`fas ${telefonoValidacion.valido ? 'fa-check-circle text-green-500' : 'fa-exclamation-circle text-amber-500 animate-bounce'} absolute right-4 top-1/2 -translate-y-1/2 text-sm`}></i>
                )}
              </div>
              <div className={`overflow-hidden transition-all duration-300 ${!telefonoValidacion.valido && telefonoTouched ? 'max-h-8 opacity-100 mt-1.5' : 'max-h-0 opacity-0'}`}>
                <p className="text-amber-400 text-xs flex items-center gap-1.5">
                  <i className="fas fa-phone-slash"></i>{telefonoValidacion.error}
                </p>
              </div>
              {telefonoTouched && telefonoValidacion.valido && form.telefono && (
                <p className="text-green-500/70 text-xs mt-1 flex items-center gap-1">
                  <i className="fas fa-check"></i> Formato correcto
                </p>
              )}
              <p className="text-gray-600 text-[10px] mt-1">Incluye el código de país (ej: +56)</p>
              {fieldErrors.telefono && (
                <p className="text-amber-400 text-xs mt-1.5 flex items-center gap-1.5 animate-pulse">
                  <i className="fas fa-exclamation-circle"></i>{fieldErrors.telefono}
                </p>
              )}
            </div>
          </div>
        </div>

        {/* Sección 2: Ubicación con Autocomplete */}
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-4 md:p-6" ref={ubicacionRef}>
          <h2 className="text-amber-400 text-sm font-bold uppercase tracking-wider mb-4 md:mb-6 flex items-center gap-2">
            <span className="w-6 h-6 rounded-full bg-amber-500/20 flex items-center justify-center text-xs">2</span>
            Ubicación*
          </h2>
          {sectionErrors.ubicacion && (
            <p className="text-amber-400 text-xs mb-4 md:mb-6 flex items-center gap-1.5 animate-pulse">
              <i className="fas fa-exclamation-circle"></i>{sectionErrors.ubicacion}
            </p>
          )}

          <div className="max-w-md" ref={ciudadRef}>
            <SearchAutocomplete
              label="Ciudad donde atiendes*"
              icon="fa-map-marker-alt"
              itemIcon="fa-city"
              placeholder="Busca tu ciudad..."
              options={ciudades.map(c => ({ id: c.id, nombre: c.nombre, icono: c.icono }))}
              value={form.ciudadNombre}
              selectedIcon={ciudades.find(c => c.id.toString() === form.ciudadId)?.icono}
              onChange={(v) => {
                if (!v) { setForm(prev => ({ ...prev, ciudadId: '', ciudadNombre: '' })); }
              }}
              onSelect={(opt) => {
                setForm(prev => ({ ...prev, ciudadId: opt.id.toString(), ciudadNombre: opt.nombre }));
                setFieldErrors(prev => { const { ciudad, ...rest } = prev; return rest; });
                setSectionErrors(prev => { const { ubicacion, ...rest } = prev; return rest; });
              }}
              error={fieldErrors.ciudad}
            />
          </div>
        </div>

        {/* Sección 3: Características Físicas */}
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-4 md:p-6">
          <h2 className="text-amber-400 text-sm font-bold uppercase tracking-wider mb-4 md:mb-6 flex items-center gap-2">
            <span className="w-6 h-6 rounded-full bg-amber-500/20 flex items-center justify-center text-xs">3</span>
            Características Físicas
          </h2>

          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 md:gap-5">
            <div className="relative">
              <SearchAutocomplete
                label="Nacionalidad"
                icon="fa-flag"
                itemIcon="fa-globe"
                placeholder="Busca tu nacionalidad..."
                options={opciones.nacionalidades || []}
                value={form.nacionalidad}
                selectedIcon={opciones.nacionalidades?.find(o => o.nombre === form.nacionalidad)?.icono}
                onChange={(v) => setForm(prev => ({ ...prev, nacionalidad: v }))}
              />
            </div>
            <div className="relative">
              <SearchAutocomplete
                label="Etnia"
                icon="fa-users"
                itemIcon="fa-users"
                placeholder="Busca tu etnia..."
                options={opciones.etnias || []}
                value={form.etnia}
                selectedIcon={opciones.etnias?.find(o => o.nombre === form.etnia)?.icono}
                onChange={(v) => setForm(prev => ({ ...prev, etnia: v }))}
              />
            </div>
            <div className="relative">
              <SearchAutocomplete
                label="Color de Ojos"
                icon="fa-eye"
                itemIcon="fa-eye"
                placeholder="Busca color de ojos..."
                options={opciones.colores_ojos || []}
                value={form.color_ojos}
                selectedIcon={opciones.colores_ojos?.find(o => o.nombre === form.color_ojos)?.icono}
                onChange={(v) => setForm(prev => ({ ...prev, color_ojos: v }))}
              />
            </div>
            <div className="relative">
              <SearchAutocomplete
                label="Color de Pelo"
                icon="fa-user"
                itemIcon="fa-user"
                placeholder="Busca color de pelo..."
                options={opciones.colores_pelo || []}
                value={form.color_pelo}
                selectedIcon={opciones.colores_pelo?.find(o => o.nombre === form.color_pelo)?.icono}
                onChange={(v) => setForm(prev => ({ ...prev, color_pelo: v }))}
              />
            </div>
            <div className="relative">
              <SearchAutocomplete
                label="Orientación"
                icon="fa-heart"
                itemIcon="fa-heart"
                placeholder="Busca tu orientación..."
                options={opciones.orientaciones || []}
                value={form.orientacion}
                selectedIcon={opciones.orientaciones?.find(o => o.nombre === form.orientacion)?.icono}
                onChange={(v) => setForm(prev => ({ ...prev, orientacion: v }))}
              />
            </div>
            <div className="relative">
              <SearchAutocomplete
                label="Estilo"
                icon="fa-wand-magic-sparkles"
                itemIcon="fa-wand-magic-sparkles"
                placeholder="Busca tu estilo..."
                options={opciones.estilos || []}
                value={form.estilo}
                selectedIcon={opciones.estilos?.find(o => o.nombre === form.estilo)?.icono}
                onChange={(v) => setForm(prev => ({ ...prev, estilo: v }))}
              />
            </div>
            <div className="relative">
              <SearchAutocomplete
                label="Categoría"
                icon="fa-tag"
                itemIcon="fa-tag"
                placeholder="Selecciona una categoría..."
                options={opciones.categorias || []}
                value={opciones.categorias?.find(c => c.id.toString() === form.categoriaId)?.nombre || ''}
                onChange={() => {}}
                onSelect={(opt) => setForm(prev => ({ ...prev, categoriaId: opt.id.toString() }))}
              />
            </div>

            {/* Idiomas */}
            <div className="sm:col-span-2 lg:col-span-3">
              <div className="mb-4">
                <SearchAutocomplete
                  label="Idiomas que hablas"
                  icon="fa-language"
                  itemIcon="fa-language"
                  placeholder="Busca y agrega un idioma..."
                  options={(opciones.idiomas || [])
                    .filter(i => !form.idiomas.includes(i.id))
                    .map(i => ({ id: i.id, nombre: i.nombre, icono: 'fa-language' }))}
                  value=""
                  onChange={() => {}}
                  onSelect={(opt) => {
                    setForm(prev =>
                      prev.idiomas.includes(opt.id)
                        ? prev
                        : { ...prev, idiomas: [...prev.idiomas, opt.id] }
                    );
                  }}
                  clearable={false}
                />
              </div>
              {form.idiomas.length > 0 && (
                <div className="flex flex-wrap gap-2">
                  {(opciones.idiomas || [])
                    .filter(i => form.idiomas.includes(i.id))
                    .map((idioma) => (
                      <span
                        key={idioma.id}
                        className="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-200 text-sm"
                      >
                        <i className="fas fa-language text-amber-400 text-xs"></i>
                        {idioma.nombre}
                        <button
                          type="button"
                          onClick={() => setForm({ ...form, idiomas: form.idiomas.filter(id => id !== idioma.id) })}
                          className="text-amber-300 hover:text-white transition-colors"
                        >
                          <i className="fas fa-times text-xs"></i>
                        </button>
                      </span>
                    ))}
                </div>
              )}
            </div>
          </div>
        </div>

        {/* Sección 4: Servicios */}
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-4 md:p-6" ref={serviciosRef}>
          <h2 className="text-amber-400 text-sm font-bold uppercase tracking-wider mb-4 md:mb-6 flex items-center gap-2">
            <span className="w-6 h-6 rounded-full bg-amber-500/20 flex items-center justify-center text-xs">4</span>
            Servicios que ofreces*
          </h2>
          {sectionErrors.servicios && (
            <p className="text-amber-400 text-xs mb-4 md:mb-6 flex items-center gap-1.5 animate-pulse">
              <i className="fas fa-exclamation-circle"></i>{sectionErrors.servicios}
            </p>
          )}

          {/* Buscador de servicios con popup */}
          {!serviciosLoaded ? (
            <div className="flex items-center gap-3 py-4 text-gray-500">
              <i className="fas fa-circle-notch fa-spin"></i>
              <span className="text-sm">Cargando servicios...</span>
            </div>
          ) : (
            <div className="mb-4 md:mb-6">
              <SearchAutocomplete
                label="Agregar servicio"
                icon="fa-concierge-bell"
                itemIcon="fa-concierge-bell"
                placeholder="Escribe para buscar..."
                options={servicios.filter(s => !form.servicios.some(sel => sel.id === s.id)).map(s => ({
                  id: s.id,
                  nombre: s.nombre,
                  icono: s.icono
                }))}
                value=""
                onChange={() => {}}
                onSelect={(opt) => {
                  const serv = servicios.find(s => s.id === opt.id);
                  if (serv) {
                    setSelectedServicioForModal(serv);
                    setShowServicioModal(true);
                  }
                }}
                clearable={false}
              />
            </div>
          )}

          {/* MODAL TIPO DE SERVICIO */}
          {showServicioModal && selectedServicioForModal && (
            <div className="fixed inset-0 z-[210] flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm">
              <div className="bg-[#1a1a24] border border-gray-700 rounded-2xl w-full max-w-sm shadow-2xl shadow-black/50 overflow-hidden">
                <div className="px-5 pt-5 pb-2">
                  <div className="flex items-center gap-3 mb-1">
                    {selectedServicioForModal.icono ? (
                      <i className={`fas ${selectedServicioForModal.icono} text-lg`} style={{ color: selectedServicioForModal.color || '#6366f1' }}></i>
                    ) : (
                      <span className="w-3 h-3 rounded-full flex-shrink-0" style={{ backgroundColor: selectedServicioForModal.color || '#6366f1' }}></span>
                    )}
                    <h3 className="text-lg font-bold text-white">Agregar servicio</h3>
                  </div>
                  <p className="text-gray-400 text-sm ml-6">
                    {selectedServicioForModal.nombre}
                  </p>
                </div>
                <div className="p-5 pt-3 space-y-3">
                  <button
                    type="button"
                    onClick={() => {
                      addServicio(selectedServicioForModal.id, 1);
                      setShowServicioModal(false);
                      setSelectedServicioForModal(null);
                    }}
                    className="w-full flex items-center gap-4 px-4 py-3.5 rounded-xl bg-green-500/10 border border-green-500/20 hover:bg-green-500/20 transition-all text-left group"
                  >
                    <div className="w-10 h-10 rounded-lg bg-green-500/20 flex items-center justify-center group-hover:scale-110 transition-transform">
                      <i className="fas fa-check-circle text-green-400 text-lg"></i>
                    </div>
                    <div className="flex-1">
                      <div className="text-white font-semibold text-sm">Incluido</div>
                      <div className="text-gray-500 text-xs">Viene con el servicio base</div>
                    </div>
                    <i className="fas fa-chevron-right text-green-400/50 group-hover:text-green-400 transition-colors"></i>
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      addServicio(selectedServicioForModal.id, 0);
                      setShowServicioModal(false);
                      setSelectedServicioForModal(null);
                    }}
                    className="w-full flex items-center gap-4 px-4 py-3.5 rounded-xl bg-amber-500/10 border border-amber-500/20 hover:bg-amber-500/20 transition-all text-left group"
                  >
                    <div className="w-10 h-10 rounded-lg bg-amber-500/20 flex items-center justify-center group-hover:scale-110 transition-transform">
                      <i className="fas fa-plus-circle text-amber-400 text-lg"></i>
                    </div>
                    <div className="flex-1">
                      <div className="text-white font-semibold text-sm">Adicional</div>
                      <div className="text-gray-500 text-xs">Se ofrece como extra</div>
                    </div>
                    <i className="fas fa-chevron-right text-amber-400/50 group-hover:text-amber-400 transition-colors"></i>
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setShowServicioModal(false);
                      setSelectedServicioForModal(null);
                    }}
                    className="w-full py-2.5 text-center text-gray-500 hover:text-gray-300 text-sm transition-colors"
                  >
                    Cancelar
                  </button>
                </div>
              </div>
            </div>
          )}

          {/* SERVICIOS INCLUIDOS */}
          {serviciosIncluidos.length > 0 && (
            <div className="mb-6">
              <h3 className="text-green-400 text-xs font-bold uppercase tracking-wider mb-3 flex items-center gap-2">
                <i className="fas fa-check-circle"></i>
                Servicios Incluidos
                <span className="text-gray-600 font-normal normal-case">(vienen con el servicio base)</span>
              </h3>
              <div className="space-y-3">
                {Object.entries(incluidosGrouped).map(([grupo, servs]) => (
                  <div key={grupo}>
                    <h4 className="text-gray-500 text-[10px] uppercase tracking-wider mb-1.5 flex items-center gap-1.5">
                      <i className={`fas ${GRUPOS_SERVICIOS[grupo]?.icon || 'fa-circle'} text-gray-600 text-[10px]`}></i>
                      {GRUPOS_SERVICIOS[grupo]?.label || grupo}
                    </h4>
                    <div className="flex flex-wrap gap-2">
                      {servs.map((servicio) => (
                        <span
                          key={servicio.id}
                          className="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-sm bg-green-500/10 text-green-400 border border-green-500/20"
                        >
                          <span 
                            className="w-1.5 h-1.5 rounded-full" 
                            style={{ backgroundColor: servicio.color || '#6366f1' }}
                          ></span>
                          {servicio.nombre}
                          <button
                            type="button"
                            onClick={() => toggleServicioTipo(servicio.id)}
                            className="text-green-300 hover:text-white transition-colors"
                          >
                            <i className="fas fa-exchange-alt text-xs"></i>
                          </button>
                          <button
                            type="button"
                            onClick={() => removeServicio(servicio.id)}
                            className="text-green-300 hover:text-white transition-colors"
                          >
                            <i className="fas fa-times text-xs"></i>
                          </button>
                        </span>
                      ))}
                    </div>
                  </div>
                ))}
              </div>
            </div>
          )}

          {/* SERVICIOS ADICIONALES */}
          {serviciosAdicionales.length > 0 && (
            <div className="mb-6">
              <h3 className="text-amber-400 text-xs font-bold uppercase tracking-wider mb-3 flex items-center gap-2">
                <i className="fas fa-plus-circle"></i>
                Servicios Adicionales
                <span className="text-gray-600 font-normal normal-case">(se cobran aparte)</span>
              </h3>
              <div className="space-y-3">
                {Object.entries(adicionalesGrouped).map(([grupo, servs]) => (
                  <div key={grupo}>
                    <h4 className="text-gray-500 text-[10px] uppercase tracking-wider mb-1.5 flex items-center gap-1.5">
                      <i className={`fas ${GRUPOS_SERVICIOS[grupo]?.icon || 'fa-circle'} text-gray-600 text-[10px]`}></i>
                      {GRUPOS_SERVICIOS[grupo]?.label || grupo}
                    </h4>
                    <div className="flex flex-wrap gap-2">
                      {servs.map((servicio) => (
                        <span
                          key={servicio.id}
                          className="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-sm bg-amber-500/10 text-amber-400 border border-amber-500/20"
                        >
                          <span 
                            className="w-1.5 h-1.5 rounded-full" 
                            style={{ backgroundColor: servicio.color || '#6366f1' }}
                          ></span>
                          {servicio.nombre}
                          <button
                            type="button"
                            onClick={() => toggleServicioTipo(servicio.id)}
                            className="text-amber-300 hover:text-white transition-colors"
                          >
                            <i className="fas fa-exchange-alt text-xs"></i>
                          </button>
                          <button
                            type="button"
                            onClick={() => removeServicio(servicio.id)}
                            className="text-amber-300 hover:text-white transition-colors"
                          >
                            <i className="fas fa-times text-xs"></i>
                          </button>
                        </span>
                      ))}
                    </div>
                  </div>
                ))}
              </div>
            </div>
          )}

          {form.servicios.length === 0 && (
            <p className="text-gray-500 text-sm text-center py-8">
              No hay servicios seleccionados. Busca y agrega servicios usando el buscador de arriba.
            </p>
          )}
        </div>

        {/* Sección 5: Descripción */}
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-4 md:p-6">
          <h2 className="text-amber-400 text-sm font-bold uppercase tracking-wider mb-4 md:mb-6 flex items-center gap-2">
            <span className="w-6 h-6 rounded-full bg-amber-500/20 flex items-center justify-center text-xs">5</span>
            Descripción
          </h2>

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-4 md:gap-6">
            {/* Descripción Corta */}
            <div>
              <label className="block text-gray-400 text-xs uppercase tracking-wider mb-2">Descripción Corta (Resumen)</label>
              <textarea
                value={form.descripcionCorta}
                onChange={(e) => setForm({ ...form, descripcionCorta: e.target.value })}
                placeholder="Breve presentación que aparecerá en listados..."
                rows={3}
                className="w-full bg-[#1a1a24] border border-gray-700 rounded-xl py-3 px-4 text-white placeholder-gray-600 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500/30 transition-all text-sm resize-none"
                maxLength={300}
              />
              <p className="text-gray-600 text-[10px] mt-1 text-right">{form.descripcionCorta.length}/300</p>
            </div>

            {/* Descripción Larga - Editor Quill */}
            <div className="lg:col-span-2">
              <label className="block text-gray-400 text-xs uppercase tracking-wider mb-2">Descripción Completa</label>
              <div 
                ref={editorRef} 
                className="bg-[#1a1a24] border border-gray-700 rounded-xl min-h-[200px]"
              />
              {!quillReady && (
                <p className="text-gray-500 text-xs mt-1 flex items-center gap-2">
                  <i className="fas fa-circle-notch fa-spin"></i>
                  Cargando editor...
                </p>
              )}
            </div>
          </div>
        </div>

        {/* Sección 6: Privacidad */}
        <div className="bg-[#13131a] border border-gray-800 rounded-2xl p-4 md:p-6">
          <h2 className="text-amber-400 text-sm font-bold uppercase tracking-wider mb-4 md:mb-6 flex items-center gap-2">
            <span className="w-6 h-6 rounded-full bg-amber-500/20 flex items-center justify-center text-xs">6</span>
            Privacidad
          </h2>
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 md:gap-5">
            {(['ocultar_ciudad', 'ocultar_edad', 'ocultar_medidas', 'ocultar_nacionalidad', 'ocultar_servicios'] as const).map((key) => (
              <label key={key} className="flex items-center gap-3 cursor-pointer p-3 rounded-xl bg-[#1a1a24] border border-gray-700 hover:border-amber-500/50 transition-colors">
                <input
                  type="checkbox"
                  checked={form.privacidad.includes(key)}
                  onChange={(e) => setForm(prev => ({
                    ...prev,
                    privacidad: e.target.checked
                      ? [...prev.privacidad, key]
                      : prev.privacidad.filter(p => p !== key)
                  }))}
                  className="w-4 h-4 accent-amber-500 border-gray-600 rounded focus:ring-amber-500"
                />
                <span className="text-sm text-gray-300 capitalize">{key.replace('ocultar_', 'Ocultar ')}</span>
              </label>
            ))}
          </div>
        </div>

        {/* Botones de acción */}
        <div className="flex flex-col sm:flex-row gap-4 justify-end pt-4 border-t border-gray-800">
          <button
            type="button"
            onClick={onClose}
            className="px-6 py-3 rounded-xl bg-gray-800 text-gray-300 hover:bg-gray-700 hover:text-white font-semibold transition-all"
          >
            Cancelar
          </button>
          <button
            type="submit"
            disabled={saving}
            className="px-6 py-3 rounded-xl bg-amber-500 text-black font-semibold hover:bg-amber-400 disabled:opacity-50 disabled:cursor-not-allowed transition-all flex items-center gap-2"
          >
            {saving ? (
              <>
                <i className="fas fa-circle-notch fa-spin"></i>
                Guardando...
              </>
            ) : avisoId ? (
              <>
                <i className="fas fa-save"></i>
                Actualizar Aviso
              </>
            ) : (
              <>
                <i className="fas fa-plus"></i>
                Crear Aviso
              </>
            )}
          </button>
        </div>
      </form>
    </div>
  );
}