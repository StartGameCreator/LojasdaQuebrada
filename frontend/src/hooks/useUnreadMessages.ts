import { useQuery } from '@tanstack/react-query';
import { api, tokenStore } from '../lib/api';

/** Mapa pedido → mensagens não lidas. Atualiza a cada 30 s. */
export function useUnreadMessages(): Record<string, number> {
  const { data } = useQuery({
    queryKey: ['unread-messages'],
    enabled: !!tokenStore.get(),
    refetchInterval: 30_000,
    queryFn: async () => (await api.get<Record<string, number>>('/messages/unread')).data,
  });

  // O Laravel serializa mapa vazio como lista []; tratamos para sempre ser objeto.
  return Array.isArray(data) || !data ? {} : data;
}
