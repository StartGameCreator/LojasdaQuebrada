import { Navigate, Route, Routes } from 'react-router-dom';
import type { ReactElement } from 'react';
import Layout from './components/Layout';
import Home from './pages/Home';
import ProductPage from './pages/ProductPage';
import CartPage from './pages/CartPage';
import LoginPage from './pages/LoginPage';
import RegisterPage from './pages/RegisterPage';
import MyOrders from './pages/MyOrders';
import AdminPage from './pages/AdminPage';
import SellerLayout from './pages/seller/SellerLayout';
import Dashboard from './pages/seller/Dashboard';
import Listings from './pages/seller/Listings';
import ListingForm from './pages/seller/ListingForm';
import Sales from './pages/seller/Sales';
import PrintLabels from './pages/seller/PrintLabels';
import Questions from './pages/seller/Questions';
import Coupons from './pages/seller/Coupons';
import Reputation from './pages/seller/Reputation';
import StoreSettings from './pages/seller/StoreSettings';
import Integrations from './pages/seller/Integrations';
import PaymentsSettings from './pages/seller/PaymentsSettings';
import Reports from './pages/seller/Reports';
import { useAuth } from './hooks/useAuth';

function RequireLogin({ children }: { children: ReactElement }) {
  const { user, loading } = useAuth();
  if (loading) return <p>Carregando…</p>;
  return user ? children : <Navigate to="/login" replace />;
}

export default function App() {
  return (
    <Routes>
      <Route element={<Layout />}>
        <Route index element={<Home />} />
        <Route path="produto/:slug" element={<ProductPage />} />
        <Route path="carrinho" element={<CartPage />} />
        <Route path="login" element={<LoginPage />} />
        <Route path="cadastro" element={<RegisterPage />} />
        <Route
          path="compras"
          element={
            <RequireLogin>
              <MyOrders />
            </RequireLogin>
          }
        />

        <Route path="admin" element={<AdminPage />} />

        <Route path="vendedor" element={<SellerLayout />}>
          <Route index element={<Dashboard />} />
          <Route path="anuncios" element={<Listings />} />
          <Route path="anuncios/novo" element={<ListingForm />} />
          <Route path="anuncios/:id" element={<ListingForm />} />
          <Route path="vendas" element={<Sales />} />
          <Route path="etiquetas" element={<PrintLabels />} />
          <Route path="perguntas" element={<Questions />} />
          <Route path="cupons" element={<Coupons />} />
          <Route path="reputacao" element={<Reputation />} />
          <Route path="relatorios" element={<Reports />} />
          <Route path="loja" element={<StoreSettings />} />
          <Route path="pagamentos" element={<PaymentsSettings />} />
          <Route path="integracoes" element={<Integrations />} />
        </Route>

        <Route path="*" element={<Navigate to="/" replace />} />
      </Route>
    </Routes>
  );
}
