import { useEffect, useState } from 'react';
import AgenciasListado from './AgenciasListado';
import PerfilPublicoAgencia from './agencia/PerfilPublicoAgencia';

function slugFromPath(): string | null {
  if (typeof window === 'undefined') return null;
  const m = window.location.pathname.match(/^\/agencias\/([^/]+)\/?$/);
  return m ? decodeURIComponent(m[1]) : null;
}

export default function AgenciasPublicPage() {
  const [slug, setSlug] = useState<string | null>(null);
  const [ready, setReady] = useState(false);

  useEffect(() => {
    setSlug(slugFromPath());
    setReady(true);
  }, []);

  if (!ready) {
    return <div className="min-h-screen" />;
  }

  return slug ? <PerfilPublicoAgencia slug={slug} /> : <AgenciasListado />;
}
