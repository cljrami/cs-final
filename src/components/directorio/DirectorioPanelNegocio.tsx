import { useState, useEffect } from 'react';
import { negocioFetch, getNegocioData } from '../../lib/negocioAuth';

interface Anuncio {
  id: number;
  nombre_negocio: string;
  slug: string;
  categoria: string;
  descripcion?: string;
  telefono?: string;
  whatsapp?: string;
  web?: string;
  instagram?: string;
  logo_url?: string;
  estado: string;
  motivo_rechazo?: string | null;
  fecha_expiracion?: string | null;
  plan?: { id: number; nombre: string | null; duracion_dias: number } | null;
  ciudad?: string | null;
  url?: string;
}

const ESTADOS: Record<string, { label: string; badge: string; dot: string }> = {
  aprobado: { label: 'Publicado', badge: 'bg-green-500/10 text-green-400 border-green-500/20', dot: 'bg-green-500' },
  pendiente: { label: 'En revisión', badge: 'bg-yellow-500/10 text-yellow-400 border-yellow-500/20', dot: 'bg-yellow-500' },
  rechazado: { label: 'Rechazado', badge: 'bg-red-500/10 text-red-400 border-red-500/20', dot: 'bg-red-500' },
  expirado: { label: 'Expirado', badge: 'bg-orange-500/10 text-orange-400 border-orange-500/20', dot: 'bg-orange-500' },
};

function normalizePhone(value: string): string {
  return value.replace(/[^0-9]/g, '');
}

function formatFecha(value?: string | null): string {
  if (!value) return '—';
  const d = new Date(value + 'T00:00:00');
  if (Number.isNaN(d.getTime())) return '—';
  return d.toLocaleDateString('es-CL', { day: '2-digit', month: 'short', year: 'numeric' });
}

