import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api, brl, errorMessage } from '../lib/api';
import { useAuth } from '../hooks/useAuth';
import { useCart } from '../hooks/useCart';
import PayOrder from '../components/PayOrder';
import type { Order, PaymentMethod } from '../types';

type Method = 'pickup' | 'local_delivery';

export default function CartPage() {
  const { lines, byStore, total, remove, clearStore } = useCart();
  const { user } = useAuth();
  const navigate = useNavigate();
  const [methods, setMethods] = useState<Record<number, Method>>({});
  const [payments, setPayments] = useState<Record<number, PaymentMethod>>({});
  const [coupons, setCoupons] = useState<Record<number, string>>({});
  const [address, setAddress] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  /** Pedidos criados que ainda precisam de pagamento online. */
  const [toPay, setToPay] = useState<{ id: number; store: string }[]>([]);
  const [placed, setPlaced] = useState(0);

  const needsAddress = Object.values(methods).includes('local_delivery');

  /** Forma de pagamento padrão de cada loja: online se ela aceitar, senão na retirada. */
  const paymentFor = (storeId: number, accepts: { online?: boolean; pickup?: boolean }): PaymentMethod =>
    payments[storeId] ?? (accepts.online ? 'pix' : 'on_pickup');

  const checkout = async () => {
    if (!user) return navigate('/login');
    setBusy(true);
    setError(null);

    // Um pedido por loja; as que já deram certo saem do carrinho mesmo se outra falhar.
    for (const [storeId, storeLines] of byStore) {
      const store = storeLines[0].product.store;
      const method = methods[storeId] ?? 'pickup';
      const payment = paymentFor(storeId, { online: store.accepts_online_payments, pickup: store.accepts_pay_on_pickup });
      try {
        const { data: order } = await api.post<Order>('/orders', {
          store_id: storeId,
          delivery_method: method,
          delivery_address: method === 'local_delivery' ? { text: address } : null,
          coupon_code: coupons[storeId]?.trim() || null,
          payment_method: payment,
          items: storeLines.map((l) => ({
            product_id: l.product.id,
            variant_id: l.variant?.id ?? null,
            quantity: l.quantity,
          })),
        });
        clearStore(storeId);
        setPlaced((n) => n + 1);
        if (payment !== 'on_pickup') setToPay((list) => [...list, { id: order.id, store: store.name }]);
      } catch (e) {
        setError(`${store.name}: ${errorMessage(e)}`);
        break;
      }
    }
    setBusy(false);
  };

  if (lines.length === 0) {
    if (placed === 0) return <p>Seu carrinho está vazio.</p>;
    return (
      <section>
        <h1>{placed} pedido(s) enviado(s)! 🎉</h1>
        {toPay.map((o) => (
          <div key={o.id}>
            <h3>
              Pedido #{o.id} · {o.store}
            </h3>
            <PayOrder orderId={o.id} />
          </div>
        ))}
        {toPay.length === 0 && <p>Você combinou o pagamento na retirada/entrega. Acompanhe em “Minhas compras”.</p>}
        <button className="link" onClick={() => navigate('/compras')}>
          Ir para Minhas compras
        </button>
      </section>
    );
  }

  return (
    <section>
      <h1>Carrinho</h1>

      {[...byStore].map(([storeId, storeLines]) => {
        const store = storeLines[0].product.store;
        const online = !!store.accepts_online_payments;
        const pickup = store.accepts_pay_on_pickup !== false;
        return (
          <div className="box" key={storeId}>
            <h3>{store.name}</h3>
            {storeLines.map((l) => (
              <div className="cart-line" key={`${l.product.id}-${l.variant?.id ?? 0}`}>
                <span>
                  {l.quantity}× {l.product.title}
                  {l.variant && <span className="muted small"> ({l.variant.label})</span>}
                </span>
                <span>{brl(Number(l.variant?.current_price ?? l.product.current_price) * l.quantity)}</span>
                <button className="link" onClick={() => remove(l.product.id, l.variant?.id)}>
                  remover
                </button>
              </div>
            ))}
            <div className="actions">
              <label>
                Entrega
                <select value={methods[storeId] ?? 'pickup'} onChange={(e) => setMethods({ ...methods, [storeId]: e.target.value as Method })}>
                  <option value="pickup">Retirar na loja</option>
                  <option value="local_delivery">Entrega local</option>
                </select>
              </label>
              <label>
                Pagamento
                <select
                  value={paymentFor(storeId, { online, pickup })}
                  onChange={(e) => setPayments({ ...payments, [storeId]: e.target.value as PaymentMethod })}
                >
                  {online && <option value="pix">Pix</option>}
                  {online && <option value="card">Cartão / checkout seguro</option>}
                  {pickup && <option value="on_pickup">Pagar na retirada/entrega</option>}
                </select>
              </label>
              <label>
                Cupom
                <input placeholder="Cupom da loja" value={coupons[storeId] ?? ''} onChange={(e) => setCoupons({ ...coupons, [storeId]: e.target.value.toUpperCase() })} />
              </label>
            </div>
          </div>
        );
      })}

      {needsAddress && (
        <input className="full" placeholder="Endereço para entrega (rua, número, bairro)" value={address} onChange={(e) => setAddress(e.target.value)} />
      )}

      <p>
        <strong>Subtotal: {brl(total)}</strong> <span className="muted small">(frete e cupom calculados ao finalizar)</span>
      </p>
      {error && <p className="error">{error}</p>}
      <button onClick={checkout} disabled={busy || (needsAddress && !address.trim())}>
        {busy ? 'Enviando…' : 'Finalizar pedido'}
      </button>
    </section>
  );
}
