import { code128Path, code128ViewWidth, encodeCode128B } from '../lib/code128';
import type { ShippingLabel as Label } from '../types';

function Barcode({ value }: { value: string }) {
  const code = encodeCode128B(value);
  return (
    <svg className="label__bars" viewBox={`0 0 ${code128ViewWidth(code)} 1`} preserveAspectRatio="none" role="img" aria-label={`Código de barras ${value}`}>
      <path d={code128Path(code)} fill="#000" />
    </svg>
  );
}

/** Uma etiqueta de 100 × 150 mm (impressoras térmicas). Sempre preto no branco, independente do tema. */
export default function ShippingLabel({ label }: { label: Label }) {
  const pickup = label.delivery_method === 'pickup';
  const { sender, recipient } = label;
  const senderLine = [sender.address, sender.neighborhood].filter(Boolean).join(' - ');

  return (
    <article className="label">
      <header className="label__head">
        <strong>Pedido #{label.order_id}</strong>
        <span className="label__tag">{pickup ? 'RETIRADA' : 'ENTREGA LOCAL'}</span>
      </header>

      <section className="label__block">
        <small>DESTINATÁRIO</small>
        <p className="label__name">{recipient.name}</p>
        {pickup ? (
          <p className="label__addr">Cliente retira na loja</p>
        ) : (
          <p className="label__addr">{recipient.address ?? 'Endereço não informado'}</p>
        )}
        {recipient.phone && <p>Tel.: {recipient.phone}</p>}
      </section>

      <section className="label__block">
        <small>REMETENTE</small>
        <p className="label__sender">
          <strong>{sender.name}</strong>
          <br />
          {senderLine && <>{senderLine}<br /></>}
          {sender.city}/{sender.state}
          {sender.zip && <> · CEP {sender.zip}</>}
          {sender.phone && <> · {sender.phone}</>}
        </p>
      </section>

      <section className="label__block label__items">
        <small>CONTEÚDO ({label.total_quantity} {label.total_quantity === 1 ? 'item' : 'itens'})</small>
        <ul>
          {label.items.slice(0, 6).map((i, idx) => (
            <li key={idx}>
              {i.quantity}× {i.title}
              {i.variant && ` (${i.variant})`}
            </li>
          ))}
          {label.items.length > 6 && <li>… e mais {label.items.length - 6}</li>}
        </ul>
      </section>

      {label.tracking_code && (
        <p className="label__track">
          {label.carrier} · Rastreio {label.tracking_code}
        </p>
      )}

      <footer className="label__foot">
        <Barcode value={label.code} />
        <span className="label__code">{label.code}</span>
      </footer>
    </article>
  );
}
