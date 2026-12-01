// src/components/agencia/CiudadSelector.tsx
import { useState, useEffect, useRef } from 'react';
import SearchAutocomplete from '../ui/SearchAutocomplete';

export default function CiudadSelector({ valorInicial = '' }: { valorInicial?: string }) {
  const [opciones, setOpciones] = useState<{ id: number; nombre: string }[]>([]);
  const [valor, setValor] = useState<string>('');
  const cargado = useRef(false);

  useEffect(() => {
    fetch('/api/ciudades.php')
      .then((r) => r.json())
      .then((json) => {
        const arr = json?.ciudades ?? json ?? [];
        const base = Array.isArray(arr) ? arr.map((c: any) => ({ id: Number(c.id), nombre: c.nombre })) : [];
        if (valorInicial && !base.some((c) => c.nombre === valorInicial)) {
          base.push({ id: 0, nombre: valorInicial });
        }
        setOpciones(base);
        cargado.current = true;
        if (valorInicial) setValor(valorInicial);
      });
  }, [valorInicial]);

  useEffect(() => {
    (window as any).__agenciaCiudadSelectorSet = (v: string) => {
      setValor(v ?? '');
      if (cargado.current && v && !opciones.some((c) => c.nombre === v)) {
        setOpciones((prev) => [...prev, { id: 0, nombre: v }]);
      }
    };
  }, []);

  return (
    <div>
      <SearchAutocomplete
        label="Ciudad"
        icon="fa-map-marker-alt"
        itemIcon="fa-city"
        placeholder="Selecciona una ciudad"
        options={opciones}
        value={valor}
        onChange={(v) => setValor(v)}
      />
      <input type="hidden" id="ciudad-agencia-valor" value={valor} />
    </div>
  );
}
