import { useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { api, errorMessage } from '../lib/api';
import ProductCard from '../components/ProductCard';
import ProductRow from '../components/ProductRow';
import { useAuth } from '../hooks/useAuth';
import { useGeolocation } from '../hooks/useGeolocation';
import type { Category, Paginated, Product } from '../types';

const SORTS = [
  ['relevance', 'Mais relevantes'],
  ['best_selling', 'Mais vendidos'],
  ['price_asc', 'Menor preço'],
  ['price_desc', 'Maior preço'],
  ['newest', 'Mais recentes'],
] as const;

/**
 * Vitrine pública (sem login): banner, categorias e faixas de ofertas.
 * Ao buscar, filtrar por categoria ou usar a localização, vira uma lista de resultados.
 * Filtros ficam na URL (?q=&categoria=&ordem=&ofertas=1) para poder compartilhar o link.
 */
export default function Home() {
  const { user } = useAuth();
  const [params, setParams] = useSearchParams();
  const term = params.get('q') ?? '';
  const category = params.get('categoria') ? Number(params.get('categoria')) : null;
  const sort = params.get('ordem') ?? 'relevance';
  const onlySale = params.get('ofertas') === '1';
  const listAll = params.get('todos') === '1';

  const [input, setInput] = useState(term);
  const [radius, setRadius] = useState(10);
  const geo = useGeolocation();
  const [place, setPlace] = useState('');
  const [placeError, setPlaceError] = useState<string | null>(null);

  const update = (changes: Record<string, string | null>) => {
    const next = new URLSearchParams(params);
    for (const [k, v] of Object.entries(changes)) v ? next.set(k, v) : next.delete(k);
    setParams(next);
  };

  const categories = useQuery({
    queryKey: ['categories'],
    queryFn: async () => (await api.get<Category[]>('/categories')).data,
    staleTime: 10 * 60_000,
  });

  const searching = !!(term || category || geo.coords || onlySale || listAll);

  const results = useQuery({
    queryKey: ['products', term, category, sort, onlySale, geo.coords, radius],
    enabled: searching,
    queryFn: async () => {
      const q: Record<string, string | number> = { sort };
      if (term) q.q = term;
      if (category) q.category = category;
      if (onlySale) q.on_sale = 1;
      if (geo.coords) Object.assign(q, { ...geo.coords, radius_km: radius });
      return (await api.get<Paginated<Product>>('/products', { params: q })).data;
    },
  });

  const searchPlace = async (e: FormEvent) => {
    e.preventDefault();
    setPlaceError(null);
    try {
      const { data } = await api.get<{ lat: number; lng: number }>('/geocode', { params: { q: place } });
      geo.set({ lat: data.lat, lng: data.lng });
    } catch (err) {
      setPlaceError(errorMessage(err));
    }
  };

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    update({ q: input.trim() || null });
  };

  const currentCategory = categories.data?.flatMap((c) => [c, ...(c.children ?? [])]).find((c) => c.id === category);

  return (
    <section>
      <form className="search" onSubmit={onSubmit}>
        <input
          value={input}
          onChange={(e) => setInput(e.target.value)}
          placeholder="Buscar produtos, marcas e lojas perto de você"
          aria-label="Buscar"
        />
        <button type="submit">Buscar</button>
      </form>

      <nav className="cats" aria-label="Categorias">
        <button className={`chip ${!category ? 'chip--on' : ''}`} onClick={() => update({ categoria: null })}>
          Todas
        </button>
        {categories.data?.map((c) => (
          <button key={c.id} className={`chip ${category === c.id ? 'chip--on' : ''}`} onClick={() => update({ categoria: String(c.id) })}>
            {c.name}
          </button>
        ))}
      </nav>

      {!searching && (
        <>
          <div className="hero">
            <div>
              <h1>Compre das lojas do seu bairro</h1>
              <p>Retire hoje na loja ou receba em casa. Pague com Pix, cartão ou na retirada.</p>
              <div className="actions">
                <button onClick={geo.request} disabled={geo.loading}>
                  {geo.loading ? 'Localizando…' : '📍 Ver lojas perto de mim'}
                </button>
                {!user && (
                  <>
                    <Link className="button button--ghost" to="/cadastro">Criar conta</Link>
                    <Link to="/login">Já tenho conta</Link>
                  </>
                )}
              </div>
            </div>
            <img className="hero__art" src="/identidade-lojas-da-quebrada.png" alt="" width={1536} height={1024} />
          </div>

          <div className="perks">
            <div><strong>Pix e cartão</strong><span className="muted">Pagamento seguro direto com a loja</span></div>
            <div><strong>Retire hoje</strong><span className="muted">Sem esperar transportadora</span></div>
            <div><strong>Entrega local</strong><span className="muted">Receba de lojas próximas</span></div>
            <div><strong>Venda também</strong><span className="muted"><Link to="/cadastro">Abra sua loja</Link> e anuncie</span></div>
          </div>

          <ProductRow title="Ofertas do dia" params={{ on_sale: 1, sort: 'best_selling' }} to="/?ofertas=1" />
          <ProductRow title="Mais vendidos" params={{ sort: 'best_selling' }} to="/?todos=1&ordem=best_selling" />
          <ProductRow title="Novidades" params={{ sort: 'newest' }} to="/?todos=1&ordem=newest" />
          {categories.data?.slice(0, 4).map((c) => (
            <ProductRow key={c.id} title={c.name} params={{ category: c.id, sort: 'best_selling' }} to={`/?categoria=${c.id}`} />
          ))}
        </>
      )}

      {searching && (
        <>
          <div className="filters">
            {currentCategory && <span className="badge">{currentCategory.name}</span>}
            {onlySale && <span className="badge">Só ofertas</span>}
            <label>
              Ordenar:{' '}
              <select value={sort} onChange={(e) => update({ ordem: e.target.value })}>
                {SORTS.map(([v, l]) => (
                  <option key={v} value={v}>{l}</option>
                ))}
              </select>
            </label>
            {geo.coords ? (
              <>
                <span className="badge">📍 Só lojas perto de você</span>
                <label>
                  Raio:{' '}
                  <select value={radius} onChange={(e) => setRadius(Number(e.target.value))}>
                    {[2, 5, 10, 25, 50].map((r) => (
                      <option key={r} value={r}>{r} km</option>
                    ))}
                  </select>
                </label>
                <button className="link" onClick={geo.clear}>Ver tudo</button>
              </>
            ) : (
              <button onClick={geo.request} disabled={geo.loading}>
                {geo.loading ? 'Localizando…' : '📍 Usar minha localização'}
              </button>
            )}
            {!geo.coords && (
              <form className="actions" onSubmit={searchPlace}>
                <input value={place} onChange={(e) => setPlace(e.target.value)} placeholder="ou digite seu bairro e cidade" minLength={3} />
                <button type="submit" disabled={place.trim().length < 3}>Buscar lojas aqui</button>
              </form>
            )}
            {(term || category || onlySale || listAll) && (
              <button className="link" onClick={() => { setInput(''); setParams(new URLSearchParams()); }}>Limpar filtros</button>
            )}
            {geo.error && <span className="error">{geo.error}</span>}
            {placeError && <span className="error">{placeError}</span>}
          </div>

          {results.isLoading && <p>Carregando produtos…</p>}
          {results.isError && <p className="error">Não foi possível carregar os produtos.</p>}
          {results.data && (
            <p className="muted small">{results.data.total} {results.data.total === 1 ? 'resultado' : 'resultados'}</p>
          )}
          {results.data && results.data.data.length === 0 && <p>Nenhum produto encontrado.</p>}

          <div className="grid">
            {results.data?.data.map((p) => (
              <ProductCard key={p.id} product={p} />
            ))}
          </div>
        </>
      )}
    </section>
  );
}
