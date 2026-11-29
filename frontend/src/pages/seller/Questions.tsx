import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, dateTime, errorMessage } from '../../lib/api';
import type { Paginated, Question } from '../../types';

function QuestionItem({ q }: { q: Question }) {
  const qc = useQueryClient();
  const [answer, setAnswer] = useState('');

  const refresh = () => {
    qc.invalidateQueries({ queryKey: ['seller-questions'] });
    qc.invalidateQueries({ queryKey: ['seller-dashboard'] });
  };

  const send = useMutation({ mutationFn: () => api.put(`/seller/questions/${q.id}/answer`, { answer }), onSuccess: refresh });
  const remove = useMutation({ mutationFn: () => api.delete(`/seller/questions/${q.id}`), onSuccess: refresh });

  return (
    <div className="box">
      <p className="small muted">
        <Link to={`/produto/${q.product?.slug}`}>{q.product?.title}</Link> · {q.author?.name} · {dateTime(q.created_at)}
      </p>
      <p>
        <strong>{q.question}</strong>
      </p>
      {q.answer ? (
        <p className="muted">↳ {q.answer}</p>
      ) : (
        <div className="actions">
          <input className="grow" placeholder="Escreva a resposta" value={answer} onChange={(e) => setAnswer(e.target.value)} />
          <button onClick={() => send.mutate()} disabled={send.isPending || answer.trim().length < 2}>
            Responder
          </button>
        </div>
      )}
      <button className="link danger" onClick={() => confirm('Excluir pergunta?') && remove.mutate()}>
        Excluir
      </button>
      {send.isError && <p className="error small">{errorMessage(send.error)}</p>}
    </div>
  );
}

export default function Questions() {
  const [status, setStatus] = useState<'unanswered' | 'answered'>('unanswered');

  const { data, isLoading } = useQuery({
    queryKey: ['seller-questions', status],
    queryFn: async () => (await api.get<Paginated<Question>>('/seller/questions', { params: { status } })).data,
  });

  return (
    <section>
      <h1>Perguntas</h1>
      <div className="filters">
        <button className={status === 'unanswered' ? '' : 'link'} onClick={() => setStatus('unanswered')}>
          Sem resposta
        </button>
        <button className={status === 'answered' ? '' : 'link'} onClick={() => setStatus('answered')}>
          Respondidas
        </button>
      </div>
      <p className="muted small">Responder rápido melhora sua reputação.</p>

      {isLoading && <p>Carregando…</p>}
      {data?.data.length === 0 && <p className="muted">Nada por aqui.</p>}
      {data?.data.map((q) => <QuestionItem key={q.id} q={q} />)}
    </section>
  );
}
