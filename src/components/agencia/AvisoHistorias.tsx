"use client";
import { useState, useEffect } from 'react';
import HistoriasManagerAgencia from './HistoriasManagerAgencia';

export default function AvisoHistorias({ avisoId }: { avisoId?: number } = {}) {
  const [resolvedId, setResolvedId] = useState<number>(avisoId || 0);

  useEffect(() => {
    if (avisoId) {
      setResolvedId(avisoId);
      return;
    }
    const m = window.location.pathname.match(/\/mi-agencia\/avisos\/historias\/(\d+)/);
    if (m) {
      setResolvedId(Number(m[1]));
      return;
    }
    const q = new URLSearchParams(window.location.search).get('id');
    if (q && /^\d+$/.test(q)) {
      setResolvedId(Number(q));
    }
  }, [avisoId]);

  return <HistoriasManagerAgencia avisoId={resolvedId} />;
}
