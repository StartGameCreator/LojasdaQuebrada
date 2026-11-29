import { createContext, useContext, type ReactNode } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api, tokenStore } from '../lib/api';
import type { User } from '../types';

interface AuthValue {
  user: User | null;
  loading: boolean;
  login: (email: string, password: string) => Promise<void>;
  /** Guarda o token recebido no login/cadastro e carrega o usuário logado. */
  startSession: (token: string) => Promise<void>;
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const qc = useQueryClient();

  const { data: user = null, isLoading } = useQuery({
    queryKey: ['me'],
    enabled: !!tokenStore.get(),
    retry: false,
    queryFn: async () => (await api.get<User>('/me')).data,
  });

  // invalidateQueries não recarrega uma consulta desativada (sem token ela está), por isso fetchQuery.
  const startSession = async (token: string) => {
    tokenStore.set(token);
    await qc.fetchQuery({ queryKey: ['me'], queryFn: async () => (await api.get<User>('/me')).data, staleTime: 0 });
  };

  const login = async (email: string, password: string) => {
    const { data } = await api.post<{ token: string }>('/login', { email, password });
    await startSession(data.token);
  };

  const logout = async () => {
    await api.post('/logout').catch(() => undefined);
    tokenStore.clear();
    qc.setQueryData(['me'], null);
  };

  return (
    <AuthContext.Provider value={{ user, loading: isLoading, login, startSession, logout }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth deve ser usado dentro de <AuthProvider>');
  return ctx;
}
