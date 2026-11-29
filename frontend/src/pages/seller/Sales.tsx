import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, brl, dateTime, errorMessage, STATUS_LABEL } from '../../lib/api';
import OrderChat from '../../components/OrderChat';
import InvoiceCard from '../../components/InvoiceCard';
import { useUnreadMessages } from '../../hooks/useUnreadMessages';
import type { Order, OrderStatus, Paginated } from '../../types';

const FILTERS: (OrderStatus | '')[] = ['', 'pending', 'paid', 'preparing', 'ready_for_pickup', 'out_for_delivery', 'completed', 'cancelled'];

/** Texto do botão para cada status de destino. */
const ACTION: Record<OrderStatus, string> = {
  pending: '',
  paid: 'Confirmar pagamento',
  preparing: 'Iniciar preparo',
  ready_for_pickup: 'Pronto para retirada',
  out_for_delivery: 'Saiu para entrega',
  completed: 'Concluir',
  cancelled: 'Cancelar pedido',
};

/** Pedidos pagos e não cancelados já podem ter etiqueta. */
const LABELABLE: OrderStatus[] = ['paid', 'preparing', 'ready_for_pickup', 'out_for_delivery', 'completed'];

export default function Sales() {
  const qc = useQueryClient();
  const [status, setStatus] = useState<OrderStatus | ''>('');
  const [q, setQ] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [chatFor, setChatFor] = useState<number | null>(null);
  const [invoiceFor, setInvoiceFor] = useState<number | null>(null);
  const unread = useUnreadMessages();

  const { data, isLoading } = useQuery({
    queryKey: ['seller-orders', status, q],
    queryFn: async () => (await api.get<Paginated<Order>>('/seller/orders', { params: { status: status || undefined, q: q || undefined } })).data,
  });

  const change = useMutation({
    mutationFn: (v: { id: number; body: Record<string, string | null> }) => api.patch(`/seller/orders/${v.id}/status`, v.body),
    onSuccess: () => {
      setError(null);
      qc.invalidateQueries({ queryKey: ['seller-orders'] });
      qc.invalidateQueries({ queryKey: ['seller-dashboard'] });
    },
    onError: (e) => setError(errorMessage(e)),
  });

  // Etiquetas ainda não impressas dos pedidos que estão para ser separados/despachados.
  const toPrint = (data?.data ?? []).filter((o) => ['paid', 'preparing'].includes(o.status) && !o.label_printed_at);

  const apply = (o: Order, next: OrderStatus) => {
    const body: Record<string, string | null> = { status: next };

    if (next === 'cancelled') {
      const reason = prompt('Motivo do cancelamento (o comprador verá):');
      if (!reason) return;
      body.cancel_reason = reason;
    }
    if (next === 'out_for_delivery') {
      body.carrier = prompt('Entregador / transportadora (opcional):') || null;
      body.tracking_code = prompt('Código de rastreio (opcional):') || null;
    }
    change.mutate({ id: o.id, body });
  };

  return (
    <section>
      <h1>Vendas</h1>

      <div className="filters">
        <input placeholder="Nº do pedido ou comprador" value={q} onChange={(e) => setQ(e.target.value)} />
        <select value={status} onChange={(e) => setStatus(e.target.value as OrderStatus | '')}>
          {FILTERS.map((s) => (
            <option key={s} value={s}>
              {s ? STATUS_LABEL[s] : 'Todos os status'}
            </option>
          ))}
        </select>
      </div>

      {toPrint.length > 0 && (
        <p>
          <Link className="button" to={`/vendedor/etiquetas?ids=${toPrint.map((o) => o.id).join(',')}`}>
            Imprimir {toPrint.length} {toPrint.length === 1 ? 'etiqueta pendente' : 'etiquetas pendentes'}
          </Link>
        </p>
      )}

      {error && <p className="error">{error}</p>}
      {isLoading && <p>Carregando…</p>}
      {data?.data.length === 0 && <p className="muted">Nenhuma venda encontrada.</p>}

      {data?.data.map((o) => (
        <div className="box" key={o.id}>
          <div className="cart-line">
            <strong>
              Pedido #{o.id} · {o.buyer?.name}
            </strong>
            <span className="badge">{STATUS_LABEL[o.status]}</span>
            <span className="muted small">{dateTime(o.created_at)}</span>
          </div>

          {o.items.map((i) => (
            <div className="cart-line" key={i.id}>
              <span>
                {i.quantity}× {i.title}{i.variant_label && <span className="muted small"> ({i.variant_label})</span>}
              </span>
              <span>{brl(Number(i.unit_price) * i.quantity)}</span>
            </div>
          ))}

          <p className="small">
            {o.delivery_method === 'pickup' ? '🏪 Cliente retira na loja' : `🛵 Entrega local: ${o.delivery_address?.text ?? ''}`}
            {o.buyer?.phone && ` · Contato: ${o.buyer.phone}`}
          </p>
          <p className="small muted">
            Subtotal {brl(o.subtotal)}
            {Number(o.discount) > 0 && ` − cupom ${brl(o.discount)}`}
            {Number(o.shipping_fee) > 0 && ` + frete ${brl(o.shipping_fee)}`} = <strong>{brl(o.total)}</strong> · comissão {brl(o.commission)} · você recebe{' '}
            <strong>{brl(Number(o.total) - Number(o.commission))}</strong>
          </p>
          {o.tracking_code && <p className="small">Rastreio: {o.carrier} {o.tracking_code}</p>}
          {o.cancel_reason && <p className="error small">Cancelado: {o.cancel_reason}</p>}

          <button className="link" onClick={() => setChatFor(chatFor === o.id ? null : o.id)}>
            {chatFor === o.id ? 'Fechar mensagens' : 'Mensagens'}
            {!!unread[o.id] && <span className="pill"> {unread[o.id]}</span>}
          </button>
          {chatFor === o.id && <OrderChat orderId={o.id} />}
          {LABELABLE.includes(o.status) && (
            <Link className="small" to={`/vendedor/etiquetas?ids=${o.id}`}>
              {' '}
              {o.label_printed_at ? `Reimprimir etiqueta (impressa em ${dateTime(o.label_printed_at)})` : 'Imprimir etiqueta'}
            </Link>
          )}
          {o.status !== 'pending' && o.status !== 'cancelled' && (
            <button className="link" onClick={() => setInvoiceFor(invoiceFor === o.id ? null : o.id)}>
              {invoiceFor === o.id ? 'Ocultar nota fiscal' : 'Nota fiscal'}
            </button>
          )}
          {invoiceFor === o.id && <InvoiceCard orderId={o.id} canManage />}

          <div className="actions">
            {o.allowed_next.map((next) => (
              <button
                key={next}
                className={next === 'cancelled' ? 'link danger' : ''}
                disabled={change.isPending}
                onClick={() => apply(o, next)}
              >
                {ACTION[next]}
              </button>
            ))}
          </div>
        </div>
      ))}
    </section>
  );
}
