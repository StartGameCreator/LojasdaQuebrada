import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, dateTime } from '../lib/api';
import { useAuth } from '../hooks/useAuth';

interface Item {
  id: string;
  kind: string | null;
  title: string;
  body: string;
  url: string;
  read_at: string | null;
  created_at: string;
}

/** Sino de notificações: contador de não lidas, lista, marcar como lida e preferência de e-mail. */
export default function NotificationBell() {
  const { user } = useAuth();
  const qc = useQueryClient();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);

  const { data } = useQuery({
    queryKey: ['notifications'],
    refetchInterval: 30_000,
    queryFn: async () => (await api.get<{ unread: number; data: Item[] }>('/notifications')).data,
  });

  const refresh = () => qc.invalidateQueries({ queryKey: ['notifications'] });
  const readAll = useMutation({ mutationFn: () => api.post('/notifications/read-all'), onSuccess: refresh });
  const readOne = useMutation({ mutationFn: (id: string) => api.post(`/notifications/${id}/read`), onSuccess: refresh });
  const prefs = useMutation({
    mutationFn: (notify_email: boolean) => api.put('/me/preferences', { notify_email }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['me'] }),
  });

  const unread = data?.unread ?? 0;

  const openItem = (n: Item) => {
    if (!n.read_at) readOne.mutate(n.id);
    setOpen(false);
    navigate(n.url);
  };

  return (
    <div className="bell">
      <button className="link" onClick={() => setOpen(!open)} aria-label="Notificações" aria-expanded={open}>
        🔔{unread > 0 && <span className="pill"> {unread > 9 ? '9+' : unread}</span>}
      </button>

      {open && (
        <div className="bell__panel">
          <div className="cart-line">
            <strong>Notificações</strong>
            {unread > 0 && (
              <button className="link small" onClick={() => readAll.mutate()}>
                Marcar todas como lidas
              </button>
            )}
          </div>

          {data?.data.length === 0 && <p className="muted small">Nada por aqui ainda.</p>}
          <ul className="bell__list">
            {data?.data.map((n) => (
              <li key={n.id} className={n.read_at ? '' : 'bell__item--new'}>
                <button className="link" onClick={() => openItem(n)}>
                  <strong>{n.title}</strong>
                  <span className="small">{n.body}</span>
                  <span className="muted small">{dateTime(n.created_at)}</span>
                </button>
              </li>
            ))}
          </ul>

          <label className="small">
            <input type="checkbox" checked={user?.notify_email ?? true} onChange={(e) => prefs.mutate(e.target.checked)} /> Receber também por e-mail
          </label>
        </div>
      )}
    </div>
  );
}