export default function DirectorioPanelNegocio() {
  const [anuncio, setAnuncio] = useState<Anuncio | null>(null);
  const [usuario, setUsuario] = useState<Record<string, any> | null>(() => getNegocioData());
  const [categorias, setCategorias] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [flash, setFlash] = useState('');

  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    if (params.get('creado') === '1') setFlash('Tu anuncio fue creado. Quedó pendiente de aprobación.');
    else if (params.get('actualizado') === '1') setFlash('Tu anuncio fue actualizado. Quedó pendiente de aprobación.');
  }, []);

  useEffect(() => {
    let alive = true;

    Promise.all([
      negocioFetch('/api/directorio/anuncio-mio.php').then((r) => r.json()).catch(() => null),
      negocioFetch('/api/negocio/perfil.php').then((r) => r.json()).catch(() => null),
      fetch('/api/directorio/categorias.php').then((r) => r.json()).catch(() => null),
    ]).then(([anuncioData, perfilData, catData]) => {
      if (!alive) return;
      if (anuncioData?.success) setAnuncio(anuncioData.anuncio || null);
      if (perfilData?.success && perfilData.usuario) {
        setUsuario(perfilData.usuario);
        try {
          localStorage.setItem('negocio_data', JSON.stringify(perfilData.usuario));
        } catch {}
      }
      if (catData?.success) setCategorias(catData.categorias || []);
      setLoading(false);
    });

    return () => {
      alive = false;
    };
  }, []);

  const estado = anuncio?.estado ? ESTADOS[anuncio.estado] : null;
  const categoriaNombre =
    categorias.find((c) => c.slug === anuncio?.categoria)?.nombre ||
    (anuncio?.categoria || '').replace(/[-_]/g, ' ').replace(/\b\w/g, (l) => l.toUpperCase());

  const diasRestantes = anuncio?.fecha_expiracion
    ? Math.ceil((new Date(anuncio.fecha_expiracion + 'T00:00:00').getTime() - Date.now()) / 86400000)
    : null;

  if (loading) {
    return (
      <div className="flex items-center justify-center min-h-[50vh] py-12">
        <div className="flex flex-col items-center gap-3">
          <i className="fas fa-circle-notch fa-spin text-3xl text-red-500" />
          <p className="text-gray-400 text-sm">Cargando tu panel...</p>
        </div>
      </div>
    );
  }

  return (
    <div className="max-w-6xl mx-auto">
      {/* Encabezado */}
      <div className="mb-8">
        <h1 className="text-2xl md:text-3xl font-bold text-white mb-1">
          Hola, {usuario?.nombre || 'Negocio'}
        </h1>
        <p className="text-gray-400 text-sm">
          Gestiona tu anuncio y tu presencia en el Directorio de Negocios.
        </p>
        <p className="text-sm text-gray-500">
          Aprobado: {anuncio?.plan?.aprobado_en !== undefined ? anuncio?.plan?.aprobado_en : '—'} /
          Expira: {anuncio?.fecha_expiracion ? formatFecha(anuncio.fecha_expiracion) : '—'}
        </p>
      </div>

      {flash && (
        <div className="mb-6 flex items-start gap-3 rounded-xl border border-green-500/20 bg-green-500/10 px-4 py-3 text-sm text-green-400">
          <i className="fas fa-circle-check mt-0.5" />
          <span className="flex-1">{flash}</span>
          <button onClick={() => setFlash('')} className="text-green-400/70 hover:text-green-300">
            <i className="fas fa-times" />
          </button>
        </div>
      )}

      {/* Tarjetas resumen */}
        <div className="grid grid-cols-2 gap-4 mb-8">
        <div className="rounded-xl bg-negocio-card border border-negocio-border p-4">
          <div className="flex items-center gap-2 text-xs uppercase tracking-wider text-negocio-muted mb-2">
            <i className="fas fa-circle-check text-green-400" /> Estado
          </div>
          {estado ? (
            <div className="flex items-center gap-2">
              <span className={`w-2 h-2 rounded-full ${estado.dot}`} />
              <span className="text-lg font-semibold text-white">{estado.label}</span>
            </div>
          ) : (
            <div className="text-lg font-semibold text-gray-500">Sin anuncio</div>
          )}
        </div>

        <div className="rounded-xl bg-negocio-card border border-negocio-border p-4">
          <div className="flex items-center gap-2 text-xs uppercase tracking-wider text-negocio-muted mb-2">
            <i className="fas fa-bullhorn text-red-400" /> Anuncio
          </div>
          {anuncio ? (
            <div className="text-lg font-semibold text-white truncate">{anuncio.nombre_negocio}</div>
          ) : (
            <a href="/directorio/mi-plan" className="text-sm font-semibold text-blue-400 hover:text-blue-300">
              Ir a Mi Plan <i className="fas fa-arrow-right text-[10px]" />
            </a>
          )}
        </div>
      </div>

      {!anuncio ? (
        <div className="rounded-2xl bg-negocio-card border border-negocio-border p-8 md:p-12 text-center">
          <div className="w-16 h-16 mx-auto mb-5 rounded-2xl bg-red-500/10 flex items-center justify-center">
            <i className="fas fa-bullhorn text-red-400 text-2xl" />
          </div>
          <h2 className="text-xl font-bold text-white mb-2">Primero selecciona tu plan</h2>
          <p className="text-gray-400 text-sm max-w-md mx-auto mb-6">
            Antes de crear tu anuncio debes seleccionar un plan en <strong>Mi Plan</strong> y esperar a que un administrador lo apruebe. Solo entonces podrás crear y editar tu anuncio.
          </p>

          <a
            href="/directorio/mi-plan"
            className="inline-flex items-center justify-center gap-2 bg-gradient-to-r from-red-500 to-red-600 text-white px-6 py-3 rounded-xl font-bold hover:opacity-90 transition-all"
          >
            <i className="fas fa-credit-card" />
            Ir a Mi Plan
          </a>
        </div>
      ) : (
        <>
          {/* Mi anuncio */}
          <section id="mi-anuncio" className="mb-8">
            <div className="flex items-center justify-between gap-3 mb-4">
              <h2 className="text-lg font-bold text-white">Mi anuncio</h2>
              <div className="flex gap-2">
                {anuncio.estado === 'aprobado' && (
                  <a
                    href={`/directorio/negocio/${anuncio.slug}`}
                    target="_blank"
                    rel="noreferrer"
                    className="text-sm px-4 py-2 rounded-lg bg-white/5 border border-negocio-border text-gray-300 hover:text-white hover:bg-white/10 transition-colors inline-flex items-center gap-2"
                  >
                    <i className="fas fa-external-link-alt" /> Ver público
                  </a>
                )}
                <a
                  href="/directorio/registro-anuncio?editar=1"
                  className="text-sm px-4 py-2 rounded-lg bg-gradient-to-r from-red-500 to-red-600 text-white font-semibold hover:opacity-90 transition-opacity inline-flex items-center gap-2"
                >
                  <i className="fas fa-pen" /> Editar
                </a>
              </div>
            </div>

            <div className="rounded-2xl bg-negocio-card border border-negocio-border overflow-hidden">
              <div className="p-5 md:p-6 flex flex-col sm:flex-row gap-5">
                <div className="w-28 h-28 rounded-xl bg-[#0a0a0f] border border-negocio-border flex items-center justify-center shrink-0 overflow-hidden">
                  {anuncio.logo_url ? (
                    <img src={anuncio.logo_url} alt={anuncio.nombre_negocio} className="w-full h-full object-cover" />
                  ) : (
                    <i className="fas fa-store text-3xl text-red-400/50" />
                  )}
                </div>

                <div className="flex-1 min-w-0">
                  <div className="flex flex-wrap items-center gap-2 mb-2">
                    <h3 className="text-xl font-bold text-white truncate">{anuncio.nombre_negocio}</h3>
                    {estado && (
                      <span className={`text-[11px] font-bold px-2 py-0.5 rounded-md border ${estado.badge}`}>
                        {estado.label}
                      </span>
                    )}
                  </div>

                  <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-400 mb-3">
                    {categoriaNombre && (
                      <span className="inline-flex items-center gap-1.5">
                        <i className="fas fa-tag text-red-400/70" /> {categoriaNombre}
                      </span>
                    )}
                    {anuncio.ciudad && (
                      <span className="inline-flex items-center gap-1.5">
                        <i className="fas fa-map-marker-alt text-red-400/70" /> {anuncio.ciudad}
                      </span>
                    )}
                  </div>

                  {anuncio.descripcion && (
                    <p className="text-sm text-gray-300 leading-relaxed line-clamp-3">{anuncio.descripcion}</p>
                  )}

                  <div className="flex flex-wrap gap-3 mt-4">
                    {anuncio.direccion && (
                      <span className="text-xs text-gray-300 inline-flex items-center gap-1.5 hover:text-white">
                        <i className="fas fa-map-marker-alt text-red-400/70" /> {anuncio.direccion}
                      </span>
                    )}
                    {anuncio.telefono && (
                      <a href={`tel:${anuncio.telefono}`} className="text-xs text-gray-300 inline-flex items-center gap-1.5 hover:text-white">
                        <i className="fas fa-phone text-red-400/70" /> {anuncio.telefono}
                      </a>
                    )}
                    {anuncio.whatsapp && (
                      <a
                        href={`https://wa.me/${normalizePhone(anuncio.whatsapp)}`}
                        target="_blank"
                        rel="noreferrer"
                        className="text-xs text-gray-300 inline-flex items-center gap-1.5 hover:text-white"
                      >
                        <i className="fab fa-whatsapp text-green-500" /> {anuncio.whatsapp}
                      </a>
                    )}
                    {anuncio.web && (
                      <a
                        href={anuncio.web.startsWith('http') ? anuncio.web : `https://${anuncio.web}`}
                        target="_blank"
                        rel="noreferrer"
                        className="text-xs text-blue-400 inline-flex items-center gap-1.5 hover:underline"
                      >
                        <i className="fas fa-globe" /> Web
                      </a>
                    )}
                    {anuncio.instagram && (
                      <a
                        href={`https://www.instagram.com/${anuncio.instagram.replace(/^@/, '')}`}
                        target="_blank"
                        rel="noreferrer"
                        className="text-xs text-pink-400 inline-flex items-center gap-1.5 hover:underline"
                      >
                        <i className="fab fa-instagram" /> @{anuncio.instagram.replace(/^@/, '')}
                      </a>
                    )}
                  </div>
                </div>
              </div>

              {anuncio.estado === 'pendiente' && (
                <div className="border-t border-negocio-border bg-yellow-500/5 px-5 py-3 text-sm text-yellow-300 flex items-start gap-2">
                  <i className="fas fa-clock mt-0.5" />
                  <span>Tu anuncio está en revisión. Te avisaremos por correo cuando sea aprobado.</span>
                </div>
              )}

              {anuncio.estado === 'rechazado' && (
                <div className="border-t border-negocio-border bg-red-500/5 px-5 py-4 text-sm text-red-300">
                  <div className="flex items-start gap-2">
                    <i className="fas fa-circle-exclamation mt-0.5" />
                    <div>
                      <div className="font-semibold">Tu anuncio fue rechazado</div>
                      {anuncio.motivo_rechazo && <p className="text-red-300/80 mt-1">Motivo: {anuncio.motivo_rechazo}</p>}
                      <a href="/directorio/registro-anuncio?editar=1" className="inline-block mt-2 text-red-400 hover:text-red-300 underline">
                        Corregir y volver a enviar
                      </a>
                    </div>
                  </div>
                </div>
              )}

              {anuncio.estado === 'aprobado' && (
                <div className="border-t border-negocio-border bg-green-500/5 px-5 py-3 text-sm text-green-300 flex items-start gap-2">
                  <i className="fas fa-circle-check mt-0.5" />
                  <span>Tu anuncio está publicado y visible en el directorio público.</span>
                </div>
              )}

              {anuncio.estado === 'expirado' && (
                <div className="border-t border-negocio-border bg-orange-500/5 px-5 py-3 text-sm text-orange-300 flex items-start gap-2">
                  <i className="fas fa-hourglass-end mt-0.5" />
                  <span>Tu publicación expiró. Edita tu anuncio para volver a enviarlo a revisión.</span>
                </div>
              )}
            </div>
          </section>
        </>
      )}
    </div>
  );
}
