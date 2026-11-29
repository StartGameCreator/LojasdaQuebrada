import { useEffect, useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api, errorMessage, toFormData } from '../../lib/api';
import VariantsEditor, { emptyVariants, fromVariants, toPayload, validateVariants, type VariantsState } from '../../components/VariantsEditor';
import type { Product } from '../../types';

interface Category {
  id: number;
  name: string;
  children?: Category[];
}

const EMPTY = {
  title: '',
  description: '',
  price: '',
  promo_price: '',
  promo_ends_at: '',
  stock: '1',
  sku: '',
  category_id: '',
  condition: 'new',
  listing_type: 'classic',
  status: 'active',
};

/** Converte ISO do servidor para o formato do input datetime-local. */
const toLocalInput = (iso: string | null) => (iso ? iso.slice(0, 16) : '');

export default function ListingForm() {
  const { id } = useParams<{ id: string }>();
  const editing = !!id;
  const navigate = useNavigate();
  const qc = useQueryClient();

  const [form, setForm] = useState(EMPTY);
  const [files, setFiles] = useState<File[]>([]);
  const [removeIds, setRemoveIds] = useState<number[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [variants, setVariants] = useState<VariantsState>(emptyVariants);
  const hasVariants = variants.rows.length > 0;

  const categories = useQuery({
    queryKey: ['categories'],
    queryFn: async () => (await api.get<Category[]>('/categories')).data,
  });

  const product = useQuery({
    queryKey: ['seller-product', id],
    enabled: editing,
    queryFn: async () => (await api.get<Product>(`/seller/products/${id}`)).data,
  });

  useEffect(() => {
    const p = product.data;
    if (!p) return;
    setForm({
      title: p.title,
      description: p.description ?? '',
      price: p.price,
      promo_price: p.promo_price ?? '',
      promo_ends_at: toLocalInput(p.promo_ends_at),
      stock: String(p.stock),
      sku: p.sku ?? '',
      category_id: p.category_id ? String(p.category_id) : '',
      condition: p.condition,
      listing_type: p.listing_type,
      status: p.status,
    });
    setVariants(fromVariants(p.variants ?? []));
  }, [product.data]);

  const set = (key: keyof typeof EMPTY) => (e: { target: { value: string } }) => setForm({ ...form, [key]: e.target.value });

  const onSubmit = async (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setError(null);

    const variantError = validateVariants(variants);
    if (variantError) {
      setError(variantError);
      setSaving(false);
      return;
    }

    // Com variações, o estoque do anúncio é calculado pela soma delas.
    const body = toFormData({ ...form, stock: hasVariants ? '0' : form.stock, remove_image_ids: removeIds }, files);
    // Limpar promoção: campo vazio não é enviado, então mandamos explicitamente.
    if (editing && !form.promo_price) body.append('promo_price', '');

    try {
      // Multipart precisa ser POST (o PHP não lê multipart em PUT).
      const { data: saved } = await api.post<Product>(editing ? `/seller/products/${id}` : '/seller/products', body);

      // Variações vão em JSON próprio; também é preciso enviar a lista vazia para remover as antigas.
      if (hasVariants || (product.data?.variants?.length ?? 0) > 0) {
        await api.put(`/seller/products/${saved.id}/variants`, { variants: toPayload(variants) });
      }
      await qc.invalidateQueries({ queryKey: ['seller-products'] });
      navigate('/vendedor/anuncios');
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const setCover = async (imageId: number) => {
    await api.patch(`/seller/products/${id}/images/${imageId}/cover`);
    await product.refetch();
  };

  if (editing && product.isLoading) return <p>Carregando…</p>;

  const existing = (product.data?.images ?? []).filter((i) => !removeIds.includes(i.id));

  return (
    <form className="form box" onSubmit={onSubmit}>
      <h1>{editing ? 'Editar anúncio' : 'Novo anúncio'}</h1>

      <input placeholder="Título do produto" value={form.title} onChange={set('title')} maxLength={160} required />
      <textarea placeholder="Descrição" rows={6} value={form.description} onChange={set('description')} />

      <div className="two-cols">
        <label>
          Preço (R$)
          <input type="number" step="0.01" min="0.01" value={form.price} onChange={set('price')} required />
        </label>
        <label>
          Estoque
          <input
            type="number"
            min="0"
            value={hasVariants ? String(variants.rows.filter((r) => r.active).reduce((s, r) => s + Number(r.stock || 0), 0)) : form.stock}
            onChange={set('stock')}
            disabled={hasVariants}
            title={hasVariants ? 'Soma do estoque das variações' : undefined}
            required
          />
        </label>
      </div>

      <div className="two-cols">
        <label>
          Preço promocional (opcional)
          <input type="number" step="0.01" min="0.01" value={form.promo_price} onChange={set('promo_price')} />
        </label>
        <label>
          Promoção termina em
          <input type="datetime-local" value={form.promo_ends_at} onChange={set('promo_ends_at')} />
        </label>
      </div>

      <div className="two-cols">
        <label>
          SKU
          <input value={form.sku} onChange={set('sku')} maxLength={60} />
        </label>
        <label>
          Categoria
          <select value={form.category_id} onChange={set('category_id')}>
            <option value="">Sem categoria</option>
            {categories.data?.map((c) => (
              <optgroup key={c.id} label={c.name}>
                <option value={c.id}>{c.name}</option>
                {c.children?.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name}
                  </option>
                ))}
              </optgroup>
            ))}
          </select>
        </label>
      </div>

      <div className="two-cols">
        <label>
          Condição
          <select value={form.condition} onChange={set('condition')}>
            <option value="new">Novo</option>
            <option value="used">Usado</option>
          </select>
        </label>
        <label>
          Tipo de anúncio
          <select value={form.listing_type} onChange={set('listing_type')}>
            <option value="classic">Clássico (comissão 11%)</option>
            <option value="premium">Premium (comissão 16%)</option>
          </select>
        </label>
      </div>

      <label>
        Status
        <select value={form.status} onChange={set('status')}>
          <option value="active">Ativo</option>
          <option value="paused">Pausado</option>
        </select>
      </label>

      <VariantsEditor value={variants} onChange={setVariants} />

      <div>
        <strong>Fotos</strong> <span className="muted small">(até 8, 4 MB cada; a primeira é a capa)</span>
        <div className="thumbs">
          {existing.map((img, i) => (
            <div key={img.id} className="thumb-edit">
              <img src={img.url} alt="" />
              {i === 0 ? <span className="badge">Capa</span> : (
                <button type="button" className="link" onClick={() => setCover(img.id)}>
                  Tornar capa
                </button>
              )}
              <button type="button" className="link danger" onClick={() => setRemoveIds([...removeIds, img.id])}>
                Remover
              </button>
            </div>
          ))}
          {files.map((f, i) => (
            <div key={`${f.name}-${i}`} className="thumb-edit">
              <img src={URL.createObjectURL(f)} alt="" />
              <button type="button" className="link danger" onClick={() => setFiles(files.filter((_, j) => j !== i))}>
                Remover
              </button>
            </div>
          ))}
        </div>
        <input
          type="file"
          accept="image/*"
          multiple
          onChange={(e) => {
            setFiles([...files, ...Array.from(e.target.files ?? [])]);
            e.target.value = '';
          }}
        />
      </div>

      {error && <p className="error">{error}</p>}
      <div className="actions">
        <button type="submit" disabled={saving}>
          {saving ? 'Salvando…' : 'Salvar anúncio'}
        </button>
        <button type="button" className="link" onClick={() => navigate('/vendedor/anuncios')}>
          Cancelar
        </button>
      </div>
    </form>
  );
}
