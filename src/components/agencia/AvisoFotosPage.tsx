import { useEffect, useState } from 'react';
import GaleriaManagerAgencia from './GaleriaManagerAgencia';

export default function AvisoFotosPage() {
  const [avisoId, setAvisoId] = useState<number>(0);

  useEffect(() => {
    const m = window.location.pathname.match(/\/mi-agencia\/avisos\/fotos\/(\d+)/);
    if (m) { setAvisoId(Number(m[1])); return; }
    const q = new URLSearchParams(window.location.search).get('id');
    if (q && /^\d+$/.test(q)) setAvisoId(Number(q));
  }, []);

  return <GaleriaManagerAgencia avisoId={avisoId} />;
}
