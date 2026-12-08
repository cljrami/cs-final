// src/lib/negocioAuth.ts
// Sesión y helpers del panel de negocios (directorio).

export const NEGOCIO_API = '/api';

export function getNegocioToken(): string {
  return localStorage.getItem('negocio_token') || '';
}

export function getNegocioData(): Record<string, any> | null {
  try {
    const raw = localStorage.getItem('negocio_data');
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

export function setNegocioSession(token: string, usuario: Record<string, any>): void {
  localStorage.setItem('negocio_token', token);
  localStorage.setItem('negocio_data', JSON.stringify(usuario));
}

export function clearNegocioSession(): void {
  localStorage.removeItem('negocio_token');
  localStorage.removeItem('negocio_data');
}

export function decodeNegocioToken(token: string): Record<string, any> | null {
  try {
    const parts = token.split('.');
    if (parts.length !== 3) return null;
    const b64 = parts[1].replace(/-/g, '+').replace(/_/g, '/');
    const padded = b64 + '='.repeat((4 - (b64.length % 4)) % 4);
    const bin = atob(padded);
    const bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    return JSON.parse(new TextDecoder().decode(bytes));
  } catch {
    return null;
  }
}

export function isNegocioLoggedIn(): boolean {
  const token = getNegocioToken();
  if (!token) return false;
  const data = decodeNegocioToken(token);
  if (!data || typeof data.exp !== 'number') return false;
  return data.exp > Date.now() / 1000;
}

export function getNegocioHeaders(json = true): Record<string, string> {
  const headers: Record<string, string> = {
    Authorization: `Bearer ${getNegocioToken()}`,
  };
  if (json) headers['Content-Type'] = 'application/json';
  return headers;
}

export async function negocioFetch(path: string, init: RequestInit = {}): Promise<Response> {
  const headers = new Headers(init.headers || {});
  const token = getNegocioToken();
  if (token) headers.set('Authorization', `Bearer ${token}`);

  const res = await fetch(path, { ...init, headers });

  if (res.status === 401) {
    clearNegocioSession();
    if (!window.location.pathname.startsWith('/negocio/login')) {
      window.location.replace('/negocio/login');
    }
  }

  return res;
}

export function logoutNegocio(redirect = '/negocio/login'): void {
  clearNegocioSession();
  window.location.href = redirect;
}
