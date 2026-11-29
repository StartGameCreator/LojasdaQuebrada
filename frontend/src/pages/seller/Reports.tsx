import { useState } from 'react';
import { downloadFile, errorMessage } from '../../lib/api';

const iso = (d: Date) => d.toISOString().slice(0, 10);
const daysAgo = (n: number) => iso(new Date(Date.now() - n * 86_400_000));

interface ReportCardProps {
  title: string;
  text: string;
  busy: boolean;
  onDownload: () => void;
}

function ReportCard({ title, text, busy, onDownload }: ReportCardProps) {
  return (
    <div className="box">
      <h3>{title}</h3>
      <p className="muted small">{text}</p>
      <button onClick={onDownload} disabled={busy}>
        {busy ? 'Gerando…' : 'Baixar CSV'}
      </button>
    </div>
  );
}

export default function Reports() {
  const [from, setFrom] = useState(daysAgo(29));
  const [to, setTo] = useState(iso(new Date()));
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const run = async (kind: 'sales' | 'financial' | 'products', usesPeriod: boolean) => {
    setBusy(kind);
    setError(null);
    try {
      await downloadFile(`/seller/reports/${kind}`, `${kind}.csv`, usesPeriod ? { from, to } : undefined);
    } catch (e) {
      // Erros de download chegam como Blob; mostramos uma mensagem genérica se não houver texto.
      setError(errorMessage(e, 'Não foi possível gerar o relatório. Confira o período (máximo de 1 ano).'));
    } finally {
      setBusy(null);
    }
  };

  return (
    <section>
      <h1>Relatórios</h1>
      <p className="muted">Arquivos CSV que abrem direto no Excel ou Google Planilhas.</p>

      <div className="box actions">
        <label>
          De
          <input type="date" value={from} max={to} onChange={(e) => setFrom(e.target.value)} />
        </label>
        <label>
          Até
          <input type="date" value={to} min={from} onChange={(e) => setTo(e.target.value)} />
        </label>
      </div>

      <div className="two-cols">
        <ReportCard
          title="Vendas"
          text="Uma linha por pedido no período: itens, valores, comissão, líquido, nota fiscal e rastreio."
          busy={busy === 'sales'}
          onDownload={() => run('sales', true)}
        />
        <ReportCard
          title="Financeiro por dia"
          text="Total diário de pedidos pagos: vendas, descontos, frete, comissão e valor líquido."
          busy={busy === 'financial'}
          onDownload={() => run('financial', true)}
        />
        <ReportCard
          title="Estoque e anúncios"
          text="Situação atual de todos os anúncios e variações: preço, estoque, vendidos e visitas."
          busy={busy === 'products'}
          onDownload={() => run('products', false)}
        />
      </div>

      {error && <p className="error">{error}</p>}
    </section>
  );
}
