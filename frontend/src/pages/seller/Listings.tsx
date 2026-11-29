import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, brl, errorMessage } from '../../lib/api';
import type { Paginated, Product } from '../../types';

export default function Listings() {
  const qc = useQueryClient();
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const [lowStock, setLowStock] = useState(false);
  const [selected, setSelected] = useState<number[]>([]);

  const { data, isLoading } = useQuery({
    queryKey: ['seller-products', status, q, lowStock],
    queryFn: async () =>
      (await api.get<Paginated<Product>>('/seller/products', { params: { status: status || undefined, q: q || undefined, low_stock: lowStock ? 1 : undefined } })).data,
  });

  const refresh = () => qc.invalidateQueries({ queryKey: ['seller-products'] });

  const quick = useMutation({
    mutationFn: ({ id, body }: { id: number; body: Record<string, unknown> }) => api.patch(`/seller/products/${id}/quick`, body),
    onSuccess: refresh,
  });
  const bulk = useMutation({
    mutationFn: (newStatus: 'active' | 'paused') => api.patch('/seller/products/bulk-status', { ids: selected, status: newStatus }),
    onSuccess: () => {
      setSelected([]);
      refresh();
    },
  });
  const duplicate = useMutation({ mutationFn: (id: number) => api.post(`/seller/products/${id}/duplicate`), onSuccess: refresh });
  const remove = useMutation({ mutationFn: (id: number) => api.delete(`/seller/products/${id}`), onSuccess: refresh });

  const toggle = (id: number) => setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));

  const editNumber = (p: Product, field: 'price' | 'stock') => {
    const input = prompt(field === 'price' ? 'Novo preço (R$):' : 'Novo estoque:', String(p[field]));
    if (input === null) return;
    const value = Number(input.replace(',', '.'));
    if (Number.isNaN(value)) return;
    quick.mutate({ id: p.id, body: { [field]: value } });
  };

  return (
    <section>
      <div className="cart-line">
        <h1>Anúncios</h1>
        <Link to="/vendedor/anuncios/novo">
          <button>+ Novo anúncio</button>
        </Link>
      </div>

      <div className="filters">
        <input placeholder="Buscar por título ou SKU" value={q} onChange={(e) => setQ(e.target.value)} />
        <select value={status} onChange={(e) => setStatus(e.target.value)}>
          <option value="">Todos</option>
          <option value="active">Ativos</option>
          <option value="paused">Pausados</option>
        </select>
        <label>
          <input type="checkbox" checked={lowStock} onChange={(e) => setLowStock(e.target.checked)} /> Estoque baixo
        </label>
        {selected.length > 0 && (
          <>
            <span className="muted small">{selected.length} selecionado(s)</span>
            <button onClick={() => bulk.mutate('paused')}>Pausar</button>
            <button onClick={() => bulk.mutate('active')}>Ativar</button>
          </>
        )}
      </div>

      {(quick.isError || duplicate.isError || remove.isError) && (
        <p className="error">{errorMessage(quick.error ?? duplicate.error ?? remove.error)}</p>
      )}
      {isLoading && <p>Carregando…</p>}
      {data?.data.length === 0 && <p className="muted">Nenhum anúncio encontrado.</p>}

      {data?.data.map((p) => (
        <div className="box listing" key={p.id}>
          <input type="checkbox" checked={selected.includes(p.id)} onChange={() => toggle(p.id)} aria-label="Selecionar" />
          <div className="listing__img">{p.images[0] ? <img src={p.images[0].url} alt="" /> : <span className="muted small">Sem foto</span>}</div>
          <div className="listing__main">
            <Link to={`/vendedor/anuncios/${p.id}`}>
              <strong>{p.title}</strong>
            </Link>
            <p className="muted small">
              {p.sku ? `SKU ${p.sku} · ` : ''}
              {p.sold_count} vendido(s) · {p.views_count} visita(s) · {p.listing_type === 'premium' ? 'Premium' : 'Clássico'}
              {p.on_sale && ' · em promoção'}
            </p>
          </div>
          <button className="link" onClick={() => editNumber(p, 'price')}>
            {p.on_sale ? (
              <>
                <s className="muted">{brl(p.price)}</s> {brl(p.current_price)}
              </>
            ) : (
              brl(p.price)
            )}
          </button>
          <button className={`link ${p.stock <= 3 ? 'danger' : ''}`} onClick={() => (p.variants_count ? alert('Este anúncio tem variações: edite o estoque dentro do anúncio.') : editNumber(p, 'stock'))}>
            {p.stock} un{p.variants_count ? ` · ${p.variants_count} variações` : ''}
          </button>
          <span className={p.status === 'active' ? 'badge' : 'muted small'}>{p.status === 'active' ? 'Ativo' : 'Pausado'}</span>
          <div className="listing__actions">
            <button className="link" onClick={() => quick.mutate({ id: p.id, body: { status: p.status === 'active' ? 'paused' : 'active' } })}>
              {p.status === 'active' ? 'Pausar' : 'Ativar'}
            </button>
            <button className="link" onClick={() => duplicate.mutate(p.id)}>
              Duplicar
            </button>
            <button className="link danger" onClick={() => confirm(`Excluir "${p.title}"?`) && remove.mutate(p.id)}>
              Excluir
            </button>
          </div>
        </div>
      ))}
    </section>
  );
}
