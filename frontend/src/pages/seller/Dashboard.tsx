import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { api, brl, REPUTATION_LABEL } from '../../lib/api';
import type { Dashboard as DashboardData } from '../../types';

function Stat({ label, value, to }: { label: string; value: string | number; to?: string }) {
  const body = (
    <div className="stat">
      <span className="muted small">{label}</span>
      <strong>{value}</strong>
    </div>
  );
  return to ? <Link to={to}>{body}</Link> : body;
}

export default function Dashboard() {
  const { data, isLoading, isError } = useQuery({
    queryKey: ['seller-dashboard'],
    queryFn: async () => (await api.get<DashboardData>('/seller/dashboard')).data,
  });

  if (isLoading) return <p>Carregando…</p>;
  if (isError || !data) return <p className="error">Não foi possível carregar o resumo.</p>;

  const max = Math.max(1, ...data.daily.map((d) => d.revenue));
  const rep = REPUTATION_LABEL[data.reputation.level];

  return (
    <section>
      <h1>Resumo — últimos {data.period_days} dias</h1>

      <div className="stats">
        <Stat label="Vendas" value={brl(data.revenue)} />
        <Stat label="Você recebe (líquido)" value={brl(data.net)} />
        <Stat label="Pedidos" value={data.orders_count} />
        <Stat label="Ticket médio" value={brl(data.avg_ticket)} />
      </div>

      <h2>Pendências</h2>
      <div className="stats">
        <Stat label="Para preparar/enviar" value={data.to_ship} to="/vendedor/vendas" />
        <Stat label="Perguntas sem resposta" value={data.unanswered_questions} to="/vendedor/perguntas" />
        <div className="stat">
          <span className="muted small">Reputação</span>
          <strong style={{ color: rep.color }}>{rep.text}</strong>
        </div>
      </div>

      <h2>Vendas por dia</h2>
      <div className="bars" role="img" aria-label="Vendas por dia">
        {data.daily.map((d) => (
          <div key={d.date} className="bars__col" title={`${d.date}: ${brl(d.revenue)} (${d.orders} pedidos)`}>
            <div className="bars__bar" style={{ height: `${(d.revenue / max) * 100}%` }} />
          </div>
        ))}
      </div>

      <div className="two-cols">
        <div className="box">
          <h3>Mais vendidos</h3>
          {data.top_products.length === 0 && <p className="muted">Sem vendas no período.</p>}
          {data.top_products.map((p) => (
            <div className="cart-line" key={p.product_id}>
              <span>{p.title}</span>
              <span className="muted small">{p.quantity} un · {brl(p.revenue)}</span>
            </div>
          ))}
        </div>

        <div className="box">
          <h3>Estoque baixo</h3>
          {data.low_stock.length === 0 && <p className="muted">Tudo certo por aqui.</p>}
          {data.low_stock.map((p) => (
            <div className="cart-line" key={p.id}>
              <Link to={`/vendedor/anuncios/${p.id}`}>{p.title}</Link>
              <span className={p.stock === 0 ? 'error' : 'muted'}>{p.stock} un</span>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}
