import { useQuery } from '@tanstack/react-query';
import { api, dateTime, REPUTATION_LABEL } from '../../lib/api';
import Stars from '../../components/Stars';
import type { Paginated, Reputation as ReputationData, Review } from '../../types';

const pct = (v: number) => `${(v * 100).toFixed(1).replace('.', ',')}%`;

export default function Reputation() {
  const rep = useQuery({
    queryKey: ['seller-reputation'],
    queryFn: async () => (await api.get<ReputationData>('/seller/reputation')).data,
  });
  const reviews = useQuery({
    queryKey: ['seller-reviews'],
    queryFn: async () => (await api.get<Paginated<Review>>('/seller/reviews')).data,
  });

  const r = rep.data;
  const level = r ? REPUTATION_LABEL[r.level] : null;

  return (
    <section>
      <h1>Reputação</h1>

      {r && level && (
        <>
          <div className="box">
            <h2 style={{ color: level.color, margin: 0 }}>{level.text}</h2>
            {r.level === 'new' && <p className="muted small">Complete 5 vendas com avaliação para receber sua classificação.</p>}
          </div>

          <div className="stats">
            <div className="stat">
              <span className="muted small">Nota média</span>
              <strong>{r.rating ? <Stars value={r.rating} count={r.reviews_count} /> : '—'}</strong>
            </div>
            <div className="stat">
              <span className="muted small">Vendas concluídas</span>
              <strong>{r.completed_orders}</strong>
            </div>
            <div className="stat">
              <span className="muted small">Cancelamentos (90 dias)</span>
              <strong>{pct(r.cancellation_rate)}</strong>
            </div>
            <div className="stat">
              <span className="muted small">Perguntas respondidas (90 dias)</span>
              <strong>{pct(r.answer_rate)}</strong>
            </div>
          </div>
        </>
      )}

      <h2>Avaliações recebidas</h2>
      {reviews.data?.data.length === 0 && <p className="muted">Ainda não há avaliações.</p>}
      {reviews.data?.data.map((rv) => (
        <div className="box" key={rv.id}>
          <Stars value={rv.rating} />
          <p>{rv.comment || <span className="muted">Sem comentário</span>}</p>
          <p className="muted small">
            {rv.author?.name} · {rv.product?.title} · {dateTime(rv.created_at)}
          </p>
        </div>
      ))}
    </section>
  );
}
