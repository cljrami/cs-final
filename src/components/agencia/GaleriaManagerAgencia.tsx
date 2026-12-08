import { useState, useRef, useEffect, useCallback } from 'react';
import Sortable from 'sortablejs';
import ConfirmModal from '../ui/ConfirmModal';
import { Skeleton } from '../ui/Skeleton';
import AudioUploader from '../escort/AudioUploader';
import { showToast } from '../ui/Toast';
import '@fancyapps/ui/dist/fancybox/fancybox.css';

interface Foto {
  id: number;
  url: string;
  tipo: 'imagen' | 'video';
  esPortada: number;
  orden: number;
  gif_url?: string | null;
}

interface UploadItem {
  tempId: string;
  name: string;
  tipo: string;
  progress: number;
}

interface Props {
  apiBase?: string;
  tokenKey?: string;
  avisoId?: number;
  maxFotos?: number;
  maxVideos?: number;
  onChange?: (fotos: Foto[]) => void;
  onPortadaChange?: (url: string | null) => void;
}

export default function GaleriaManagerAgencia({
  apiBase = '/api/agencias/avisos',
  tokenKey = 'agencia_token',
  avisoId,
  maxFotos = 5,
  maxVideos = 0,
  onChange,
  onPortadaChange
}: Props) {
  const [fotos, setFotos] = useState<Foto[]>([]);
  const [loading, setLoading] = useState(true);
  const [uploads, setUploads] = useState<UploadItem[]>([]);
  const [draggingId, setDraggingId] = useState<number | null>(null);
  const [dragOverId, setDragOverId] = useState<number | null>(null);
  const [error, setError] = useState('');
  const [successMsg, setSuccessMsg] = useState('');
  const [deleteId, setDeleteId] = useState<number | null>(null);
  const [portadaUrl, setPortadaUrl] = useState<string | null>(null);
  const [maxFotosState, setMaxFotosState] = useState(maxFotos);
  const [maxVideosState, setMaxVideosState] = useState(maxVideos);
  const [permiteAudio, setPermiteAudio] = useState(false);
  const [currentAudioUrl, setCurrentAudioUrl] = useState<string | null>(null);
  const [planError, setPlanError] = useState('');
  const gridRef = useRef<HTMLDivElement>(null);
  const tokenRef = useRef<string>('');

  const esTactil = typeof window !== 'undefined' && ('ontouchstart' in window || navigator.maxTouchPoints > 0);

  let Fancybox: any = null;

  // Mantener el token en un ref para no recrear callbacks en cada render
  useEffect(() => {
    if (typeof window !== 'undefined') {
      tokenRef.current = localStorage.getItem(tokenKey) || '';
      const handler = () => {
        tokenRef.current = localStorage.getItem(tokenKey) || '';
      };
      window.addEventListener('storage', handler);
      return () => window.removeEventListener('storage', handler);
    }
  }, [tokenKey]);

  useEffect(() => {
    if (typeof window !== 'undefined') {
      import('@fancyapps/ui').then((mod: any) => {
        Fancybox = mod.Fancybox || mod.default;
      }).catch(() => {});
    }
  }, []);

  const getAuthHeaders = useCallback((): Record<string, string> => {
    const token = typeof window !== 'undefined' ? localStorage.getItem(tokenKey) || '' : '';
    return {
      Authorization: `Bearer ${token}`
    };
  }, [tokenKey]);

  const fetchPlanStatus = useCallback(async () => {
    if (!avisoId) return;
    try {
      const res = await fetch(`${apiBase.replace('/avisos', '')}/micuenta-status.php`, {
        headers: getAuthHeaders()
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al cargar plan');
      setPermiteAudio(Boolean(data.permite_audio));
      const maxFotosApi = Number(data.max_fotos_por_aviso);
      if (Number.isFinite(maxFotosApi) && maxFotosApi >= 0) setMaxFotosState(maxFotosApi);
      const maxVideosApi = Number(data.max_videos_por_aviso);
      if (Number.isFinite(maxVideosApi) && maxVideosApi >= 0) setMaxVideosState(maxVideosApi);
    } catch (err: any) {
      setPlanError(err.message || 'Error al cargar plan');
    }
  }, [avisoId, apiBase, getAuthHeaders]);

  const fetchAudioPreview = useCallback(async () => {
    if (!avisoId) return;
    try {
      const res = await fetch(`${apiBase}/upload-audio.php?aviso_id=${avisoId}`, {
        headers: getAuthHeaders()
      });
      const data = await res.json();
      if (data.success) {
        setCurrentAudioUrl(data.url ?? null);
      }
    } catch {
      // silencioso: si falla, no hay audio cargado
    }
  }, [avisoId, apiBase, getAuthHeaders]);

  const inferTipo = useCallback((url: string): 'imagen' | 'video' => {
    return /\.(mp4|webm|mov|avi|mkv)$/i.test(url) ? 'video' : 'imagen';
  }, []);

  const fetchFotos = useCallback(async () => {
    if (!avisoId) return;
    setLoading(true);
    try {
      const res = await fetch(`${apiBase}/fotos.php?aviso_id=${avisoId}`, {
        headers: getAuthHeaders()
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al cargar fotos');
      const mapped: Foto[] = (data.fotos || []).map((f: any) => ({
        id: (f as any).id,
        url: (f as any).url,
        tipo: inferTipo((f as any).url),
        esPortada: ((f as any).es_portada ?? 0) === 1 ? 1 : 0,
        orden: (f as any).orden ?? 0,
        gif_url: null
      }));
      setFotos(mapped);
      const portada = mapped.find((f) => f.esPortada === 1) || mapped[0];
      setPortadaUrl(portada?.url ?? null);
      onPortadaChange?.(portada?.url ?? null);
      onChange?.(mapped);
    } catch (err: any) {
      setError(err.message || 'Error al cargar fotos');
    } finally {
      setLoading(false);
    }
  }, [avisoId, apiBase, inferTipo, getAuthHeaders, onPortadaChange, onChange]);

  useEffect(() => {
    if (!avisoId) {
      setFotos([]);
      setLoading(false);
      setPortadaUrl(null);
      onPortadaChange?.(null);
      onChange?.([]);
      setCurrentAudioUrl(null);
      setPermiteAudio(false);
      return;
    }
    fetchFotos();
    fetchPlanStatus();
    fetchAudioPreview();
  }, [avisoId, apiBase, tokenKey, fetchFotos, fetchPlanStatus, fetchAudioPreview]);

  const uploadFile = async (file: File): Promise<void> => {
    const tempId = `upload_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;
    setUploads((prev) => [...prev, { tempId, name: file.name, tipo: 'imagen', progress: 0 }]);

    const allowed: Record<string, string> = {
      'image/jpeg': 'jpg',
      'image/png': 'png',
      'image/gif': 'gif',
      'image/webp': 'webp',
      'image/avif': 'avif'
    };
    const mime = (file as any).type ?? '';
    if (!allowed[mime]) {
      setUploads((prev) => prev.filter((u) => u.tempId !== tempId));
      showToast('Formato de imagen no permitido', 'error');
      return;
    }
    if (file.size > 10 * 1024 * 1024) {
      setUploads((prev) => prev.filter((u) => u.tempId !== tempId));
      showToast('La imagen supera los 10 MB', 'error');
      return;
    }

    const formData = new FormData();
    formData.append('foto', file);
    formData.append('aviso_id', String(avisoId));

    try {
      const xhr = new XMLHttpRequest();
      xhr.open('POST', `${apiBase}/subir-foto.php`);
      xhr.setRequestHeader('Authorization', getAuthHeaders()['Authorization']);

      xhr.upload.onprogress = (e) => {
        if (e.lengthComputable) {
          const pct = Math.round((e.loaded / e.total) * 100);
          setUploads((prev) =>
            prev.map((u) => (u.tempId === tempId ? { ...u, progress: pct } : u))
          );
        }
      };

      const result = await new Promise<any>((resolve, reject) => {
        xhr.onload = () => {
          try {
            resolve(JSON.parse(xhr.responseText));
          } catch {
            reject(new Error('Error del servidor'));
          }
        };
        xhr.onerror = () => reject(new Error('Error de red'));
        xhr.send(formData);
      });

      setUploads((prev) => prev.filter((u) => u.tempId !== tempId));

      if (!result.success) {
        const msg = result.error || 'Error al subir';
        setError(msg);
        showToast(msg, 'error');
        return;
      }

      if (result.duplicados > 0) {
        setError('Foto duplicada ignorada');
        showToast('Foto duplicada ignorada', 'info');
        setTimeout(() => setError(''), 3000);
        return;
      }

      await fetchFotos();
      setSuccessMsg('Foto subida');
      setTimeout(() => setSuccessMsg(''), 2000);
    } catch (err: any) {
      setUploads((prev) => prev.filter((u) => u.tempId !== tempId));
      const msg = err.message || 'Error al subir';
      setError(msg);
      showToast(msg, 'error');
    }
  };

  const fotosReales = fotos.filter((f) => f.tipo === 'imagen');
  const videosReales = fotos.filter((f) => f.tipo === 'video');
  const libreFotos = Math.max(0, maxFotosState - fotosReales.length);
  const libreVideos = maxVideosState > 0 ? Math.max(0, maxVideosState - videosReales.length) : 0;

  const handleFiles = (files: FileList) => {
    if (!avisoId) {
      showToast('Guarda los datos del aviso antes de subir fotos', 'error');
      return;
    }
    const items = Array.from(files);
    const imagenes = items.filter((f) => f.type.startsWith('image/'));
    const invalidos = items.filter((f) => !f.type.startsWith('image/'));
    if (invalidos.length > 0) {
      invalidos.forEach((f) => showToast(`Formato no permitido: ${f.name}`, 'error'));
    }
    if (libreFotos <= 0) {
      showToast('Límite de fotos alcanzado. Actualiza tu plan.', 'error');
      return;
    }
    imagenes.slice(0, libreFotos).forEach((f) => uploadFile(f));
  };

  const setPortada = async (id: number) => {
    try {
      const res = await fetch(`${apiBase}/portada.php`, {
        method: 'POST',
        headers: { ...getAuthHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify({ aviso_id: avisoId, foto_id: id })
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al establecer portada');
      setFotos((prev) =>
        prev.map((f) => ({ ...f, esPortada: f.id === id ? 1 : 0 }))
      );
      const f = fotos.find((x) => x.id === id);
      setPortadaUrl(f?.url ?? null);
      onPortadaChange?.(f?.url ?? null);
      await fetchFotos();
      setSuccessMsg('Portada actualizada');
      setTimeout(() => setSuccessMsg(''), 1500);
    } catch (err: any) {
      setError(err.message || 'Error al establecer portada');
    }
  };

  const confirmEliminar = (id: number) => setDeleteId(id);

  const eliminarFoto = async () => {
    if (deleteId === null) return;
    const id = deleteId;
    setDeleteId(null);
    try {
      const res = await fetch(`${apiBase}/fotos.php?id=${id}`, {
        method: 'DELETE',
        headers: getAuthHeaders()
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || 'Error al eliminar');
      setFotos((prev) => prev.filter((f) => f.id !== id));
      const remaining = fotos.filter((f) => f.id !== id);
      const portada = remaining.find((f) => f.esPortada === 1) || remaining[0];
      setPortadaUrl(portada?.url ?? null);
      onPortadaChange?.(portada?.url ?? null);
      await fetchFotos();
      setSuccessMsg('Foto eliminada');
      setTimeout(() => setSuccessMsg(''), 1500);
    } catch (err: any) {
      setError(err.message || 'Error al eliminar');
    }
  };

  const handleDragStart = (e: React.DragEvent, id: number) => {
    setDraggingId(id);
    e.dataTransfer.effectAllowed = 'move';
  };

  const handleDragOver = (e: React.DragEvent, id: number) => {
    e.preventDefault();
    if (id !== draggingId) setDragOverId(id);
  };

  const handleDragLeave = () => setDragOverId(null);

  const handleDropReorder = async (e: React.DragEvent, targetId: number) => {
    e.preventDefault();
    if (draggingId === null || draggingId === targetId) {
      setDraggingId(null);
      setDragOverId(null);
      return;
    }
    const newFotos = [...fotos];
    const dragIndex = newFotos.findIndex(f => f.id === draggingId);
    const dropIndex = newFotos.findIndex(f => f.id === targetId);
    const [removed] = newFotos.splice(dragIndex, 1);
    newFotos.splice(dropIndex, 0, removed);
    const updated = newFotos.map((f, i) => ({ ...f, orden: i }));
    setFotos(updated);
    setDraggingId(null);
    setDragOverId(null);
  };

  const openFancybox = (index: number) => {
    if (Fancybox && typeof window !== 'undefined') {
      const items = fotos.map(f => ({
        src: f.url,
        type: f.tipo === 'video' ? 'video' : 'image',
        poster: f.gif_url || undefined,
      }));
      Fancybox.show(items, { startIndex: index, Thumbs: false });
    }
  };

  return (
    <div className="space-y-6" onDrop={(e) => e.preventDefault()} onDragOver={(e) => e.preventDefault()}>
      <style>{`
        .sortable-ghost {
          opacity: 0.5;
          transform: scale(0.95) rotate(2deg);
        }
        .sortable-chosen {
          opacity: 0.6;
        }
      `}</style>
      <div className="mb-6">
        <h1 className="text-3xl font-bold text-white flex items-center gap-3">
          <i className="fas fa-images text-red-500"></i>
          Mi Galería
        </h1>
        <p className="text-gray-500 mt-1">Fotos y videos • Arrastra para ordenar</p>
      </div>

      {successMsg && (
        <div className="bg-green-500/10 border border-green-500/30 text-green-400 px-4 py-3 rounded-xl flex items-center gap-2 animate-pulse">
          <i className="fas fa-check-circle"></i>{successMsg}
        </div>
      )}
      {error && (
        <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl flex items-center gap-2">
          <i className="fas fa-exclamation-triangle"></i>{error}
          <button type="button" onClick={() => setError('')} className="ml-auto text-red-400/70 hover:text-red-400">
            <i className="fas fa-times"></i>
          </button>
        </div>
      )}

      {planError && (
        <div className="bg-red-500/10 border border-red-500/30 text-red-400 px-4 py-3 rounded-xl flex items-center gap-2">
          <i className="fas fa-exclamation-triangle"></i>{planError}
          <button type="button" onClick={() => setPlanError('')} className="ml-auto text-red-400/70 hover:text-red-400">
            <i className="fas fa-times"></i>
          </button>
        </div>
      )}

      {!avisoId && (
        <div className="bg-amber-500/5 border border-amber-500/20 rounded-xl p-4 text-center">
          <p className="text-amber-300 text-sm">
            <i className="fas fa-info-circle mr-1"></i> Guarda los datos del aviso para habilitar la galería
          </p>
        </div>
      )}

      {loading && avisoId ? (
        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-4">
          {Array.from({ length: 6 }).map((_, i) => (
            <Skeleton key={i} borderRadius="1rem" />
          ))}
        </div>
      ) : (
        <div>
          <div className="flex items-center justify-between mb-4 flex-wrap gap-3">
            <h3 className="text-white font-medium flex items-center gap-2">
              <i className="fas fa-layer-group text-red-400"></i>
              Galería
            </h3>
            <div className="flex items-center gap-4 text-sm">
              <span className="text-gray-300">
                <i className="fas fa-image text-gray-500 mr-1.5"></i>
                {fotosReales.length} / {maxFotosState} fotos
              </span>
              <span className="text-gray-300">
                <i className="fas fa-video text-gray-500 mr-1.5"></i>
                {videosReales.length} / {maxVideosState || 0} videos
              </span>
            </div>
          </div>

          <div ref={gridRef} className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-4">
            {uploads.map((u) => (
              <div key={u.tempId} className="relative aspect-3/4 rounded-2xl overflow-hidden bg-gray-800/80 border border-gray-700/50">
                <div className="absolute inset-0 flex flex-col items-center justify-center gap-3">
                  <i className={`fas ${u.tipo === 'video' ? 'fa-video' : 'fa-image'} text-gray-500 text-2xl`}></i>
                  <p className="text-gray-500 text-xs text-center px-2 truncate max-w-full">{u.name}</p>
                  <div className="w-4/5 bg-gray-700 rounded-full h-1.5 overflow-hidden">
                    <div
                      className="h-full bg-red-500 rounded-full transition-all duration-300"
                      style={{ width: `${u.progress}%` }}
                    />
                  </div>
                  <span className="text-gray-400 text-xs">{u.progress}%</span>
                </div>
              </div>
            ))}

            {fotos.map((foto, index) => (
              <div
                key={foto.id}
                data-foto-id={foto.id}
                {...(!esTactil ? {
                  draggable: true,
                  onDragStart: (e) => handleDragStart(e, foto.id),
                  onDragOver: (e) => handleDragOver(e, foto.id),
                  onDragLeave: handleDragLeave,
                  onDrop: (e) => handleDropReorder(e, foto.id)
                } : {})}
                className={`foto-card relative aspect-3/4 rounded-2xl overflow-hidden group transition-all duration-300 ${
                  !esTactil ? 'cursor-move' : 'cursor-default'
                } ${!esTactil && draggingId === foto.id ? 'opacity-50 scale-95 rotate-2' : ''
                } ${!esTactil && dragOverId === foto.id && dragOverId !== draggingId ? 'scale-105 ring-2 ring-red-500' : ''} ${
                  foto.esPortada ? 'ring-2 ring-yellow-500' : ''
                }`}
              >
                {foto.tipo === 'video' ? (
                  <div className="relative w-full h-full cursor-pointer" onClick={() => openFancybox(index)}>
                    {foto.gif_url ? (
                      <img src={foto.gif_url} alt="" className="w-full h-full object-cover" />
                    ) : (
                      <div className="w-full h-full bg-gray-800 flex items-center justify-center">
                        <i className="fas fa-play-circle text-white text-5xl opacity-60"></i>
                      </div>
                    )}
                    <div className="absolute inset-0 flex items-center justify-center pointer-events-none">
                      <i className="fas fa-play-circle text-white text-5xl drop-shadow-lg opacity-80"></i>
                    </div>
                  </div>
                ) : (
                  <img
                    src={foto.url}
                    alt=""
                    className="w-full h-full object-cover cursor-pointer"
                    onClick={() => openFancybox(index)}
                  />
                )}

                {foto.tipo === 'video' && (
                  <div className="absolute top-3 left-3 bg-black/60 backdrop-blur-sm rounded-full px-2.5 py-1 flex items-center gap-1.5">
                    <i className="fas fa-video text-red-400 text-xs"></i>
                    <span className="text-white text-xs">Video</span>
                  </div>
                )}

                <div className={`absolute inset-0 bg-linear-to-t from-black/80 via-transparent to-transparent transition-opacity duration-300 ${
                  esTactil ? 'opacity-100' : 'opacity-0 group-hover:opacity-100'
                }`}>
                  <div className="absolute bottom-0 left-0 right-0 p-3 flex items-center justify-between">
                    <button
                      type="button"
                      onClick={(e) => { e.stopPropagation(); setPortada(foto.id); }}
                      className={`w-9 h-9 rounded-full flex items-center justify-center transition-all ${
                        foto.esPortada
                          ? 'bg-yellow-500 text-black'
                          : 'bg-white/20 hover:bg-yellow-500/80 text-white hover:text-black'
                      }`}
                      title={foto.esPortada ? 'Portada actual' : 'Establecer como portada'}
                    >
                      <i className={`fas ${foto.esPortada ? 'fa-star' : 'fa-regular fa-star'}`}></i>
                    </button>
                    <button
                      type="button"
                      onClick={(e) => { e.stopPropagation(); confirmEliminar(foto.id); }}
                      className="w-9 h-9 rounded-full bg-red-500/80 hover:bg-red-500 text-white flex items-center justify-center transition-all"
                      title="Eliminar"
                    >
                      <i className="fas fa-trash-alt text-sm"></i>
                    </button>
                  </div>
                  {foto.esPortada ? (
                    <div className="absolute top-3 right-3 bg-yellow-500 text-black text-xs font-bold px-2.5 py-1 rounded-full flex items-center gap-1">
                      <i className="fas fa-star text-[10px]"></i>
                      PORTADA
                    </div>
                  ) : null}
                  <div className="absolute top-3 right-3 w-7 h-7 bg-black/50 backdrop-blur-sm rounded-full flex items-center justify-center text-white text-xs font-medium">
                    {foto.orden + 1}
                  </div>
                </div>
              </div>
            ))}

            {libreFotos > 0 && avisoId && (
              <label
                className="relative aspect-3/4 rounded-2xl border-2 border-dashed border-gray-700 hover:border-red-500/60 hover:bg-red-500/5 transition-all duration-300 flex flex-col items-center justify-center gap-2 group cursor-pointer"
                aria-label="Agregar fotos"
              >
                <input
                  type="file"
                  multiple
                  accept="image/jpeg,image/png,image/webp,image/avif,image/gif"
                  onChange={(e) => {
                    if (e.target.files?.length) handleFiles(e.target.files);
                    e.target.value = '';
                  }}
                  className="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10"
                />
                <div className="w-14 h-14 rounded-full bg-gray-800 group-hover:bg-red-500/20 flex items-center justify-center group-hover:scale-110 transition-all pointer-events-none">
                  <i className="fas fa-plus text-gray-500 group-hover:text-red-400 text-2xl transition-colors"></i>
                </div>
                <span className="text-gray-500 group-hover:text-gray-300 text-sm font-medium transition-colors pointer-events-none">Agregar</span>
                <span className="text-gray-600 text-xs pointer-events-none">
                  {libreFotos} foto{libreFotos === 1 ? '' : 's'} · {maxVideosState > 0 ? `${libreVideos} video${libreVideos === 1 ? '' : 's'}` : 'sin videos'}
                </span>
              </label>
            )}
          </div>

          {fotos.length === 0 && uploads.length === 0 && avisoId && (
            <div className="flex flex-col items-center justify-center py-20 text-gray-500">
              <i className="fas fa-images text-6xl mb-4 opacity-20"></i>
              <p className="text-lg">Tu galería está vacía</p>
              <p className="text-sm mt-1">Agrega fotos y videos para mostrar tu perfil</p>
            </div>
          )}
        </div>
      )}

      <ConfirmModal
        isOpen={deleteId !== null}
        title="Eliminar"
        message="Eliminar este archivo permanentemente?"
        confirmText="Eliminar"
        cancelText="Cancelar"
        variant="danger"
        onConfirm={eliminarFoto}
        onCancel={() => setDeleteId(null)}
      />

      {permiteAudio && (
        <AudioUploader
          currentAudioUrl={currentAudioUrl}
          onAudioUpdate={(url) => {
            setCurrentAudioUrl(url);
            if (!url) fetchAudioPreview();
          }}
          tokenKey={tokenKey}
          apiBase={apiBase}
        />
      )}
      {!permiteAudio && (
        <div className="mt-2 text-xs text-red-400/80 bg-red-500/5 border border-red-500/20 rounded-lg px-3 py-2 flex items-start gap-2">
          <i className="fas fa-ban mt-0.5 flex-shrink-0" />
          <span>Este plan no incluye audio de presentación. Contrata un plan que lo permita en <a href="/micuenta/mi-plan" className="text-red-300 underline decoration-red-400/50">Mi Plan</a>.</span>
        </div>
      )}
    </div>
  );
}
