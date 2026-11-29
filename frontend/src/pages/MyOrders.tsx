import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, brl, dateTime, errorMessage, STATUS_LABEL } from '../lib/api';
import PayOrder from '../components/PayOrder';
import OrderChat from '../components/OrderChat';
import InvoiceCard from '../components/InvoiceCard';
import { useUnreadMessages } from '../hooks/useUnreadMessages';
import type { Order, Paginated } from '../types';

function ReviewForm({ order, productId, onDone }: { order: Order; productId: number; onDone: () => void }) {
  const [rating, setRating] = useState(5);
  const [comment, setComment] = useState('');

  const send = useMutation({
    mutationFn: () => api.post(`/orders/${order.id}/reviews`, { product_id: productId, rating, comment }),
    onSuccess: onDone,
  });

  return (
    <div className="actions">
      <select value={rating} onChange={(e) => setRating(Number(e.target.value))}>
        {[5, 4, 3, 2, 1].map((n) => (
          <option key={n} value={n}>
            {'★'.repeat(n)}
          </option>
        ))}
      </select>
      <input placeholder="Comentário (opcional)" value={comment} onChange={(e) => setComment(e.target.value)} />
      <button onClick={() => send.mutate()} disabled={send.isPending}>
        Avaliar
      </button>
      {send.isError && <span className="error small">{errorMessage(send.error)}</span>}
    </div>
  );
}

export default function MyOrders() {
  const qc = useQueryClient();
  const [chatFor, setChatFor] = useState<number | null>(null);
  const [invoiceFor, setInvoiceFor] = useState<number | null>(null);
  const unread = useUnreadMessages();

  const { data, isLoading } = useQuery({
    queryKey: ['my-orders'],
    queryFn: async () => (await api.get<Paginated<Order>>('/orders')).data,
  });

  const cancel = useMutation({
    mutationFn: (id: number) => api.post(`/orders/${id}/cancel`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['my-orders'] }),
  });

  if (isLoading) return <p>Carregando…</p>;

  return (
    <section>
      <h1>Minhas compras</h1>
      {data?.data.length === 0 && <p className="muted">Você ainda não fez pedidos.</p>}

      {data?.data.map((o) => (
        <div className="box" key={o.id}>
          <div className="cart-line">
            <strong>
              Pedido #{o.id} · {o.store?.name}
            </strong>
            <span className="badge">{STATUS_LABEL[o.status]}</span>
            <span className="muted small">{dateTime(o.created_at)}</span>
          </div>

          {o.items.map((i) => {
            const reviewed = o.reviews?.some((r) => r.product_id === i.product_id);
            return (
              <div key={i.id}>
                <div className="cart-line">
                  <span>
                    {i.quantity}× {i.title}{i.variant_label && <span className="muted small"> ({i.variant_label})</span>}
                  </span>
                  <span>{brl(Number(i.unit_price) * i.quantity)}</span>
                </div>
                {o.status === 'completed' &&
                  (reviewed ? (
                    <p className="muted small">Você já avaliou este produto.</p>
                  ) : (
                    <ReviewForm order={o} productId={i.product_id} onDone={() => qc.invalidateQueries({ queryKey: ['my-orders'] })} />
                  ))}
              </div>
            );
          })}

          <p className="small">
            {o.delivery_method === 'pickup' ? 'Retirada na loja' : `Entrega local: ${o.delivery_address?.text ?? ''}`}
            {Number(o.discount) > 0 && ` · desconto ${brl(o.discount)}`} · <strong>Total {brl(o.total)}</strong>
          </p>
          {o.tracking_code && <p className="small">Rastreio: {o.carrier} {o.tracking_code}</p>}
          {o.cancel_reason && <p className="error small">Motivo do cancelamento: {o.cancel_reason}</p>}

          {o.status === 'pending' && o.payment_method !== 'on_pickup' && <PayOrder orderId={o.id} />}
          {o.status === 'pending' && o.payment_method === 'on_pickup' && <p className="muted small">Pagamento na retirada/entrega.</p>}

          <button className="link" onClick={() => setChatFor(chatFor === o.id ? null : o.id)}>
            {chatFor === o.id ? 'Fechar mensagens' : 'Mensagens'}
            {!!unread[o.id] && <span className="pill"> {unread[o.id]}</span>}
          </button>
          {chatFor === o.id && <OrderChat orderId={o.id} />}
          {o.status !== 'pending' && o.status !== 'cancelled' && (
            <button className="link" onClick={() => setInvoiceFor(invoiceFor === o.id ? null : o.id)}>
              {invoiceFor === o.id ? 'Ocultar nota fiscal' : 'Nota fiscal'}
            </button>
          )}
          {invoiceFor === o.id && <InvoiceCard orderId={o.id} />}

          {(o.status === 'pending' || o.status === 'paid') && (
            <button className="link danger" onClick={() => confirm('Cancelar este pedido?') && cancel.mutate(o.id)}>
              Cancelar pedido
            </button>
          )}
        </div>
      ))}
      {cancel.isError && <p className="error">{errorMessage(cancel.error)}</p>}
    </section>
  );
}
