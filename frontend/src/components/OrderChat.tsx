import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, dateTime, errorMessage } from '../lib/api';
import { useAuth } from '../hooks/useAuth';

interface Message {
  id: number;
  user_id: number;
  body: string;
  created_at: string;
  author?: { id: number; name: string };
}

/** Conversa pós-venda de um pedido. Atualiza sozinha a cada 15 s enquanto está aberta. */
export default function OrderChat({ orderId }: { orderId: number }) {
  const { user } = useAuth();
  const qc = useQueryClient();
  const [text, setText] = useState('');
  const bottom = useRef<HTMLDivElement>(null);

  const { data } = useQuery({
    queryKey: ['order-messages', orderId],
    refetchInterval: 15_000,
    queryFn: async () => (await api.get<{ data: Message[] }>(`/orders/${orderId}/messages`)).data.data,
  });

  const send = useMutation({
    mutationFn: () => api.post(`/orders/${orderId}/messages`, { body: text }),
    onSuccess: () => {
      setText('');
      qc.invalidateQueries({ queryKey: ['order-messages', orderId] });
    },
  });

  // Abrir a conversa marca as mensagens como lidas: atualiza os contadores.
  useEffect(() => {
    qc.invalidateQueries({ queryKey: ['unread-messages'] });
  }, [data?.length, qc]);

  useEffect(() => {
    bottom.current?.scrollIntoView({ block: 'nearest' });
  }, [data?.length]);

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    if (text.trim()) send.mutate();
  };

  return (
    <div className="chat">
      <div className="chat__list">
        {data?.length === 0 && <p className="muted small">Nenhuma mensagem ainda. Tire dúvidas sobre o pedido aqui.</p>}
        {data?.map((m) => (
          <div key={m.id} className={`chat__msg ${m.user_id === user?.id ? 'chat__msg--me' : ''}`}>
            <span className="muted small">
              {m.user_id === user?.id ? 'Você' : m.author?.name} · {dateTime(m.created_at)}
            </span>
            <p>{m.body}</p>
          </div>
        ))}
        <div ref={bottom} />
      </div>
      <form className="actions" onSubmit={onSubmit}>
        <input className="grow" value={text} onChange={(e) => setText(e.target.value)} placeholder="Escreva uma mensagem" maxLength={2000} />
        <button type="submit" disabled={send.isPending || !text.trim()}>
          Enviar
        </button>
      </form>
      {send.isError && <p className="error small">{errorMessage(send.error)}</p>}
    </div>
  );
}
