import axios, { isAxiosError } from 'axios';
import type { OrderStatus, ReputationLevel } from '../types';

export const api = axios.create({
  baseURL: '/api',
  headers: { Accept: 'application/json' },
});

const TOKEN_KEY = 'lnr_token';

export const tokenStore = {
  get: () => localStorage.getItem(TOKEN_KEY),
  set: (t: string) => localStorage.setItem(TOKEN_KEY, t),
  clear: () => localStorage.removeItem(TOKEN_KEY),
};

api.interceptors.request.use((config) => {
  const token = tokenStore.get();
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

api.interceptors.response.use(
  (r) => r,
  (error) => {
    if (error.response?.status === 401) tokenStore.clear();
    return Promise.reject(error);
  },
);

export const brl = (value: string | number) =>
  Number(value).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

export const dateTime = (iso: string) => new Date(iso).toLocaleString('pt-BR');

/** Primeira mensagem de erro de validação do Laravel, ou a mensagem geral. */
export function errorMessage(e: unknown, fallback = 'Algo deu errado. Tente novamente.'): string {
  if (isAxiosError(e)) {
    const errors = e.response?.data?.errors as Record<string, string[]> | undefined;
    const first = errors ? Object.values(errors)[0]?.[0] : undefined;
    if (first) return first;
    if (!e.response) return 'Não consegui falar com a API. Ela está ligada (php artisan serve)?';
    const status = e.response.status;
    if (status === 404) {
      const body = e.response.data;
      const msg: string | undefined = typeof body === 'object' && body !== null ? body.message : undefined;
      // Resposta que não é JSON do Laravel (ex.: página 404 do Vite): o /api nem chegou na API.
      if (!msg)
        return 'O site não chegou na API (404). Confira se o Laravel está ligado e se o proxy do Vite aponta para a porta dele (VITE_API_PROXY).';
      if (msg.includes('could not be found'))
        return `A API não tem a rota ${e.config?.url ?? ''} (routes/api.php não registrado). Rode "php artisan lnr:doctor --fix" no backend.`;
    }
    if (status >= 500) return `Erro no servidor (${status}): ${e.response.data?.message || 'veja storage/logs/laravel.log'}. Rode "php artisan lnr:doctor".`;
    return e.response.data?.message ?? fallback;
  }
  return fallback;
}

export const STATUS_LABEL: Record<OrderStatus, string> = {
  pending: 'Aguardando pagamento',
  paid: 'Pago — preparar',
  preparing: 'Em preparação',
  ready_for_pickup: 'Pronto para retirada',
  out_for_delivery: 'Saiu para entrega',
  completed: 'Concluído',
  cancelled: 'Cancelado',
};

export const REPUTATION_LABEL: Record<ReputationLevel, { text: string; color: string }> = {
  new: { text: 'Loja nova', color: '#9e9e9e' },
  excellent: { text: 'Excelente', color: '#2e9e4f' },
  good: { text: 'Boa', color: '#8bc34a' },
  regular: { text: 'Regular', color: '#f5b400' },
  attention: { text: 'Precisa de atenção', color: '#d32f2f' },
};

/** Converte um objeto em FormData (booleanos viram 1/0 e arquivos vão em images[]). */
export function toFormData(values: Record<string, unknown>, files: File[] = []): FormData {
  const fd = new FormData();
  for (const [key, value] of Object.entries(values)) {
    if (value === undefined || value === null || value === '') continue;
    if (Array.isArray(value)) value.forEach((v) => fd.append(`${key}[]`, String(v)));
    else if (typeof value === 'boolean') fd.append(key, value ? '1' : '0');
    else fd.append(key, String(value));
  }
  files.forEach((f) => fd.append('images[]', f));
  return fd;
}

/** Baixa um arquivo de uma rota autenticada (o navegador não envia o token em links comuns). */
export async function downloadFile(path: string, fallbackName: string, params?: Record<string, string | number | undefined>) {
  const res = await api.get<Blob>(path, { params, responseType: 'blob' });
  const header = String(res.headers['content-disposition'] ?? '');
  const name = /filename="?([^";]+)"?/i.exec(header)?.[1] ?? fallbackName;

  const url = URL.createObjectURL(res.data);
  const a = document.createElement('a');
  a.href = url;
  a.download = name;
  a.click();
  URL.revokeObjectURL(url);
}
