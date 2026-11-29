import { NavLink, Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '../../hooks/useAuth';

const LINKS = [
  { to: '/vendedor', label: 'Resumo', end: true },
  { to: '/vendedor/anuncios', label: 'Anúncios' },
  { to: '/vendedor/vendas', label: 'Vendas' },
  { to: '/vendedor/perguntas', label: 'Perguntas' },
  { to: '/vendedor/cupons', label: 'Cupons' },
  { to: '/vendedor/reputacao', label: 'Reputação' },
  { to: '/vendedor/relatorios', label: 'Relatórios' },
  { to: '/vendedor/loja', label: 'Minha loja' },
  { to: '/vendedor/pagamentos', label: 'Receber pagamentos' },
  { to: '/vendedor/integracoes', label: 'Integrações (ERP)' },
];

/** Moldura do painel: barra lateral + conteúdo. Sem loja cadastrada, só libera "Minha loja". */
export default function SellerLayout() {
  const { user, loading } = useAuth();
  const { pathname } = useLocation();

  if (loading) return <p>Carregando…</p>;
  if (!user || user.role !== 'seller') return <Navigate to="/login" replace />;
  if (!user.store && pathname !== '/vendedor/loja') return <Navigate to="/vendedor/loja" replace />;

  return (
    <div className="seller">
      <aside className="seller__nav">
        <strong className="small muted">{user.store?.name ?? 'Nova loja'}</strong>
        {LINKS.map((l) => (
          <NavLink key={l.to} to={l.to} end={l.end} className={({ isActive }) => (isActive ? 'on' : '')}>
            {l.label}
          </NavLink>
        ))}
      </aside>
      <div className="seller__content">
        <Outlet />
      </div>
    </div>
  );
}
