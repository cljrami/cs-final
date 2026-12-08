import { useCallback, useEffect, useRef, useState } from 'react';

interface ImageDropzoneProps {
  value?: string | null;
  onChange: (url: string) => void;
  onUpload?: (file: File, onProgress: (pct: number) => void) => Promise<string>;
  label?: string;
  help?: string;
  maxSizeMB?: number;
  disabled?: boolean;
}

export default function ImageDropzone({
  value,
  onChange,
  onUpload,
  label = 'Foto / logo del negocio',
  help,
  maxSizeMB = 5,
  disabled = false,
}: ImageDropzoneProps) {
  const [dragActive, setDragActive] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [progress, setProgress] = useState(0);
  const [error, setError] = useState('');
  const [localPreview, setLocalPreview] = useState<string | null>(null);
  const fileInput = useRef<HTMLInputElement>(null);

  const preview = localPreview || value || '';

  const validarArchivo = useCallback((file: File): string | null => {
    const permitidos = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    if (!file.type.startsWith('image/') || !permitidos.includes(file.type)) {
      return 'Formato no permitido (JPG, PNG, GIF o WEBP)';
    }
    if (file.size > maxSizeMB * 1024 * 1024) {
      return `Máximo ${maxSizeMB}MB`;
    }
    return null;
  }, [maxSizeMB]);

  const handleFiles = useCallback((files: FileList | File[]) => {
    const lista = Array.from(files ?? []).filter((archivo) => archivo.type.startsWith('image/'));
    if (!lista.length) {
      setError('Selecciona una imagen válida');
      return;
    }
    const archivo = lista[0];
    const err = validarArchivo(archivo);
    if (err) {
      setError(err);
      return;
    }
    const url = URL.createObjectURL(archivo);
    setLocalPreview(url);
    setError('');
    setUploading(true);
    setProgress(0);
    if (!onUpload) {
      setUploading(false);
      setProgress(0);
      URL.revokeObjectURL(url);
      return;
    }
    onUpload(archivo, (pct) => setProgress(pct))
      .then((resolvedUrl) => {
        setUploading(false);
        setProgress(0);
        URL.revokeObjectURL(url);
        setLocalPreview(null);
        onChange(resolvedUrl);
      })
      .catch((mensaje) => {
        setUploading(false);
        setProgress(0);
        setError(mensaje || 'No se pudo subir la imagen');
      });
  }, [onUpload, validarArchivo]);

  useEffect(() => {
    return () => {
      if (localPreview) URL.revokeObjectURL(localPreview);
    };
  }, [localPreview]);

  const abrirSelector = () => {
    if (!disabled && fileInput.current) fileInput.current.click();
  };

  const quitar = () => {
    setLocalPreview(null);
    if (value) onChange('');
  };

  return (
    <div className="space-y-2">
      <label className="block text-gray-400 text-sm mb-1">{label}</label>
      <div
        className={`relative aspect-[4/3] rounded-2xl border-2 border-dashed ${disabled ? 'border-gray-700 bg-[#0a0a0f]' : 'border-negocio-border bg-[#0a0a0f] hover:border-red-500/60 hover:bg-[#0a0a0f]/80 transition-colors cursor-pointer'} overflow-hidden`}
        onDragOver={(e) => { if (!disabled) { e.preventDefault(); setDragActive(true); } }}
        onDragLeave={() => { if (!disabled) setDragActive(false); }}
        onDrop={(e) => { if (!disabled) { e.preventDefault(); setDragActive(false); handleFiles(e.dataTransfer.files); } }}
        onClick={abrirSelector}
      >
        {preview ? (
          <>
            <img src={preview} alt={label} className="absolute inset-0 w-full h-full object-cover" />
            <div className="absolute inset-0 bg-black/20 flex items-center justify-center group-hover:bg-black/40 transition-colors">
              <button
                type="button"
                onClick={(e) => { e.stopPropagation(); quitar(); }}
                className="absolute top-2 right-2 w-8 h-8 rounded-full bg-red-500/90 flex items-center justify-center text-white text-xs hover:bg-red-500 transition-colors"
                title="Quitar"
              >
                <i className="fas fa-times" />
              </button>
              <button
                type="button"
                onClick={abrirSelector}
                className="absolute top-2 right-10 w-8 h-8 rounded-full bg-red-500/90 flex items-center justify-center text-white text-xs hover:bg-red-500 transition-colors"
                title="Editar"
              >
                <i className="fas fa-image" />
              </button>
            </div>
          </>
        ) : (
          <div className="flex flex-col items-center justify-center h-full px-4 text-center">
            <div className="w-12 h-12 rounded-xl bg-red-500/10 border border-red-500/20 flex items-center justify-center text-red-400 text-xl">
              <i className="fas fa-cloud-upload-alt" />
            </div>
            <p className="text-red-400 text-sm font-semibold mt-3">{disabled ? 'Sesión requerida' : 'Subir foto'}</p>
            {help && <p className="text-gray-500 text-xs mt-1">{help}</p>}
          </div>
        )}
        {uploading && (
          <div className="absolute inset-0 bg-black/40 flex flex-col items-center justify-center text-white text-sm font-semibold">
            <div className="w-12 h-12 rounded-full border-4 border-red-500/30 border-t-red-500 animate-spin mb-2"></div>
            <div className="w-1/2 bg-red-500/20 rounded-full h-1.5 overflow-hidden">
              <div className="h-full bg-red-500" style={{ width: `${progress}%` }}></div>
            </div>
          </div>
        )}
        {dragActive && (
          <div className="absolute inset-0 bg-black/50 flex items-center justify-center text-white text-sm font-semibold">
            Suelta la foto
          </div>
        )}
        <input
          ref={fileInput}
          type="file"
          accept="image/jpeg,image/png,image/gif,image/webp"
          className="hidden"
          onChange={(e) => {
            handleFiles(e.target.files ?? []);
            if (e.target) e.target.value = '';
          }}
        />
      </div>
      {error && <p className="text-red-400 text-xs">{error}</p>}
    </div>
  );
}
