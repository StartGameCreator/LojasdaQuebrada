import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, errorMessage } from '../lib/api';
import type { OrderStatus, Payment } from '../types';

interface PaymentState {
  order_status: OrderStatus;
  payment: Payment | null;
}

/**
 * Cobrança online de um pedido:
 *  - Pix: mostra QR + copia e cola e consulta o status a cada 5 s;
 *  - cartão: abre o checkout seguro do provedor em nova aba.
 */
export default function PayOrder({ orderId, onPaid }: { orderId: number; onPaid?: () => void }) {
  const qc = useQueryClient();
  const [copied, setCopied] = useState(false);

  const start = useMutation({
    mutationFn: async (method: 'pix' | 'card') => (await api.post<Payment>(`/orders/${orderId}/pay`, { method })).data,
    onSuccess: (payment) => {
      qc.invalidateQueries({ queryKey: ['payment', orderId] });
      if (payment.method === 'card' && payment.checkout_url) window.open(payment.checkout_url, '_blank', 'noopener');
    },
  });

  const status = useQuery({
    queryKey: ['payment', orderId],
    enabled: start.isSuccess,
    // Pix: consulta o provedor (refresh) a cada 5 s até confirmar; funciona mesmo sem webhook público em dev.
    refetchInterval: (q) => (q.state.data?.order_status === 'pending' ? 5000 : false),
    queryFn: async () => (await api.post<PaymentState>(`/orders/${orderId}/payment/refresh`)).data,
  });

  const paid = status.data && status.data.order_status !== 'pending' && status.data.order_status !== 'cancelled';

  useEffect(() => {
    if (paid) {
      qc.invalidateQueries({ queryKey: ['my-orders'] });
      onPaid?.();
    }
  }, [paid, qc, onPaid]);

  const payment = start.data;

  if (paid) return <p className="ok">✅ Pagamento confirmado!</p>;

  return (
    <div className="box">
      {!payment && (
        <div className="actions">
          <strong>Pagar agora:</strong>
          <button onClick={() => start.mutate('pix')} disabled={start.isPending}>
            Pix
          </button>
          <button onClick={() => start.mutate('card')} disabled={start.isPending}>
            Cartão
          </button>
        </div>
      )}
      {start.isError && <p className="error">{errorMessage(start.error)}</p>}

      {payment?.method === 'pix' && (
        <div>
          <p>
            <strong>Escaneie o QR Code ou copie o código Pix</strong>
          </p>
          {payment.pix_qr_base64 && <img width={200} height={200} alt="QR Code Pix" src={`data:image/png;base64,${payment.pix_qr_base64}`} />}
          {payment.pix_copy_paste && (
            <div className="actions">
              <code>{payment.pix_copy_paste.slice(0, 40)}…</code>
              <button
                onClick={async () => {
                  await navigator.clipboard.writeText(payment.pix_copy_paste ?? '');
                  setCopied(true);
                }}
              >
                {copied ? 'Copiado!' : 'Copiar código'}
              </button>
            </div>
          )}
          <p className="muted small">Aguardando pagamento… esta tela atualiza sozinha.</p>
        </div>
      )}

      {payment?.method === 'card' && (
        <p>
          Abrimos o checkout em outra aba.{' '}
          {payment.checkout_url && (
            <a href={payment.checkout_url} target="_blank" rel="noreferrer">
              Abrir novamente
            </a>
          )}
          <span className="muted small"> Esta tela atualiza sozinha quando o pagamento for aprovado.</span>
        </p>
      )}
    </div>
  );
}
