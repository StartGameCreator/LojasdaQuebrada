import { useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, brl, errorMessage } from '../lib/api';
import { useAuth } from '../hooks/useAuth';
import { useCart } from '../hooks/useCart';
import Stars from '../components/Stars';
import type { Paginated, Product, Question, Review, Store } from '../types';

type ProductDetail = Omit<Product, 'store'> & { store: Store };

export default function ProductPage() {
  const { slug } = useParams<{ slug: string }>();
  const cart = useCart();
  const { user } = useAuth();
  const qc = useQueryClient();
  const [text, setText] = useState('');
  const [cover, setCover] = useState(0);
  const [variantId, setVariantId] = useState<number | ''>('');

  const { data: product, isLoading, isError } = useQuery({
    queryKey: ['product', slug],
    queryFn: async () => (await api.get<ProductDetail>(`/products/${slug}`)).data,
  });

  const productId = product?.id;

  const questions = useQuery({
    queryKey: ['questions', productId],
    enabled: !!productId,
    queryFn: async () => (await api.get<Paginated<Question>>(`/products/${productId}/questions`)).data,
  });

  const reviews = useQuery({
    queryKey: ['reviews', productId],
    enabled: !!productId,
    queryFn: async () => (await api.get<Paginated<Review>>(`/products/${productId}/reviews`)).data,
  });

  const ask = useMutation({
    mutationFn: () => api.post(`/products/${productId}/questions`, { question: text }),
    onSuccess: () => {
      setText('');
      qc.invalidateQueries({ queryKey: ['questions', productId] });
    },
  });

  if (isLoading) return <p>Carregando…</p>;
  if (isError || !product) return <p className="error">Produto não encontrado.</p>;

  const { store } = product;
  const rating = product.reviews_avg_rating ? Number(product.reviews_avg_rating) : null;
  const variants = product.variants ?? [];
  const variant = variants.find((v) => v.id === variantId);
  const needsVariant = variants.length > 0 && !variant;
  const price = variant ? variant.current_price : product.current_price;
  const stock = variant ? variant.stock : product.stock;

  const onAsk = (e: FormEvent) => {
    e.preventDefault();
    ask.mutate();
  };

  return (
    <>
      <article className="product">
        <div className="product__gallery">
          {product.images[cover] ? (
            <img src={product.images[cover].url} alt={product.title} />
          ) : (
            <div className="card__img">Sem foto</div>
          )}
          <div className="thumbs">
            {product.images.map((img, i) => (
              <button key={img.id} className={`thumb ${i === cover ? 'thumb--on' : ''}`} onClick={() => setCover(i)}>
                <img src={img.url} alt="" />
              </button>
            ))}
          </div>
        </div>

        <div className="product__info">
          <p className="muted small">
            {product.condition === 'new' ? 'Novo' : 'Usado'} · {product.sold_count} vendido(s)
          </p>
          <h1>{product.title}</h1>
          {rating !== null && <Stars value={rating} count={product.reviews_count} />}

          {product.on_sale && !variant?.price && <p className="old-price">{brl(product.price)}</p>}
          <p className="product__price">{brl(price)}</p>

          {variants.length > 0 && (
            <label>
              Escolha uma opção
              <select value={variantId} onChange={(e) => setVariantId(e.target.value ? Number(e.target.value) : '')}>
                <option value="">Selecione…</option>
                {variants.map((v) => (
                  <option key={v.id} value={v.id} disabled={v.stock < 1}>
                    {v.label}
                    {v.price ? ` — ${brl(v.current_price)}` : ''}
                    {v.stock < 1 ? ' (esgotado)' : ''}
                  </option>
                ))}
              </select>
            </label>
          )}
          <p className="muted">{needsVariant ? 'Selecione uma opção para ver a disponibilidade' : `${stock} disponível(is)`}</p>

          <div className="box">
            <strong>Retire ou receba perto de você</strong>
            <ul>
              {store.offers_pickup && <li>Retirar na loja — grátis</li>}
              {store.offers_local_delivery && (
                <li>
                  Entrega local (até {store.local_delivery_radius_km} km) —{' '}
                  {Number(store.local_delivery_fee) === 0 ? 'grátis' : brl(store.local_delivery_fee)}
                </li>
              )}
              <li>Prepara em até {store.handling_time_hours}h</li>
            </ul>
            <p className="muted small">
              Vendido por <strong>{store.name}</strong> — {store.neighborhood ?? ''} {store.city}/{store.state}
            </p>
            {store.whatsapp && (
              <a className="small" href={`https://wa.me/55${store.whatsapp.replace(/\D/g, '')}`} target="_blank" rel="noreferrer">
                Falar com a loja no WhatsApp
              </a>
            )}
          </div>

          <button onClick={() => cart.add(product as unknown as Product, 1, variant)} disabled={needsVariant || stock < 1}>
            Adicionar ao carrinho
          </button>

          {product.description && (
            <>
              <h2>Descrição</h2>
              <p style={{ whiteSpace: 'pre-line' }}>{product.description}</p>
            </>
          )}
        </div>
      </article>

      <section className="box">
        <h2>Perguntas e respostas</h2>
        {user ? (
          <form className="search" onSubmit={onAsk}>
            <input value={text} onChange={(e) => setText(e.target.value)} placeholder="Pergunte ao vendedor" minLength={5} maxLength={500} required />
            <button type="submit" disabled={ask.isPending}>
              Perguntar
            </button>
          </form>
        ) : (
          <p className="muted">
            <Link to="/login">Entre</Link> para fazer uma pergunta.
          </p>
        )}
        {ask.isError && <p className="error">{errorMessage(ask.error)}</p>}
        {ask.isSuccess && <p className="small">Pergunta enviada! Você será respondido nesta página.</p>}
        {questions.data?.data.length === 0 && <p className="muted">Ainda não há perguntas respondidas.</p>}
        {questions.data?.data.map((q) => (
          <div key={q.id} className="qa">
            <p>
              <strong>{q.question}</strong>
            </p>
            <p className="muted">↳ {q.answer}</p>
          </div>
        ))}
      </section>

      <section className="box">
        <h2>Avaliações</h2>
        {reviews.data?.data.length === 0 && <p className="muted">Este produto ainda não foi avaliado.</p>}
        {reviews.data?.data.map((r) => (
          <div key={r.id} className="qa">
            <Stars value={r.rating} />
            <p>{r.comment}</p>
            <p className="muted small">{r.author?.name}</p>
          </div>
        ))}
      </section>
    </>
  );
}
