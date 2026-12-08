export function isNueva(createdAt?: string): boolean {
  if (!createdAt) return false;
  const created = new Date(createdAt.replace(' ', 'T'));
  if (isNaN(created.getTime())) return false;
  const hoy = new Date();
  hoy.setHours(0, 0, 0, 0);
  const cincoDiasAtras = new Date(hoy);
  cincoDiasAtras.setDate(hoy.getDate() - 5);
  cincoDiasAtras.setHours(0, 0, 0, 0);
  const createdDia = new Date(created);
  createdDia.setHours(0, 0, 0, 0);
  return createdDia >= cincoDiasAtras;
}
