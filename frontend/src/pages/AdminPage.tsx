import { useState } from 'react';
import { Navigate } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, errorMessage } from '../lib/api';
import { useAuth } from '../hooks/useAuth';
import type { User } from '../types';

interface Overview {
  users: number;
  sellers: number;
  stores: number;
  products: number;
  orders: number;
  orders_total: number;
}

interface AdminUser extends Omit<User, 'store'> {
  store?: { id: number; name: string } | null;
}

/** Painel do Master (desenvolvedor): números gerais e gestão de usuários. */
export default function AdminPage() {
  const { user, loading } = useAuth();
  const qc = useQueryClient();
  const [q, setQ] = useState('');
  const [error, setError] = useState<string | null>(null);
  const isMaster = user?.role === 'master';

  const overview = useQuery({
    queryKey: ['admin-overview'],
    enabled: isMaster,
    queryFn: async () => (await api.get<Overview>('/admin/overview')).data,
  });
  const users = useQuery({
    queryKey: ['admin-users', q],
    enabled: isMaster,
    queryFn: async () => (await api.get<{ data: AdminUser[] }>('/admin/users', { params: { q } })).data.data,
  });

  const setRole = useMutation({
    mutationFn: ({ id, role }: { id: number; role: string }) => api.patch(`/admin/users/${id}`, { role }),
    onSuccess: () => {
      setError(null);
      qc.invalidateQueries({ queryKey: ['admin-users'] });
      qc.invalidateQueries({ queryKey: ['admin-overview'] });
    },
    onError: (e) => setError(errorMessage(e)),
  });

  if (loading) return <p>Carregando…</p>;
  if (!isMaster) return <Navigate to="/" replace />;

  const o = overview.data;

  return (
    <section>
      <h1>Administração (Master)</h1>

      {o && (
        <div className="stats">
          <div className="stat"><span className="muted">Usuários</span><strong>{o.users}</strong></div>
          <div className="stat"><span className="muted">Lojistas</span><strong>{o.sellers}</strong></div>
          <div className="stat"><span className="muted">Lojas</span><strong>{o.stores}</strong></div>
          <div className="stat"><span className="muted">Anúncios</span><strong>{o.products}</strong></div>
          <div className="stat"><span className="muted">Pedidos</span><strong>{o.orders}</strong></div>
          <div className="stat"><span className="muted">Vendas (sem canceladas)</span><strong>{o.orders_total.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}</strong></div>
        </div>
      )}

      <h2>Usuários</h2>
      <div className="filters">
        <input placeholder="Buscar por nome ou e-mail" value={q} onChange={(e) => setQ(e.target.value)} />
      </div>
      {error && <p className="error">{error}</p>}

      <table className="table">
        <thead>
          <tr><th>Nome</th><th>E-mail</th><th>Loja</th><th>Perfil</th></tr>
        </thead>
        <tbody>
          {users.data?.map((u) => (
            <tr key={u.id}>
              <td>{u.name}</td>
              <td>{u.email}</td>
              <td>{u.store?.name ?? '—'}</td>
              <td>
                <select value={u.role} onChange={(e) => setRole.mutate({ id: u.id, role: e.target.value })}>
                  <option value="buyer">Comprador</option>
                  <option value="seller">Lojista</option>
                  <option value="master">Master</option>
                </select>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </section>
  );
}
