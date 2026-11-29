import { Link, Outlet } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { useCart } from '../hooks/useCart';
import NotificationBell from './NotificationBell';
import ThemeToggle from './ThemeToggle';

export default function Layout() {
  const { user, logout } = useAuth();
  const { lines } = useCart();
  const count = lines.reduce((n, l) => n + l.quantity, 0);

  return (
    <>
      <header className="header">
        <div className="container header__inner">
          <Link to="/" className="logo">
            <img src="/logo-lojas-da-quebrada.png" alt="Lojas da Quebrada" width={84} height={84} />
          </Link>
          <nav className="nav">
            {user?.role === 'master' && <Link to="/admin">Admin</Link>}
            {user?.role === 'seller' && <Link to="/vendedor">Painel do vendedor</Link>}
            {user && <Link to="/compras">Minhas compras</Link>}
            {user && <NotificationBell />}
            {user ? (
              <>
                <span className="muted">Olá, {user.name.split(' ')[0]}</span>
                <button className="link" onClick={logout}>
                  Sair
                </button>
              </>
            ) : (
              <>
                <Link to="/cadastro">Crie sua conta</Link>
                <Link to="/login">Entrar</Link>
              </>
            )}
            <Link to="/carrinho">Carrinho ({count})</Link>
            <ThemeToggle />
          </nav>
        </div>
      </header>
      <main className="container">
        <Outlet />
      </main>
    </>
  );
}
