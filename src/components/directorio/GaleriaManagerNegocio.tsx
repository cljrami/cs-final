import { useState, useRef, useEffect, useCallback } from 'react';
import ConfirmModal from '../ui/ConfirmModal';
import { Skeleton } from '../ui/Skeleton';
import { showToast } from '../ui/Toast';
import { videoSrcToGif } from '../../lib/gifUtils';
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

export default function GaleriaManagerNegocio({
  apiBase = '/api/directorio',
  tokenKey = 'negocio_token',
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
  const [planError, setPlanError] = useState('');
  const [planBloqueado, setPlanBloqueado] = useState(false);
  const [avisoIdLocal, setAvisoIdLocal] = useState<number | null>(null);
  const gridRef = useRef<HTMLDivElement>(null);
  const tokenRef = useRef<string>('');

  const esTactil = typeof window !== 'undefined' && ('ontouchstart' in window || navigator.maxTouchPoints > 0);
  const fancyboxRef = useRef<any>(null);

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
        fancyboxRef.current = mod.Fancybox || mod.default;
      }).catch(() => {});
    }
  }, []);

  const getAuthHeaders = useCallback((): Record<string, string> => {
    const token = typeof window !== 'undefined' ? localStorage.getItem(tokenKey) || '' : '';
    return { Authorization: `Bearer ${token}` };
  }, [tokenKey]);

  const fetchPlanGating = useCallback(async () => {
    try {
      const res = await fetch(`${apiBase}/mi-plan.php`, {
        headers: getAuthHeaders()
      });
      const data = await res.json();
      if (data.success) {
        setPlanBloqueado(data.puede_gestionar_anuncio !== true);
        const maxFotosApi = Number(data.max_fotos_por_aviso);
        if (Number.isFinite(maxFotosApi) && maxFotosApi >= 0) setMaxFotosState(maxFotosApi);
        const maxVideosApi = Number(data.max_videos_por_aviso);
        if (Number.isFinite(maxVideosApi) && maxVideosApi >= 0) setMaxVideosState(maxVideosApi);
      }
    } catch {
      setPlanBloqueado(true);
    }
  }, [apiBase, getAuthHeaders]);

  const fetchFotos = useCallback(async () => {
    const id = avisoId ?? avisoIdLocal;
    if (!id) return;
    try {
      setLoading(true);
      const res = await fetch(`${apiBase}/fotos.php?aviso_id=${id}`, {
        headers: getAuthHeaders()
      });
      const data = await res.json();
      if (data.success) {
        const mapped: Foto[] = (data.fotos || []).map((f: any) => ({
          ...f,
          esPortada: ((f.es_portada ?? f.esPortada ?? 0) === 1 ? 1 : 0),
        }));
        setFotos(mapped);
        const portada = mapped.find((f) => f.esPortada === 1) || mapped[0];
        setPortadaUrl(portada?.url ?? null);
        if (onPortadaChange) onPortadaChange(portada?.url ?? null);
      }
    } catch (e) {
      setError('Error al cargar fotos');
    } finally {
      setLoading(false);
    }
  }, [avisoId, avisoIdLocal, apiBase, getAuthHeaders, onPortadaChange]);

  useEffect(() => {
    const id = avisoId ?? avisoIdLocal;
    if (id) {
      fetchFotos();
      fetchPlanGating();
    }
  }, [avisoId, avisoIdLocal, apiBase, fetchFotos, fetchPlanGating]);

  useEffect(() => {
    if (avisoId || avisoIdLocal) return;
    (async () => {
      try {
        const res = await fetch(`${apiBase}/anuncio-mio.php`, {
          headers: getAuthHeaders()
        });
        const data = await res.json();
        if (data.success && data.anuncio) {
          setAvisoIdLocal(data.anuncio.id);
        }
      } catch (e) {
        setError('No se pudo cargar el anuncio');
      }
    })();
  }, [avisoId, avisoIdLocal, apiBase, getAuthHeaders]);

  const uploadGifPreview = useCallback(async (blob: Blob, fotoId: number, avisoId: number): Promise<string | null> => {
    const type = blob.type || 'image/gif';
    const ext = type.includes('webp') ? 'webp' : type.includes('jpeg') ? 'jpg' : 'gif';
    const file = new File([blob], `preview_${fotoId}.${ext}`, { type });

    const formData = new FormData();
    formData.append('gif_portada', file);
    formData.append('foto_id', String(fotoId));
    formData.append('aviso_id', String(avisoId));

    const res = await fetch(`${apiBase}/subir-gif.php`, {
      method: 'POST',
      headers: getAuthHeaders(),
      body: formData,
    });
    const data = await res.json();
    if (!res.ok || !data.success) {
      throw new Error(data.error || 'No se pudo guardar la vista previa del video');
    }
    return data.url || null;
  }, [apiBase, getAuthHeaders]);

  const subirArchivo = useCallback((archivo: File, tempId: string, id: number, esVideo: boolean): Promise<void> => {
    return new Promise((resolve) => {
      const datos = new FormData();
      datos.append('foto', archivo);
      datos.append('aviso_id', String(id));

      const quitarUpload = () => setUploads((prev) => prev.filter((u) => u.tempId !== tempId));
      const xhr = new XMLHttpRequest();
      xhr.open('POST', `${apiBase}/subir-foto.php`);
      xhr.setRequestHeader('Authorization', `Bearer ${tokenRef.current}`);

      xhr.upload.onprogress = (evento) => {
        if (evento.lengthComputable) {
          setUploads((prev) => prev.map((u) => u.tempId === tempId ? { ...u, progress: Math.round((evento.loaded / evento.total) * 100) } : u));
        }
      };

      xhr.onload = async () => {
        try {
          const res = JSON.parse(xhr.responseText);
          if (!res.success) {
            quitarUpload();
            const msg = res.error || (esVideo ? 'Error al subir el video' : 'Error al subir la imagen');
            setError(msg);
            showToast(msg, 'error');
            resolve();
            return;
          }

          await fetchFotos();

          const esVideoSubido = res.tipo === 'video' || esVideo;
          if (esVideoSubido && res.id && res.url) {
            setUploads((prev) => prev.map((u) => u.tempId === tempId ? { ...u, name: 'Generando vista previa...', progress: 0 } : u));
            try {
              const gifResult = await videoSrcToGif(res.url, 'preview.gif', {
                onProgress: (pct) => setUploads((prev) => prev.map((u) => u.tempId === tempId ? { ...u, progress: Math.max(1, Math.min(99, pct)) } : u))
              });
              try {
                await uploadGifPreview(gifResult.blob, Number(res.id), id);
              } finally {
                setTimeout(() => URL.revokeObjectURL(gifResult.url), 5000);
              }
              await fetchFotos();
            } catch (previewError) {
              console.error('Error generando vista previa del video', previewError);
              showToast('El video se subió, pero no se pudo generar la vista previa', 'info');
            }
          }

          quitarUpload();
          setSuccessMsg(esVideoSubido ? 'Video subido correctamente' : 'Foto subida correctamente');
          setTimeout(() => setSuccessMsg(''), 2500);
          resolve();
        } catch {
          quitarUpload();
          setError('Error de respuesta del servidor');
          showToast('Error de respuesta del servidor', 'error');
          resolve();
        }
      };

      xhr.onerror = () => {
        quitarUpload();
        setError('Error de conexión al subir');
        showToast('Error de conexión al subir', 'error');
        resolve();
      };

      xhr.send(datos);
    });
  }, [apiBase, fetchFotos, uploadGifPreview]);

  const handleFiles = useCallback(async (files: FileList | File[]) => {
    if (planBloqueado) return;
    const id = avisoId ?? avisoIdLocal;
    if (!id) {
      showToast('Primero guarda tu anuncio para subir archivos', 'error');
      return;
    }

    const MAX_MB = 10;
    const items = Array.from(files ?? []);
    const imagenes = items.filter((archivo) => archivo.type.startsWith('image/'));
    const videos = items.filter((archivo) => archivo.type.startsWith('video/'));
    const invalidos = items.filter((archivo) => !archivo.type.startsWith('image/') && !archivo.type.startsWith('video/'));

    invalidos.forEach((archivo) => showToast(`Formato no permitido: ${archivo.name}`, 'error'));

    const fotosActuales = fotos.filter((f) => f.tipo !== 'video').length;
    const videosActuales = fotos.filter((f) => f.tipo === 'video').length;
    const libreFotos = Math.max(0, maxFotosState - fotosActuales);
    const libreVideos = Math.max(0, maxVideosState - videosActuales);

    const fotosValidas: File[] = [];
    if (imagenes.length > 0) {
      if (maxFotosState <= 0 || libreFotos <= 0) {
        const msg = maxFotosState <= 0
          ? 'Tu plan no incluye fotos.'
          : `Límite de ${maxFotosState} fotos alcanzado. Actualiza tu plan.`;
        showToast(msg, 'error');
      } else {
        imagenes.slice(0, libreFotos).forEach((archivo) => {
          if (archivo.size > MAX_MB * 1024 * 1024) {
            showToast(`La imagen supera los ${MAX_MB} MB: ${archivo.name}`, 'error');
          } else {
            fotosValidas.push(archivo);
          }
        });
        if (imagenes.length > libreFotos) {
          showToast(`Solo puedes subir ${libreFotos} foto(s) más (límite de ${maxFotosState}).`, 'error');
        }
      }
    }

    const videosValidos: File[] = [];
    if (videos.length > 0) {
      if (maxVideosState <= 0) {
        showToast('Tu plan no incluye videos.', 'error');
      } else if (libreVideos <= 0) {
        showToast(`Límite de ${maxVideosState} videos alcanzado. Actualiza tu plan.`, 'error');
      } else {
        videos.slice(0, libreVideos).forEach((archivo) => {
          if (archivo.size > MAX_MB * 1024 * 1024) {
            showToast(`El video supera los ${MAX_MB} MB: ${archivo.name}`, 'error');
          } else {
            videosValidos.push(archivo);
          }
        });
        if (videos.length > libreVideos) {
          showToast(`Solo puedes subir ${libreVideos} video(s) más (límite de ${maxVideosState}).`, 'error');
        }
      }
    }

    const pendientes = [...fotosValidas, ...videosValidos].map((archivo) => ({
      tempId: `temp-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
      archivo
    }));

    if (!pendientes.length) return;

    setUploads((prev) => [
      ...prev,
      ...pendientes.map(({ tempId, archivo }) => ({
        tempId,
        name: archivo.name,
        tipo: archivo.type,
        progress: 0
      }))
    ]);

    const fotosPendientes = pendientes.filter(({ archivo }) => !archivo.type.startsWith('video/'));
    const videosPendientes = pendientes.filter(({ archivo }) => archivo.type.startsWith('video/'));

    fotosPendientes.forEach(({ tempId, archivo }) => {
      void subirArchivo(archivo, tempId, id, false);
    });

    for (const { tempId, archivo } of videosPendientes) {
      await subirArchivo(archivo, tempId, id, true);
    }
  }, [avisoId, avisoIdLocal, apiBase, tokenRef, planBloqueado, maxFotosState, maxVideosState, fotos, subirArchivo]);

  const setPortada = useCallback(async (fotoId: number) => {
    if (planBloqueado) return;
    const id = avisoId ?? avisoIdLocal;
    if (!id) return;
    try {
      const res = await fetch(`${apiBase}/portada.php`, {
        method: 'POST',
        headers: { ...getAuthHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify({ aviso_id: id, foto_id: fotoId })
      });
      const data = await res.json();
      if (!data.success) {
        const msg = data.error || 'Error al establecer portada';
        setError(msg);
        showToast(msg, 'error');
        return;
      }
      setFotos((prev) => prev.map((f) => ({ ...f, esPortada: f.id === fotoId ? 1 : 0 })));
      setPortadaUrl(data.url || null);
      if (onPortadaChange) onPortadaChange(data.url || null);
      showToast('Portada actualizada', 'success');
      setSuccessMsg('Portada actualizada');
      setTimeout(() => setSuccessMsg(''), 2500);
    } catch (e) {
      setError('Error al establecer portada');
      showToast('Error al establecer portada', 'error');
    }
  }, [avisoId, avisoIdLocal, apiBase, getAuthHeaders, onPortadaChange]);

  const confirmEliminar = (id: number) => {
    setDeleteId(id);
  };

  const eliminarFoto = async () => {
    if (planBloqueado) return;
    if (!deleteId) return;
    try {
      const res = await fetch(`${apiBase}/fotos.php?id=${deleteId}`, {
        method: 'DELETE',
        headers: getAuthHeaders()
      });
      const data = await res.json();
      if (data.success) {
        await fetchFotos();
        setDeleteId(null);
      } else {
        const msg = data.error || 'Error al eliminar';
        setError(msg);
        showToast(msg, 'error');
      }
    } catch {
      setError('Error de conexión');
      showToast('Error de conexión', 'error');
    }
  };

  const openFancybox = (index: number) => {
    if (!fancyboxRef.current) return;
    fancyboxRef.current.show([
      ...(fotos || []).map((f) => ({
        src: f.url,
        type: f.tipo === 'video' ? 'video' : 'image',
        poster: f.gif_url || undefined,
        opts: { caption: f.tipo === 'video' ? 'Video' : '' }
      }))
    ], { startIndex: index });
  };

  const handleDragStart = (e: React.DragEvent, id: number) => {
    setDraggingId(id);
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', String(id));
  };

  const handleDragOver = (e: React.DragEvent, id: number) => {
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    setDragOverId(id);
  };

  const handleDragLeave = () => {
    setDragOverId(null);
  };

  const handleDropReorder = (e: React.DragEvent, id: number) => {
    e.preventDefault();
    setDragOverId(null);
    if (draggingId === id) return;
    const newOrder = [...fotos];
    const fromIndex = newOrder.findIndex((f) => f.id === draggingId);
    const toIndex = newOrder.findIndex((f) => f.id === id);
    if (fromIndex === -1 || toIndex === -1) return;
    const [moved] = newOrder.splice(fromIndex, 1);
    newOrder.splice(toIndex, 0, moved);
    setFotos(newOrder);
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="mb-6">
        <h1 className="text-3xl font-bold text-white flex items-center gap-3">
          <i className="fas fa-images text-red-500"></i>
          Mi Galería
        </h1>
        <p className="text-gray-500 mt-1">Fotos y videos • Arrastra para ordenar</p>
      </div>

      {successMsg && (
        <div className="bg-green-500/10 border border-green-500/30 text-green-400 px-4 py-3 rounded-xl flex items-center gap-2">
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

      {planBloqueado && (
        <div className="bg-amber-500/10 border border-amber-500/30 rounded-2xl p-6 text-center">
          <div className="w-12 h-12 mx-auto mb-4 rounded-full bg-amber-500/20 flex items-center justify-center">
            <i className="fas fa-lock text-amber-400 text-xl" />
          </div>
          <h3 className="text-lg font-bold text-white mb-2">Galería bloqueada</h3>
          <p className="text-gray-400 text-sm mb-4">
            Tu plan aún no ha sido aprobado. Selecciona un plan y sube el comprobante en <a href="/directorio/mi-plan" className="text-amber-400 hover:underline">Mi Plan</a> para poder gestionar tus fotos.
          </p>
        </div>
      )}

      {/* Upload progress */}
      {uploads.length > 0 && (
        <div className="bg-[#1a1a2e] border border-[#2a2a3e] rounded-xl p-4 space-y-3">
          <div className="flex justify-between mb-2">
            <span className="text-sm text-gray-400">Subiendo archivos</span>
            <span className="text-sm text-white">{uploads.length}</span>
          </div>
          {uploads.map((u) => (
            <div key={u.tempId} className="mb-2">
              <div className="flex items-center justify-between text-sm">
                <span className="text-gray-300 truncate max-w-[200px]">{u.name}</span>
                <span className="text-gray-400 text-xs">{u.progress}%</span>
              </div>
              <div className="w-full bg-gray-700 rounded-full h-1.5 mt-1">
                <div
                  className="h-full bg-red-500 rounded-full transition-all duration-300"
                  style={{ width: `${u.progress}%` }}
                />
              </div>
            </div>
          ))}
        </div>
      )}

      {/* Photos grid */}
      <div className="flex items-center justify-between mb-4 flex-wrap gap-3">
        <h3 className="text-white font-medium flex items-center gap-2">
          <i className="fas fa-layer-group text-red-400"></i>
          Galería
        </h3>
        <div className="flex items-center gap-4 text-sm">
          <span className="text-gray-300">
            <i className="fas fa-image text-gray-500 mr-1.5"></i>
            {fotos.filter((f) => f.tipo !== 'video').length} / {maxFotosState} fotos
          </span>
          <span className="text-gray-300">
            <i className="fas fa-video text-gray-500 mr-1.5"></i>
            {fotos.filter((f) => f.tipo === 'video').length} / {maxVideosState || 0} videos
          </span>
        </div>
      </div>

      <div ref={gridRef} className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-4">
        {fotos.map((foto) => (
          <div
            key={foto.id}
            data-foto-id={foto.id}
            className={`relative aspect-3/4 rounded-2xl overflow-hidden group transition-all duration-300 ${
              !esTactil ? 'cursor-move' : 'cursor-default'
            } ${!esTactil && draggingId === foto.id ? 'opacity-50 scale-95 rotate-2' : ''}
            ${!esTactil && dragOverId === foto.id && dragOverId !== draggingId ? 'scale-105 ring-2 ring-red-500' : ''}
            ${foto.esPortada ? 'ring-2 ring-yellow-500' : ''}`}
            draggable={!esTactil}
            onDragStart={(e) => handleDragStart(e, foto.id)}
            onDragOver={(e) => handleDragOver(e, foto.id)}
            onDragLeave={handleDragLeave}
            onDrop={(e) => handleDropReorder(e, foto.id)}
            onClick={() => openFancybox(fotos.indexOf(foto))}
          >
            {foto.tipo === 'video' ? (
              <div className="relative w-full h-full cursor-pointer" onClick={() => openFancybox(fotos.indexOf(foto))}>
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
                <div className="absolute top-3 left-3 bg-black/60 backdrop-blur-sm rounded-full px-2.5 py-1 flex items-center gap-1.5">
                  <i className="fas fa-video text-red-400 text-xs"></i>
                  <span className="text-white text-xs">Video</span>
                </div>
              </div>
            ) : (
              <img
                src={foto.url}
                alt=""
                className="w-full h-full object-cover cursor-pointer"
                onClick={() => openFancybox(fotos.indexOf(foto))}
              />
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
                <div className="absolute top-3 left-3 bg-yellow-500 text-black text-xs font-bold px-2.5 py-1 rounded-full flex items-center gap-1">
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
        
        {/* Upload slot */}
        {!planBloqueado && (avisoId ?? avisoIdLocal) && (
          <label
            className="relative aspect-3/4 rounded-2xl border-2 border-dashed border-gray-700 hover:border-red-500/60 hover:bg-red-500/5 transition-all duration-300 flex flex-col items-center justify-center gap-2 group cursor-pointer"
            aria-label="Subir foto o video"
          >
            <input
              type="file"
              multiple
              accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime"
              onChange={(e) => {
                if (e.target.files?.length) void handleFiles(e.target.files);
                e.target.value = '';
              }}
              className="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10"
            />
            <div className="w-14 h-14 rounded-full bg-gray-800 group-hover:bg-red-500/20 flex items-center justify-center group-hover:scale-110 transition-all pointer-events-none">
              <i className="fas fa-plus text-gray-500 group-hover:text-red-400 text-2xl transition-colors"></i>
            </div>
            <span className="text-gray-500 group-hover:text-gray-300 text-sm font-medium pointer-events-none text-center px-2">Subir foto o video</span>
          </label>
        )}
      </div>

      {/* Empty state */}
      {fotos.length === 0 && uploads.length === 0 && !loading && (
        <div className="flex flex-col items-center justify-center py-20 text-center">
          <div className="w-16 h-16 rounded-full bg-[#1a1a2e] flex items-center justify-center text-red-400 text-4xl mb-4">
            <i className="fas fa-images" />
          </div>
          <h3 className="text-lg font-bold text-white mb-2">
            {planBloqueado ? 'Galería bloqueada' : 'No hay archivos aún'}
          </h3>
          <p className="text-gray-400 text-sm">
            {planBloqueado
              ? 'Tu plan aún no ha sido aprobado. Ve a Mi Plan para seleccionar un plan y subir el comprobante.'
              : 'Sube tus primeras fotos o videos para mostrar tu negocio'}
          </p>
        </div>
      )}

      {/* Delete confirmation modal */}
      <ConfirmModal
        isOpen={deleteId !== null}
        title="Eliminar foto"
        message="¿Eliminar esta foto permanentemente?"
        confirmText="Eliminar"
        cancelText="Cancelar"
        variant="danger"
        onConfirm={eliminarFoto}
        onCancel={() => setDeleteId(null)}
      />
    </div>
  );
}
