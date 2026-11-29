import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import ShippingLabel from '../../components/ShippingLabel';
import { api, errorMessage } from '../../lib/api';
import type { ShippingLabel as Label } from '../../types';

/** /vendedor/etiquetas?ids=1,2,3 — uma etiqueta 10x15 cm por página. No diálogo de impressão dá para "Salvar como PDF". */
export default function PrintLabels() {
  const [params] = useSearchParams();
  const qc = useQueryClient();
  const [labels, setLabels] = useState<Label[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const ids = (params.get('ids') ?? '').split(',').map(Number).filter(Boolean);
    if (ids.length === 0) {
      setError('Nenhum pedido selecionado.');
      return;
    }
    api
      .post<Label[]>('/seller/orders/labels', { ids })
      .then((r) => {
        setLabels(r.data);
        qc.invalidateQueries({ queryKey: ['seller-orders'] });
      })
      .catch((e) => setError(errorMessage(e)));
  }, [params, qc]);

  return (
    <section>
      {/* Só vale enquanto esta tela está aberta: define o papel como 100 × 150 mm e esconde o menu ao imprimir. */}
      <style>{`
        @page { size: 100mm 150mm; margin: 0; }
        @media print {
          .header, .seller__nav, .no-print { display: none !important; }
          body { background: #fff; }
          .container { max-width: none; padding: 0; }
          .seller { display: block; }
        }
      `}</style>

      <div className="no-print">
        <h1>Etiquetas de envio</h1>
        <p className="muted">
          Formato 10 × 15 cm. Na janela de impressão escolha a impressora térmica, ou "Salvar como PDF" com margens em "Nenhuma" e escala 100%.
        </p>
        <div className="actions">
          <button onClick={() => window.print()} disabled={!labels}>
            Imprimir {labels ? `(${labels.length})` : ''}
          </button>
          <Link to="/vendedor/vendas">← Voltar às vendas</Link>
        </div>
        {error && <p className="error">{error}</p>}
        {!labels && !error && <p>Gerando etiquetas…</p>}
      </div>

      <div className="label-sheet">
        {labels?.map((l) => (
          <ShippingLabel key={l.order_id} label={l} />
        ))}
      </div>
    </section>
  );
}
