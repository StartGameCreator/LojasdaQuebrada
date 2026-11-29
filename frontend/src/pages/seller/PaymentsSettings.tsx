import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, errorMessage } from '../../lib/api';

interface AccountStatus {
  connected: boolean;
  accepts_pay_on_pickup: boolean;
  webhook_url: string;
}

export default function PaymentsSettings() {
  const qc = useQueryClient();
  const [token, setToken] = useState('');

  const { data } = useQuery({
    queryKey: ['payment-account'],
    queryFn: async () => (await api.get<AccountStatus>('/seller/payment-account')).data,
  });

  const refresh = () => qc.invalidateQueries({ queryKey: ['payment-account'] });

  const connect = useMutation({
    mutationFn: () => api.put('/seller/payment-account', { access_token: token }),
    onSuccess: () => {
      setToken('');
      refresh();
    },
  });
  const disconnect = useMutation({ mutationFn: () => api.delete('/seller/payment-account'), onSuccess: refresh });

  const togglePickup = useMutation({
    mutationFn: () => {
      const body = new FormData();
      body.append('accepts_pay_on_pickup', data?.accepts_pay_on_pickup ? '0' : '1');
      return api.post('/seller/store', body);
    },
    onSuccess: () => {
      refresh();
      qc.invalidateQueries({ queryKey: ['me'] });
    },
  });

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    connect.mutate();
  };

  return (
    <section>
      <h1>Pagamentos</h1>

      <div className="box">
        <h3>Receber por Pix e cartão (Mercado Pago)</h3>
        <p className="muted small">
          O dinheiro cai direto na <strong>sua</strong> conta do Mercado Pago. Gere um <em>Access Token</em> de produção em Mercado Pago → Seu negócio → Configurações → Credenciais.
        </p>

        {data?.connected ? (
          <div className="actions">
            <span className="badge">Conectado</span>
            <button className="link danger" onClick={() => confirm('Desconectar? Seus clientes deixarão de ver Pix e cartão.') && disconnect.mutate()}>
              Desconectar
            </button>
          </div>
        ) : (
          <form className="form" onSubmit={onSubmit}>
            <input type="password" placeholder="Access Token (APP_USR-...)" value={token} onChange={(e) => setToken(e.target.value)} required />
            {connect.isError && <p className="error">{errorMessage(connect.error)}</p>}
            <button type="submit" disabled={connect.isPending}>
              {connect.isPending ? 'Validando…' : 'Conectar'}
            </button>
          </form>
        )}

        {data && (
          <p className="small">
            URL de notificações (já enviada automaticamente a cada cobrança; só configure no painel do Mercado Pago se quiser): <code>{data.webhook_url}</code>
          </p>
        )}
      </div>

      <div className="box">
        <h3>Pagar na retirada / entrega</h3>
        <p className="muted small">O cliente combina o pagamento na hora (dinheiro, maquininha). Você confirma o pagamento na tela Vendas.</p>
        <label>
          <input type="checkbox" checked={data?.accepts_pay_on_pickup ?? true} onChange={() => togglePickup.mutate()} /> Aceitar pagamento na retirada/entrega
        </label>
      </div>
    </section>
  );
}
