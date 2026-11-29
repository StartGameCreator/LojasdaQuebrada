import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { api, errorMessage } from '../lib/api';
import { useAuth } from '../hooks/useAuth';

export default function RegisterPage() {
  const navigate = useNavigate();
  const { startSession } = useAuth();
  const [form, setForm] = useState({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    role: 'buyer',
  });
  const [error, setError] = useState<string | null>(null);

  const set = (key: keyof typeof form) => (e: { target: { value: string } }) =>
    setForm({ ...form, [key]: e.target.value });

  const onSubmit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    try {
      const { data } = await api.post<{ token: string }>('/register', form);
      await startSession(data.token);
      // Vendedor novo vai direto cadastrar a loja.
      navigate(form.role === 'seller' ? '/vendedor/loja' : '/');
    } catch (err) {
      setError(errorMessage(err));
    }
  };

  return (
    <form className="form" onSubmit={onSubmit}>
      <h1>Criar conta</h1>
      <input placeholder="Nome" value={form.name} onChange={set('name')} required />
      <input type="email" placeholder="E-mail" value={form.email} onChange={set('email')} required />
      <input placeholder="Telefone / WhatsApp" value={form.phone} onChange={set('phone')} />
      <input type="password" placeholder="Senha (mín. 8)" value={form.password} onChange={set('password')} required minLength={8} />
      <input type="password" placeholder="Repita a senha" value={form.password_confirmation} onChange={set('password_confirmation')} required />
      <label>
        Quero:{' '}
        <select value={form.role} onChange={set('role')}>
          <option value="buyer">Comprar</option>
          <option value="seller">Vender (criar minha loja)</option>
        </select>
      </label>
      {error && <p className="error">{error}</p>}
      <button type="submit">Criar conta</button>
    </form>
  );
}
