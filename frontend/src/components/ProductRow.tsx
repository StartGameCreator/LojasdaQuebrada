import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { api } from '../lib/api';
import ProductCard from './ProductCard';
import type { Paginated, Product } from '../types';

interface Props {
  title: string;
  /** Filtros da API pública de produtos (ex.: { on_sale: 1 }, { sort: 'best_selling' }). */
  params: Record<string, string | number>;
  /** Link "Ver todos" (abre a busca com os mesmos filtros). */
  to?: string;
}

/** Faixa horizontal de produtos, no estilo das vitrines do Mercado Livre. Pública (não exige login). */
export default function ProductRow({ title, params, to }: Props) {
  const { data, isLoading } = useQuery({
    queryKey: ['product-row', params],
    queryFn: async () => (await api.get<Paginated<Product>>('/products', { params })).data.data.slice(0, 10),
  });

  if (!isLoading && (data?.length ?? 0) === 0) return null;

  return (
    <section className="row-section">
      <div className="row-section__head">
        <h2>{title}</h2>
        {to && <Link to={to}>Ver todos</Link>}
      </div>
      {isLoading ? (
        <p className="muted">Carregando…</p>
      ) : (
        <div className="row-scroll">
          {data?.map((p) => (
            <div key={p.id} className="row-scroll__item">
              <ProductCard product={p} />
            </div>
          ))}
        </div>
      )}
    </section>
  );
}
