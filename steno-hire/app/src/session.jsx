import { createContext, useContext, useEffect, useState, useCallback } from 'react';
import { api, loadToken, setToken } from './api.js';

const Ctx = createContext(null);
export const useSession = () => useContext(Ctx);

export function SessionProvider({ children }) {
  const [user, setUser] = useState(null);
  const [meta, setMeta] = useState(null);
  const [ready, setReady] = useState(false);

  const refresh = useCallback(async () => {
    try {
      const me = await api('/me');
      setUser(me.user);
      return me;
    } catch (e) {
      if (e.status === 401) { await setToken(null); setUser(null); }
      return null;
    }
  }, []);

  useEffect(() => {
    (async () => {
      api('/meta').then(setMeta).catch(() => {});
      if (await loadToken()) await refresh();
      setReady(true);
    })();
  }, [refresh]);

  const signIn = async ({ token, user }) => { await setToken(token); setUser(user); };
  const signOut = async () => { await setToken(null); setUser(null); };

  return <Ctx.Provider value={{ user, meta, ready, signIn, signOut, refresh }}>{children}</Ctx.Provider>;
}
