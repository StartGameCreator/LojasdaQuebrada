import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, brl, errorMessage } from '../../lib/api';
import type { Coupon } from '../../types';

const EMPTY = { code: '', type: 'percent', value: '', min_order: '', max_uses: '', ends_at: '' };

export default function Coupons() {
  const qc = useQueryClient();
  const [form, setForm] = useState(EMPTY);

  const { data } = useQuery({
    queryKey: ['seller-coupons'],
    queryFn: async () => (await api.get<Coupon[]>('/seller/coupons')).data,
  });

  const refresh = () => qc.invalidateQueries({ queryKey: ['seller-coupons'] });

  const create = useMutation({
    mutationFn: () => {
      const body: Record<string, unknown> = { ...form, code: form.code.toUpperCase() };
      // JSON aceita nulo/omissão; campos vazios simplesmente não vão.
      for (const k of Object.keys(body)) if (body[k] === '') delete body[k];
      return api.post('/seller/coupons', body);
    },
    onSuccess: () => {
      setForm(EMPTY);
      refresh();
    },
  });
  const toggle = useMutation({ mutationFn: (c: Coupon) => api.put(`/seller/coupons/${c.id}`, { active: !c.active }), onSuccess: refresh });
  const remove = useMutation({ mutationFn: (id: number) => api.delete(`/seller/coupons/${id}`), onSuccess: refresh });

  const set = (key: keyof typeof EMPTY) => (e: { target: { value: string } }) => setForm({ ...form, [key]: e.target.value });

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    create.mutate();
  };

  return (
    <section>
      <h1>Cupons de desconto</h1>

      <form className="box form" onSubmit={onSubmit}>
        <div className="two-cols">
          <input placeholder="Código (ex.: BEMVINDO10)" value={form.code} onChange={set('code')} maxLength={30} required />
          <select value={form.type} onChange={set('type')}>
            <option value="percent">Desconto em %</option>
            <option value="fixed">Desconto em R$</option>
          </select>
        </div>
        <div className="two-cols">
          <input type="number" step="0.01" min="0.01" placeholder="Valor" value={form.value} onChange={set('value')} required />
          <input type="number" step="0.01" min="0" placeholder="Pedido mínimo (R$)" value={form.min_order} onChange={set('min_order')} />
        </div>
        <div className="two-cols">
          <input type="number" min="1" placeholder="Limite de usos (opcional)" value={form.max_uses} onChange={set('max_uses')} />
          <input type="datetime-local" value={form.ends_at} onChange={set('ends_at')} title="Validade" />
        </div>
        {create.isError && <p className="error">{errorMessage(create.error)}</p>}
        <button type="submit" disabled={create.isPending}>
          Criar cupom
        </button>
      </form>

      {data?.length === 0 && <p className="muted">Nenhum cupom criado.</p>}
      {data?.map((c) => (
        <div className="box cart-line" key={c.id}>
          <strong>{c.code}</strong>
          <span>{c.type === 'percent' ? `${Number(c.value)}%` : brl(c.value)}</span>
          <span className="muted small">
            {c.used_count}
            {c.max_uses ? `/${c.max_uses}` : ''} uso(s){Number(c.min_order) > 0 && ` · mín. ${brl(c.min_order)}`}
          </span>
          <span className={c.active ? 'badge' : 'muted small'}>{c.active ? 'Ativo' : 'Inativo'}</span>
          <button className="link" onClick={() => toggle.mutate(c)}>
            {c.active ? 'Desativar' : 'Ativar'}
          </button>
          <button className="link danger" onClick={() => confirm('Excluir cupom?') && remove.mutate(c.id)}>
            Excluir
          </button>
        </div>
      ))}
    </section>
  );
}
