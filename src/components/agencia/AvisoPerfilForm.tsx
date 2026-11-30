import { useState, useEffect, useCallback, useRef } from 'react';
import { showToast } from '../ui/Toast';
import ConfirmModal from '../ui/ConfirmModal';
import SearchAutocomplete from '../ui/SearchAutocomplete';
import { decodeHtml } from '../../lib/sanitize';
import GaleriaManagerAgencia from './GaleriaManagerAgencia';

interface CityOption {
  id: number;
  nombre: string;
}

interface ServiceOption {
  id: number;
  nombre: string;
  grupo: string;
  color: string;
  icono: string;
}

interface AvisoPerfilFormProps {
  avisoId?: number | null;
  onSave?: (id: number, data: Record<string, unknown>) => void;
  onClose?: () => void;
  open?: boolean;
  maxFotos?: number;
  apiBase?: string;
  tokenKey?: string;
}

const GRUPOS_SERVICIOS: Record<string, string> = {
  sexuales: 'Servicios sexuales',
  bdsm: 'BDSM / Fetiches',
  duos: 'Tríos / Duos',
  masajes: 'Masajes',
  extras: 'Extras',
  otros: 'Otros servicios',
};

function soloNumerosYPlus(s: string): string {
  return s.replace(/[^0-9+]/g, '');
}

