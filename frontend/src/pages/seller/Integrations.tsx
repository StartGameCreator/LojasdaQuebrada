import { useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, errorMessage } from '../../lib/api';
import type { ErpConnection, ErpLog } from '../../types';

/** Campos de credencial por provider. Para um novo ERP, basta acrescentar aqui. */
const FIELDS: Record<string, { key: string; label: string }[]> = {
  tiny: [{ key: 'token', label: 'Token da API do Tiny' }],
};

/** ERPs conectados por OAuth (botão de autorizar, sem colar token). */
const OAUTH = ['bling'];
const PROVIDERS = [...OAUTH, ...Object.keys(FIELDS)];

interface CreatedConnection {
  webhook_url: string;
  webhook_secret: string;
}

export default function Integrations() {
  const qc = useQueryClient();
  const [provider, setProvider] = useState(PROVIDERS[0]);
  const [params] = useSearchParams();
  const oauthResult = params.get('bling');
  const [values, setValues] = useState<Record<string, string>>({});
  const [created, setCreated] = useState<CreatedConnection | null>(null);
  const [openLogs, setOpenLogs] = useState<number | null>(null);

  const connections = useQuery({
    queryKey: ['erp-connections'],
    queryFn: async () => (await api.get<ErpConnection[]>('/seller/erp/connections')).data,
  });

  const logs = useQuery({
    queryKey: ['erp-logs', openLogs],
    enabled: openLogs !== null,
    queryFn: async () => (await api.get<ErpLog[]>(`/seller/erp/connections/${openLogs}/logs`)).data,
  });

  const connect = useMutation({
    mutationFn: async () => {
      return (await api.post<CreatedConnection>('/seller/erp/connections', { provider, credentials: values })).data;
    },
    onSuccess: (data) => {
      setCreated(data);
      setValues({});
      qc.invalidateQueries({ queryKey: ['erp-connections'] });
    },
  });

  const startOAuth = useMutation({
    mutationFn: async () => (await api.get<{ url: string }>('/seller/erp/bling/authorize')).data.url,
    onSuccess: (url) => {
      window.location.href = url;
    },
  });

  const sync = useMutation({
    mutationFn: (id: number) => api.post(`/seller/erp/connections/${id}/sync`),
  });

  const remove = useMutation({
    mutationFn: (id: number) => api.delete(`/seller/erp/connections/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['erp-connections'] }),
  });

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    connect.mutate();
  };

  return (
    <section>
      <h1>Integrações com ERP</h1>
      <p className="muted">Conecte seu ERP para importar produtos, manter o estoque atualizado e enviar pedidos.</p>

      {oauthResult === 'connected' && <p className="badge">Bling conectado com sucesso! Agora é só sincronizar os produtos.</p>}
      {oauthResult === 'error' && <p className="error">Não foi possível conectar o Bling. Tente novamente.</p>}

      <form className="box form" onSubmit={onSubmit}>
        <label>
          ERP:{' '}
          <select
            value={provider}
            onChange={(e) => {
              setProvider(e.target.value);
              setValues({});
            }}
          >
            {PROVIDERS.map((p) => (
              <option key={p} value={p}>
                {p.toUpperCase()}
              </option>
            ))}
          </select>
        </label>

        {(FIELDS[provider] ?? []).map((f) => (
          <input
            key={f.key}
            type="password"
            placeholder={f.label}
            value={values[f.key] ?? ''}
            onChange={(e) => setValues({ ...values, [f.key]: e.target.value })}
            required
          />
        ))}

        {OAUTH.includes(provider) ? (
          <>
            <button type="button" onClick={() => startOAuth.mutate()} disabled={startOAuth.isPending}>
              {startOAuth.isPending ? 'Abrindo o Bling…' : 'Conectar com o Bling'}
            </button>
            <p className="muted small">Você será levado ao Bling para autorizar o acesso e voltará para cá.</p>
            {startOAuth.isError && <p className="error">{errorMessage(startOAuth.error)}</p>}
          </>
        ) : (
          <button type="submit" disabled={connect.isPending}>
            {connect.isPending ? 'Conectando…' : 'Conectar'}
          </button>
        )}
        {connect.isError && <p className="error">{errorMessage(connect.error, 'Não foi possível salvar a conexão.')}</p>}
      </form>

      {created && (
        <div className="box">
          <strong>Configure o webhook no seu ERP (mostrado só agora):</strong>
          <p className="small">URL: <code>{created.webhook_url}</code></p>
          <p className="small">Segredo (cabeçalho X-Webhook-Secret): <code>{created.webhook_secret}</code></p>
        </div>
      )}

      <h2>Conexões</h2>
      {connections.data?.length === 0 && <p className="muted">Nenhuma conexão ainda.</p>}
      {connections.data?.map((c) => (
        <div className="box" key={c.id}>
          <div className="cart-line">
            <strong>{c.provider.toUpperCase()}</strong>
            <span className={c.status === 'active' ? 'badge' : 'error'}>{c.status}</span>
            <span className="muted small">
              {c.last_synced_at ? `Última sync: ${new Date(c.last_synced_at).toLocaleString('pt-BR')}` : 'Nunca sincronizado'}
            </span>
          </div>
          <div className="actions">
            <button onClick={() => sync.mutate(c.id)} disabled={sync.isPending}>
              Sincronizar produtos
            </button>
            <button className="link" onClick={() => setOpenLogs(openLogs === c.id ? null : c.id)}>
              {openLogs === c.id ? 'Ocultar logs' : 'Ver logs'}
            </button>
            <button className="link danger" onClick={() => confirm('Remover conexão?') && remove.mutate(c.id)}>
              Remover
            </button>
          </div>
          {c.settings?.webhook_secret && (
            <details className="small">
              <summary>Dados do webhook (configure no seu ERP)</summary>
              <p>
                URL: <code>{`${window.location.origin}/api/webhooks/erp/${c.provider}/${c.id}`}</code>
              </p>
              <p>
                Segredo (cabeçalho X-Webhook-Secret): <code>{c.settings.webhook_secret}</code>
              </p>
            </details>
          )}
          {sync.isSuccess && sync.variables === c.id && <p className="small">Sincronização iniciada em segundo plano.</p>}
          {openLogs === c.id && (
            <ul className="logs">
              {logs.data?.map((l) => (
                <li key={l.id} className={l.status === 'error' ? 'error' : ''}>
                  {new Date(l.created_at).toLocaleString('pt-BR')} · {l.type} · {l.message}
                </li>
              ))}
            </ul>
          )}
        </div>
      ))}
    </section>
  );
}
