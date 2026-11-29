import { Link } from 'react-router-dom';
import { brl } from '../lib/api';
import type { Product } from '../types';
import Stars from './Stars';

export default function ProductCard({ product }: { product: Product }) {
  const image = product.images[0]?.url;
  const place = [product.store.neighborhood, product.store.city].filter(Boolean).join(', ');
  const rating = product.reviews_avg_rating ? Number(product.reviews_avg_rating) : null;
  const discount = product.on_sale
    ? Math.round((1 - Number(product.current_price) / Number(product.price)) * 100)
    : 0;

  return (
    <Link to={`/produto/${product.slug}`} className="card">
      <div className="card__img">
        {image ? <img src={image} alt={product.title} loading="lazy" /> : <span>Sem foto</span>}
        {product.slug.startsWith('demo-') && <span className="demo-tag">Demonstração</span>}
      </div>
      <div className="card__body">
        {product.on_sale && <p className="old-price">{brl(product.price)}</p>}
        <strong className="card__price">
          {brl(product.current_price)}
          {discount > 0 && <span className="discount"> {discount}% OFF</span>}
        </strong>
        <p className="card__title">{product.title}</p>
        {rating !== null && <Stars value={rating} count={product.reviews_count} />}
        <p className="muted small">
          {product.store.name} · {place}
        </p>
        {product.distance_km !== undefined && (
          <p className="badge">a {Number(product.distance_km).toFixed(1)} km de você</p>
        )}
      </div>
    </Link>
  );
}
