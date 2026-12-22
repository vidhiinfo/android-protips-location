import { Capacitor } from '@capacitor/core';
import { Preferences } from '@capacitor/preferences';

// Web portal: same origin as the API (or the Vite dev proxy). Native apps: VITE_API_URL.
const BASE = (import.meta.env.VITE_API_URL || '').replace(/\/$/, '');
if (Capacitor.isNativePlatform() && !BASE) {
  console.warn('VITE_API_URL is not set: the mobile app cannot reach the API server.');
}

let token = null;
export async function loadToken() {
  token = (await Preferences.get({ key: 'token' })).value;
  return token;
}
export async function setToken(t) {
  token = t;
  if (t) await Preferences.set({ key: 'token', value: t });
  else await Preferences.remove({ key: 'token' });
}

export async function api(path, { method = 'GET', body, query } = {}) {
  const qs = query
    ? '?' + new URLSearchParams(Object.entries(query).filter(([, v]) => v !== '' && v != null && v !== false)).toString()
    : '';
  let res;
  try {
    res = await fetch(`${BASE}/api${path}${qs}`, {
      method,
      headers: { 'content-type': 'application/json', ...(token ? { authorization: `Bearer ${token}` } : {}) },
      body: body ? JSON.stringify(body) : undefined,
    });
  } catch {
    throw new Error('Cannot reach the server. Check your internet connection.');
  }
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const err = new Error(data.error || `Request failed (${res.status})`);
    err.status = res.status;
    err.data = data;
    throw err;
  }
  return data;
}

export const inr = (n) => (n == null ? '—' : '₹' + Number(n).toLocaleString('en-IN'));
export const cap = (s) => (s ? s[0].toUpperCase() + s.slice(1) : '');