function validarTelefono(s: string): boolean {
  const t = s.trim();
  if (!t) return true;
  const nums = t.replace(/[^0-9]/g, '');
  return nums.length >= 8 && nums.length <= 15;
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

export default function AvisoPerfilForm({
  avisoId = null,
  onSave,
  onClose,
  open = false,
  maxFotos = 10,
  apiBase = '/api/agencias',
  tokenKey = 'agencia_token',
}: AvisoPerfilFormProps) {
  const [isOpen, setIsOpen] = useState(!!open);
  const [loading, setLoading] = useState(false);
  const [saving, setSaving] = useState(false);
  const [editing, setEditing] = useState(!!avisoId);

  const [form, setForm] = useState({
    nombre: '',
    edad: '',
    altura: '',
    peso: '',
    medidas: '',
    ciudadId: null as number | null,
    ciudadNombre: '',
    whatsapp: '',
    telefono: '',
    descripcion_corta: '',
    descripcion_larga: '',
    servicios: [] as string[],
    precio: '',
    nacionalidad: '',
    etnia: '',
    color_ojos: '',
    color_pelo: '',
    orientacion: '',
    estilo: '',
    categoriaNombre: '',
    foto_principal: '',
  });

  const [ciudades, setCiudades] = useState<CityOption[]>([]);
  const [serviciosDisponibles, setServiciosDisponibles] = useState<ServiceOption[]>([]);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [sectionErrors, setSectionErrors] = useState<Record<string, string>>({});
  const [activeSection, setActiveSection] = useState('datos');
  const [confirmDeleteService, setConfirmDeleteService] = useState<string | null>(null);
  const [fotoPrincipalError, setFotoPrincipalError] = useState('');

  const firstErrorRef = useRef<HTMLElement | null>(null);

  const token = useCallback((): string | null => {
    try {
      return localStorage.getItem(tokenKey);
    } catch {
      return null;
    }
  }, [tokenKey]);

  const headers = useCallback((): HeadersInit => {
    const t = token();
    return {
      'Content-Type': 'application/json',
      ...(t ? { Authorization: `Bearer ${t}` } : {}),
    };
  }, [token]);

  useEffect(() => {
    setIsOpen(!!open);
    if (open && avisoId) {
      setEditing(true);
      loadAviso(avisoId);
    } else if (open && !avisoId) {
      setEditing(false);
      resetForm();
    }
  }, [open, avisoId]);

  const resetForm = useCallback(() => {
    setForm({
      nombre: '', edad: '', altura: '', peso: '', medidas: '',
      ciudadId: null, ciudadNombre: '', whatsapp: '', telefono: '',
      descripcion_corta: '', descripcion_larga: '', servicios: [], precio: '',
      nacionalidad: '', etnia: '', color_ojos: '', color_pelo: '',
      orientacion: '', estilo: '', categoriaNombre: '',
      foto_principal: '',
    });
    setFieldErrors({});
    setSectionErrors({});
    setFotoPrincipalError('');
    setActiveSection('datos');
  }, []);

  const loadAviso = useCallback(async (id: number) => {
    setLoading(true);
    try {
      const res = await fetch(`${apiBase}/aviso-individual.php?id=${id}`, {
        headers: headers(),
      });
      const json = await res.json();
      if (!json.success) throw new Error(json.message || 'No se pudo cargar el aviso');
      const a = json.aviso || json;
      setForm((prev) => ({
        ...prev,
        nombre: a.nombre_artistico || '',
        edad: a.edad != null ? String(a.edad) : '',
        altura: a.altura != null ? String(a.altura) : '',
        peso: a.peso != null ? String(a.peso) : '',
        medidas: a.medidas || '',
        ciudadNombre: a.ciudad || '',
        whatsapp: a.whatsapp || '',
        telefono: a.telefono || '',
        descripcion_corta: decodeHtml(a.descripcion_corta || ''),
        descripcion_larga: decodeHtml(a.descripcion_larga || ''),
        servicios: parsearServicios(a.servicios),
        precio: a.precio != null ? String(a.precio) : '',
        foto_principal: a.foto_principal || '',
      }));
      setFieldErrors({});
      setSectionErrors({});
      setActiveSection('datos');
    } catch (err: any) {
      showToast(err.message || 'Error cargando el aviso', 'error');
    } finally {
      setLoading(false);
    }
  }, [apiBase, headers]);

  const fetchCiudades = useCallback(async () => {
    try {
      const res = await fetch('/api/ciudades.php');
      const json = await res.json();
      if (Array.isArray(json)) {
        setCiudades(json.map((c: any) => ({ id: Number(c.id), nombre: c.nombre })));
      } else if (json && Array.isArray(json.ciudades)) {
        setCiudades(json.ciudades.map((c: any) => ({ id: Number(c.id), nombre: c.nombre })));
      }
    } catch {}
  }, []);

  const fetchServicios = useCallback(async () => {
    try {
      const res = await fetch('/api/servicios.php?activos=1');
      const json = await res.json();
      const list: ServiceOption[] = Array.isArray(json) ? json : (json && Array.isArray(json.servicios) ? json.servicios : []);
      setServiciosDisponibles(list);
    } catch {}
  }, []);

  useEffect(() => {
    fetchCiudades();
    fetchServicios();
  }, [fetchCiudades, fetchServicios]);

  const setFieldError = useCallback((field: string, message: string) => {
    setFieldErrors((prev) => ({ ...prev, [field]: message }));
  }, []);

  const clearFieldError = useCallback((field: string) => {
    setFieldErrors((prev) => { const next = { ...prev }; delete next[field]; return next; });
  }, []);

  const setSectionError = useCallback((section: string, message: string) => {
    setSectionErrors((prev) => ({ ...prev, [section]: message }));
  }, []);

  const clearSectionError = useCallback((section: string) => {
    setSectionErrors((prev) => { const next = { ...prev }; delete next[section]; return next; });
  }, []);

  const handleCiudadSelect = useCallback((item: CityOption) => {
    setForm((prev) => ({ ...prev, ciudadId: item.id, ciudadNombre: item.nombre }));
    clearFieldError('ciudadNombre');
    clearSectionError('ubicacion');
  }, [clearFieldError, clearSectionError]);

  const handleCiudadChange = useCallback((e: React.ChangeEvent<HTMLInputElement>) => {
    const val = e.target.value;
    setForm((prev) => ({ ...prev, ciudadNombre: val, ciudadId: null }));
    clearFieldError('ciudadNombre');
    clearSectionError('ubicacion');
  }, [clearFieldError, clearSectionError]);

  const handleWhatsAppChange = useCallback((e: React.ChangeEvent<HTMLInputElement>) => {
    let v = soloNumerosYPlus(e.target.value);
    setForm((prev) => ({ ...prev, whatsapp: v }));
    clearFieldError('whatsapp');
    clearSectionError('contacto');
  }, [clearFieldError, clearSectionError]);

  const handleTelefonoChange = useCallback((e: React.ChangeEvent<HTMLInputElement>) => {
    let v = soloNumerosYPlus(e.target.value);
    setForm((prev) => ({ ...prev, telefono: v }));
    clearFieldError('telefono');
    clearSectionError('contacto');
  }, [clearFieldError, clearSectionError]);

  const addService = useCallback((nombre: string) => {
    if (!nombre) return;
    if (form.servicios.includes(nombre)) {
      showToast('Este servicio ya está seleccionado', 'info');
      return;
    }
    setForm((prev) => ({ ...prev, servicios: [...prev.servicios, nombre] }));
    clearSectionError('servicios');
  }, [form.servicios, clearSectionError]);

  const removeService = useCallback((nombre: string) => {
    setConfirmDeleteService(nombre);
  }, []);

  const confirmRemoveService = useCallback(() => {
    if (!confirmDeleteService) return;
    setForm((prev) => ({
      ...prev,
      servicios: prev.servicios.filter((s) => s !== confirmDeleteService),
    }));
    setConfirmDeleteService(null);
    clearSectionError('servicios');
  }, [confirmDeleteService, clearSectionError]);

  const scrollToFirstError = useCallback(() => {
    if (firstErrorRef.current) {
      firstErrorRef.current.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }, []);

  const validateForm = useCallback((): boolean => {
    const errors: Record<string, string> = {};
    const sections: Record<string, string> = {};

    if (!form.nombre.trim()) {
      errors.nombre = 'El nombre artístico es obligatorio';
      sections.datos = sections.datos || 'Completa el nombre artístico';
    }
    if (!form.edad.trim()) {
      errors.edad = 'La edad es obligatoria';
      sections.datos = sections.datos || 'Completa la edad';
    } else {
      const edadNum = Number(form.edad);
      if (!Number.isInteger(edadNum) || edadNum < 18) {
        errors.edad = 'Debes ser mayor de 18 años';
        sections.datos = sections.datos || 'La edad debe ser mayor de 18';
      }
    }
    if (!form.ciudadNombre.trim()) {
      errors.ciudadNombre = 'Selecciona una ciudad';
      sections.ubicacion = sections.ubicacion || 'Selecciona una ciudad';
    }
    if (!form.whatsapp.trim() && !form.telefono.trim()) {
      errors.whatsapp = 'Ingresa al menos un teléfono';
      errors.telefono = 'Ingresa al menos un teléfono';
      sections.contacto = 'Ingresa al menos un número de contacto';
    } else {
      if (form.whatsapp.trim() && !validarTelefono(form.whatsapp)) {
        errors.whatsapp = 'Teléfono de WhatsApp inválido';
        sections.contacto = sections.contacto || 'Corrige el teléfono de WhatsApp';
      }
      if (form.telefono.trim() && !validarTelefono(form.telefono)) {
        errors.telefono = 'Teléfono alternativo inválido';
        sections.contacto = sections.contacto || 'Corrige el teléfono alternativo';
      }
    }
    if (form.servicios.length === 0) {
      sections.servicios = 'Selecciona al menos un servicio';
    }
    if (form.descripcion_corta.trim().length < 10) {
      errors.descripcion_corta = 'La descripción corta debe tener al menos 10 caracteres';
      sections.descripcion = sections.descripcion || 'Completa la descripción corta';
    }
    if (form.precio.trim() !== '') {
      const p = Number(form.precio);
      if (!Number.isFinite(p) || p < 0) {
        errors.precio = 'Precio inválido';
        sections.datos = sections.datos || 'Corrige el precio';
      }
    }

    setFieldErrors(errors);
    setSectionErrors(sections);

    if (Object.keys(errors).length > 0 || Object.keys(sections).length > 0) {
      setActiveSection(Object.keys(sections)[0] || Object.keys(errors)[0]);
      scrollToFirstError();
      return false;
    }
    return true;
  }, [form, validarTelefono, scrollToFirstError]);

  const buildPayload = useCallback((): Record<string, unknown> => {
    return {
      nombre_artistico: form.nombre.trim(),
      edad: form.edad ? Number(form.edad) : null,
      altura: form.altura ? Number(form.altura) : null,
      peso: form.peso ? Number(form.peso) : null,
      medidas: form.medidas.trim(),
      ciudad: form.ciudadNombre.trim(),
      whatsapp: form.whatsapp.trim(),
      telefono: form.telefono.trim(),
      descripcion_corta: form.descripcion_corta.trim(),
      descripcion_larga: form.descripcion_larga.trim(),
      servicios: form.servicios,
      precio: form.precio ? Number(form.precio) : 0,
      foto_principal: form.foto_principal.trim(),
      nacionalidad: form.nacionalidad.trim(),
      etnia: form.etnia.trim(),
      color_ojos: form.color_ojos.trim(),
      color_pelo: form.color_pelo.trim(),
      orientacion: form.orientacion.trim(),
      estilo: form.estilo.trim(),
    };
  }, [form]);

  const handleSave = useCallback(async () => {
    if (!validateForm()) return;
    setSaving(true);
    try {
      const payload = buildPayload();
      let res: Response;
      let json: any;
      if (editing && avisoId) {
        res = await fetch(`${apiBase}/avisos/editar.php`, {
          method: 'PUT',
          headers: headers(),
          body: JSON.stringify({ ...payload, id: avisoId }),
        });
        json = await res.json();
        if (!json.success) throw new Error(json.error || json.message || 'No se pudo actualizar el aviso');
        showToast('Aviso actualizado correctamente', 'success');
        onSave?.(avisoId, json.aviso || payload);
      } else {
        res = await fetch(`${apiBase}/avisos/crear.php`, {
          method: 'POST',
          headers: headers(),
          body: JSON.stringify(payload),
        });
        json = await res.json();
        if (!json.success) throw new Error(json.error || json.message || 'No se pudo crear el aviso');
        const id = json.id ?? json.aviso_id ?? (json.aviso && json.aviso.id);
        if (!id) throw new Error('El servidor no devolvió el ID del aviso');
        showToast('Aviso creado correctamente', 'success');
        onSave?.(Number(id), json.aviso || payload);
      }
      setIsOpen(false);
      onClose?.();
    } catch (err: any) {
      showToast(err.message || 'Error guardando el aviso', 'error');
    } finally {
      setSaving(false);
    }
  }, [editing, avisoId, apiBase, headers, buildPayload, validateForm, onSave, onClose]);

  const handlePortadaChange = useCallback((url: string | null) => {
    setForm((prev) => ({ ...prev, foto_principal: url || '' }));
    setFotoPrincipalError('');
  }, []);

  const seccionTitulo: Record<string, string> = {
    datos: 'Datos del aviso',
    ubicacion: 'Ubicación',
    contacto: 'Contacto',
    caracteristicas: 'Características físicas',
    servicios: 'Servicios',
    descripcion: 'Descripción',
    galeria: 'Galería de fotos',
  };

  const seccionActiva = Object.keys(seccionTitulo).includes(activeSection) ? activeSection : 'datos';

  if (!isOpen) return null;

  const serviciosSeleccionados = new Set(form.servicios);
  const serviciosDisponiblesFiltrados = serviciosDisponibles.filter(
    (s) => !serviciosSeleccionados.has(s.nombre)
  );

  const serviciosAgrupados = Object.entries(GRUPOS_SERVICIOS).map(([grupo, label]) => {
    const items = form.servicios
      .map((nombre) => serviciosDisponibles.find((s) => s.nombre === nombre))
      .filter(Boolean)
      .map((s) => s!);
    return { grupo, label, items };
  }).filter((g) => g.items.length > 0);

  return (
    <>
      <div className="fixed inset-0 z-[60] flex items-center justify-center p-4 md:p-8 bg-black/80 backdrop-blur-sm" onClick={() => setIsOpen(false)}>
        <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-2xl w-full max-w-3xl max-h-[90vh] overflow-hidden flex flex-col" onClick={(e) => e.stopPropagation()}>
          <div className="p-5 border-b border-[#2a2a3e] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div className="flex items-center gap-2">
              <div className="w-8 h-8 rounded-full bg-amber-500/20 flex items-center justify-center text-amber-400 text-xs font-bold">
                {editing ? 'E' : 'N'}
              </div>
              <h2 className="text-white font-semibold text-sm sm:text-base">{editing ? 'Editar aviso' : 'Nuevo aviso'}</h2>
            </div>
            <button
              onClick={() => { setIsOpen(false); onClose?.(); }}
              className="w-8 h-8 rounded-full bg-[#2a2a3e] hover:bg-[#353550] flex items-center justify-center text-gray-300 transition-colors"
            >
              <i className="fas fa-times"></i>
            </button>
          </div>

          <div className="flex-1 overflow-y-auto p-5 sm:p-6 space-y-5">
            {Object.entries(seccionTitulo).map(([key, label]) => (
              <section key={key} id={`seccion-${key}`} className="space-y-3">
                <div className="flex items-center gap-2 px-2 py-1.5 rounded-lg cursor-pointer text-xs font-bold uppercase tracking-wider transition-colors
                  {seccionActiva === key
                    ? 'bg-amber-900/20 text-amber-400 border border-amber-900/30'
                    : 'bg-[#232338]/50 text-gray-400 hover:bg-[#2a2a3e] hover:text-gray-300'}"
                  onClick={() => { setActiveSection(key); document.getElementById(`seccion-${key}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' }); }}
                >
                  {seccionActiva === key ? <i className="fas fa-chevron-down text-[10px]"></i> : <i className="fas fa-chevron-right text-[10px]"></i>}
                  {label}
                  {sectionErrors[key] && <span className="ml-auto text-red-400">{sectionErrors[key]}</span>}
                </div>

                {seccionActiva === key && (
                  <div className="space-y-4">
                    {key === 'datos' && (
                      <>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                          <div>
                            <label className="block text-xs font-medium text-gray-400 mb-1">Nombre artístico *</label>
                            <input
                              ref={firstErrorRef}
                              value={form.nombre}
                              onChange={(e) => { setForm((prev) => ({ ...prev, nombre: e.target.value })); clearFieldError('nombre'); clearSectionError('datos'); }}
                              className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                              placeholder="Ej: Sofia VIP"
                            />
                            {fieldErrors.nombre && <p className="text-xs text-red-400 mt-1">{fieldErrors.nombre}</p>}
                          </div>
                          <div>
                            <label className="block text-xs font-medium text-gray-400 mb-1">Edad *</label>
                            <input
                              type="number"
                              min="18"
                              value={form.edad}
                              onChange={(e) => { setForm((prev) => ({ ...prev, edad: e.target.value })); clearFieldError('edad'); clearSectionError('datos'); }}
                              className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                            />
                            {fieldErrors.edad && <p className="text-xs text-red-400 mt-1">{fieldErrors.edad}</p>}
                          </div>
                          <div className="sm:col-span-2">
                            <label className="block text-xs font-medium text-gray-400 mb-1">Precio (opcional)</label>
                            <input
                              type="number"
                              min="0"
                              step="1000"
                              value={form.precio}
                              onChange={(e) => { setForm((prev) => ({ ...prev, precio: e.target.value })); clearFieldError('precio'); clearSectionError('datos'); }}
                              className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                              placeholder="0"
                            />
                            {fieldErrors.precio && <p className="text-xs text-red-400 mt-1">{fieldErrors.precio}</p>}
                          </div>
                          <div className="sm:col-span-2">
                            <label className="block text-xs font-medium text-gray-400 mb-1">Nacionalidad</label>
                            <input
                              value={form.nacionalidad}
                              onChange={(e) => setForm((prev) => ({ ...prev, nacionalidad: e.target.value }))}
                              className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                              placeholder="Ej: Colombiana"
                            />
                          </div>
                          <div className="sm:col-span-2">
                            <label className="block text-xs font-medium text-gray-400 mb-1">Etnia</label>
                            <input
                              value={form.etnia}
                              onChange={(e) => setForm((prev) => ({ ...prev, etnia: e.target.value }))}
                              className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                              placeholder=""
                            />
                          </div>
                          <div className="sm:col-span-2">
                            <label className="block text-xs font-medium text-gray-400 mb-1">Categoría</label>
                            <input
                              value={form.categoriaNombre}
                              onChange={(e) => setForm((prev) => ({ ...prev, categoriaNombre: e.target.value }))}
                              className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                              placeholder=""
                            />
                          </div>
                        </div>
                      </>
                    )}
                    {key === 'ubicacion' && (
                      <div>
                        <label className="block text-xs font-medium text-gray-400 mb-1">Ciudad *</label>
                        <div className="relative">
                          <SearchAutocomplete
                            options={ciudades}
                            value={form.ciudadNombre}
                            onChange={handleCiudadChange}
                            onSelect={handleCiudadSelect}
                            label="Buscar ciudad"
                            icon="fa-location-dot"
                            itemIcon="fa-map-marker-alt"
                            placeholder="Escribe tu ciudad"
                            error={!!fieldErrors.ciudadNombre}
                            clearable
                          />
                          {fieldErrors.ciudadNombre && <p className="text-xs text-red-400 mt-1">{fieldErrors.ciudadNombre}</p>}
                        </div>
                      </div>
                    )}
                    {key === 'contacto' && (
                      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                          <label className="block text-xs font-medium text-gray-400 mb-1">WhatsApp</label>
                          <input
                            value={form.whatsapp}
                            onChange={handleWhatsAppChange}
                            className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                            placeholder="+56 9 1234 5678"
                          />
                          {fieldErrors.whatsapp && <p className="text-xs text-red-400 mt-1">{fieldErrors.whatsapp}</p>}
                        </div>
                        <div>
                          <label className="block text-xs font-medium text-gray-400 mb-1">Teléfono alternativo</label>
                          <input
                            value={form.telefono}
                            onChange={handleTelefonoChange}
                            className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                            placeholder="+56 2 1234 5678"
                          />
                          {fieldErrors.telefono && <p className="text-xs text-red-400 mt-1">{fieldErrors.telefono}</p>}
                        </div>
                      </div>
                    )}
                    {key === 'caracteristicas' && (
                      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                          <label className="block text-xs font-medium text-gray-400 mb-1">Altura (cm)</label>
                          <input
                            type="number"
                            value={form.altura}
                            onChange={(e) => setForm((prev) => ({ ...prev, altura: e.target.value }))}
                            className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                          />
                        </div>
                        <div>
                          <label className="block text-xs font-medium text-gray-400 mb-1">Peso (kg)</label>
                          <input
                            type="number"
                            value={form.peso}
                            onChange={(e) => setForm((prev) => ({ ...prev, peso: e.target.value }))}
                            className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                          />
                        </div>
                        <div>
                          <label className="block text-xs font-medium text-gray-400 mb-1">Medidas</label>
                          <input
                            value={form.medidas}
                            onChange={(e) => setForm((prev) => ({ ...prev, medidas: e.target.value }))}
                            className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                            placeholder="90-60-90"
                          />
                        </div>
                        <div className="sm:col-span-3">
                          <label className="block text-xs font-medium text-gray-400 mb-1">Color de ojos</label>
                          <input
                            value={form.color_ojos}
                            onChange={(e) => setForm((prev) => ({ ...prev, color_ojos: e.target.value }))}
                            className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                          />
                        </div>
                        <div className="sm:col-span-3">
                          <label className="block text-xs font-medium text-gray-400 mb-1">Color de pelo</label>
                          <input
                            value={form.color_pelo}
                            onChange={(e) => setForm((prev) => ({ ...prev, color_pelo: e.target.value }))}
                            className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                          />
                        </div>
                        <div className="sm:col-span-3">
                          <label className="block text-xs font-medium text-gray-400 mb-1">Orientación</label>
                          <input
                            value={form.orientacion}
                            onChange={(e) => setForm((prev) => ({ ...prev, orientacion: e.target.value }))}
                            className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                          />
                        </div>
                        <div className="sm:col-span-3">
                          <label className="block text-xs font-medium text-gray-400 mb-1">Estilo</label>
                          <input
                            value={form.estilo}
                            onChange={(e) => setForm((prev) => ({ ...prev, estilo: e.target.value }))}
                            className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                          />
                        </div>
                      </div>
                    )}
                    {key === 'servicios' && (
                      <>
                        <div className="space-y-3">
                          {serviciosAgrupados.map((grupo) => (
                            <div key={grupo.grupo} className="space-y-2">
                              <div className="flex items-center justify-between px-2 py-1 rounded bg-[#0f0f1a] border border-[#232338]">
                                <span className="text-xs font-bold text-gray-300 uppercase tracking-wider">{grupo.label}</span>
                                <span className="text-xs text-gray-500">{grupo.items.length}</span>
                              </div>
                              <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2">
                                {grupo.items.map((s) => (
                                  <button
                                    key={s.nombre}
                                    onClick={() => removeService(s.nombre)}
                                    className={`flex items-center gap-2 px-2 py-2 rounded border text-xs font-medium transition-all
                                      ${serviciosSeleccionados.has(s.nombre)
                                        ? 'border-amber-500 bg-amber-900/20 text-amber-400 shadow-[0_0_10px_rgba(245,158,11,0.25)]'
                                        : 'border-[#2a2a3e] bg-[#0f0f1a]/50 text-gray-400 hover:border-[#3a3a52] hover:text-gray-300'}`}
                                  >
                                    <i className={`fas ${s.icono} text-xs`}></i>
                                    <span>{s.nombre}</span>
                                  </button>
                                ))}
                              </div>
                            </div>
                          ))}
                          {sectionErrors.servicios && <p className="text-xs text-red-400">{sectionErrors.servicios}</p>}
                        </div>
                        <div className="mt-3">
                          <label className="block text-xs font-medium text-gray-400 mb-2">Agregar servicio</label>
                          <SearchAutocomplete
                            options={serviciosDisponiblesFiltrados.map((s) => ({ id: s.id, label: s.nombre, subtitle: GRUPOS_SERVICIOS[s.grupo] || s.grupo, color: s.color, icon: s.icono }))}
                            value=""
                            onChange={() => {}}
                            onSelect={(item: any) => {
                              const svc = serviciosDisponibles.find((s) => s.id === item.id);
                              if (svc) addService(svc.nombre);
                            }}
                            label=""
                            icon="fa-plus"
                            itemIcon="fa-tag"
                            placeholder="Buscar servicio..."
                            clearable
                          />
                        </div>
                        <div className="mt-3">
                          <h4 className="text-xs font-bold text-gray-300 uppercase tracking-wider mb-2">Seleccionados</h4>
                          <div className="flex flex-wrap gap-2">
                            {form.servicios.map((nombre) => (
                              <button
                                key={nombre}
                                onClick={() => removeService(nombre)}
                                className="flex items-center gap-2 px-2 py-1.5 rounded border border-[#2a2a3e] bg-[#0f0f1a]/50 text-xs text-gray-300 hover:border-[#3a3a52] transition-colors"
                              >
                                <span>{nombre}</span>
                                <i className="fas fa-times text-[#ef4444]"></i>
                              </button>
                            ))}
                            {form.servicios.length === 0 && <p className="text-xs text-gray-500 italic">Sin servicios seleccionados</p>}
                          </div>
                        </div>
                      </>
                    )}
                    {key === 'descripcion' && (
                      <div className="space-y-3">
                        <div>
                          <label className="block text-xs font-medium text-gray-400 mb-1">Descripción corta *</label>
                          <textarea
                            value={form.descripcion_corta}
                            onChange={(e) => { setForm((prev) => ({ ...prev, descripcion_corta: e.target.value })); clearFieldError('descripcion_corta'); clearSectionError('descripcion'); }}
                            rows="3"
                            className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                            placeholder="Breve presentación para tu aviso..."
                          />
                          {fieldErrors.descripcion_corta && <p className="text-xs text-red-400 mt-1">{fieldErrors.descripcion_corta}</p>}
                        </div>
                        <div>
                          <label className="block text-xs font-medium text-gray-400 mb-1">Descripción larga</label>
                          <textarea
                            value={form.descripcion_larga}
                            onChange={(e) => { setForm((prev) => ({ ...prev, descripcion_larga: e.target.value })); }}
                            rows="6"
                            className="w-full bg-[#0f0f1a] border border-[#2a2a3e] rounded-lg px-3 py-2 text-white text-sm focus:border-amber-500 focus:outline-none transition-colors"
                            placeholder="Detalles adicionales sobre ti y tus servicios..."
                          />
                        </div>
                      </div>
                    )}
                    {key === 'galeria' && (
                      <GaleriaManagerAgencia
                        avisoId={editing ? avisoId! : 0}
                        maxFotos={maxFotos}
                        onPortadaChange={handlePortadaChange}
                      />
                    )}
                  </div>
                )}
              </section>
            ))}

            <div className="pt-4">
              {fotoPrincipalError && <p className="text-xs text-red-400 mb-3">{fotoPrincipalError}</p>}
              <div className="flex flex-col sm:flex-row justify-end gap-3">
                <button
                  onClick={() => { setIsOpen(false); onClose?.(); }}
                  disabled={saving}
                  className="px-5 py-2.5 rounded-lg bg-[#2a2a3e] hover:bg-[#353550] text-gray-300 text-sm font-medium transition-colors disabled:opacity-60"
                >
                  Cancelar
                </button>
                <button
                  onClick={handleSave}
                  disabled={saving}
                  className="px-5 py-2.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-sm font-medium shadow-[0_0_15px_rgba(245,158,11,0.35)] transition-colors disabled:opacity-60 disabled:shadow-none"
                >
                  {saving ? 'Guardando...' : editing ? 'Actualizar aviso' : 'Crear aviso'}
                </button>
              </div>
            </div>
          </div>
        </div>

        <ConfirmModal
          isOpen={!!confirmDeleteService}
          title="Eliminar servicio"
          message={`¿Quieres quitar "${confirmDeleteService}" de los servicios del aviso?`}
          confirmText="Quitar"
          cancelText="Cancelar"
          onConfirm={confirmRemoveService}
          onCancel={() => setConfirmDeleteService(null)}
        />
      </div>
    </>
  );
}
