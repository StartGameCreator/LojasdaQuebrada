import { useEffect, useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { api, errorMessage } from '../../lib/api';
import { useAuth } from '../../hooks/useAuth';

const EMPTY = {
  name: '',
  description: '',
  whatsapp: '',
  city: '',
  state: '',
  neighborhood: '',
  address: '',
  zip: '',
  lat: '',
  lng: '',
  handling_time_hours: '24',
  offers_pickup: true,
  offers_local_delivery: false,
  local_delivery_radius_km: '5',
  local_delivery_fee: '0',
};

/** Cria a loja (primeiro acesso) ou edita a existente. */
export default function StoreSettings() {
  const { user } = useAuth();
  const store = user?.store ?? null;
  const qc = useQueryClient();
  const navigate = useNavigate();

  const [form, setForm] = useState(EMPTY);
  const [logo, setLogo] = useState<File | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);
  const [locating, setLocating] = useState(false);

  useEffect(() => {
    if (!store) return;
    setForm({
      name: store.name,
      description: store.description ?? '',
      whatsapp: store.whatsapp ?? '',
      city: store.city,
      state: store.state,
      neighborhood: store.neighborhood ?? '',
      address: store.address ?? '',
      zip: store.zip ?? '',
      lat: store.lat?.toString() ?? '',
      lng: store.lng?.toString() ?? '',
      handling_time_hours: String(store.handling_time_hours),
      offers_pickup: store.offers_pickup,
      offers_local_delivery: store.offers_local_delivery,
      local_delivery_radius_km: String(store.local_delivery_radius_km),
      local_delivery_fee: String(store.local_delivery_fee),
    });
  }, [store]);

  const text = (key: keyof typeof EMPTY) => (e: { target: { value: string } }) => setForm({ ...form, [key]: e.target.value });
  const check = (key: 'offers_pickup' | 'offers_local_delivery') => (e: { target: { checked: boolean } }) =>
    setForm({ ...form, [key]: e.target.checked });

  /** Usa o GPS do aparelho como localização da loja (até haver geocodificação por endereço). */
  const useMyLocation = () => {
    setLocating(true);
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setForm((f) => ({ ...f, lat: pos.coords.latitude.toFixed(7), lng: pos.coords.longitude.toFixed(7) }));
        setLocating(false);
      },
      () => {
        setError('Não foi possível obter a localização.');
        setLocating(false);
      },
    );
  };

  /** Converte o endereço digitado em latitude/longitude. */
  const findCoords = async () => {
    setError(null);
    setLocating(true);
    try {
      const { data } = await api.post<{ lat: number; lng: number }>('/seller/store/geocode', {
        address: form.address,
        neighborhood: form.neighborhood,
        city: form.city,
        state: form.state,
      });
      setForm((f) => ({ ...f, lat: data.lat.toFixed(7), lng: data.lng.toFixed(7) }));
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setLocating(false);
    }
  };

  const onSubmit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    setSaved(false);

    const body = new FormData();
    for (const [key, value] of Object.entries(form)) {
      if (typeof value === 'boolean') body.append(key, value ? '1' : '0');
      else if (value !== '') body.append(key, value);
    }
    if (logo) body.append('logo', logo);

    try {
      await api.post(store ? '/seller/store' : '/my-store', body);
      await qc.invalidateQueries({ queryKey: ['me'] });
      setSaved(true);
      if (!store) navigate('/vendedor');
    } catch (err) {
      setError(errorMessage(err));
    }
  };

  const toggleVacation = async () => {
    await api.patch('/seller/store/vacation', { vacation_mode: !store?.vacation_mode });
    await qc.invalidateQueries({ queryKey: ['me'] });
  };

  return (
    <section>
      <h1>{store ? 'Minha loja' : 'Crie sua loja'}</h1>

      {store && (
        <div className="box cart-line">
          <span>
            <strong>Modo férias:</strong> {store.vacation_mode ? 'LIGADO — seus anúncios estão ocultos na vitrine.' : 'desligado — loja visível.'}
          </span>
          <button onClick={toggleVacation}>{store.vacation_mode ? 'Voltar a vender' : 'Pausar loja'}</button>
        </div>
      )}

      <form className="form box" onSubmit={onSubmit}>
        <input placeholder="Nome da loja" value={form.name} onChange={text('name')} required />
        <textarea placeholder="Sobre a loja" rows={3} value={form.description} onChange={text('description')} />
        <input placeholder="WhatsApp (com DDD)" value={form.whatsapp} onChange={text('whatsapp')} />

        <div>
          <span className="muted small">Logo (opcional)</span>
          {store?.logo_url && <img className="logo-prev" src={store.logo_url} alt="Logo atual" />}
          <input type="file" accept="image/*" onChange={(e) => setLogo(e.target.files?.[0] ?? null)} />
        </div>

        <h3>Localização</h3>
        <div className="two-cols">
          <input placeholder="Cidade" value={form.city} onChange={text('city')} required />
          <input placeholder="UF" maxLength={2} value={form.state} onChange={(e) => setForm({ ...form, state: e.target.value.toUpperCase() })} required />
        </div>
        <input placeholder="Bairro" value={form.neighborhood} onChange={text('neighborhood')} />
        <input placeholder="Endereço" value={form.address} onChange={text('address')} />
        <input placeholder="CEP (aparece na etiqueta de envio)" inputMode="numeric" maxLength={9} value={form.zip} onChange={text('zip')} />
        <div className="two-cols">
          <input placeholder="Latitude" value={form.lat} onChange={text('lat')} />
          <input placeholder="Longitude" value={form.lng} onChange={text('lng')} />
        </div>
        <button type="button" className="link" onClick={useMyLocation} disabled={locating}>
          {locating ? 'Localizando…' : '📍 Usar minha localização atual como endereço da loja'}
        </button>
        <button type="button" className="link" onClick={findCoords} disabled={locating || !form.city}>
          🔎 Buscar coordenadas pelo endereço
        </button>
        <p className="muted small">
          Se você deixar latitude/longitude em branco, buscamos pelo endereço ao salvar. Sem coordenadas sua loja não aparece nas buscas “perto de mim”.
        </p>

        <h3>Entrega</h3>
        <label>
          <input type="checkbox" checked={form.offers_pickup} onChange={check('offers_pickup')} /> Cliente pode retirar na loja
        </label>
        <label>
          <input type="checkbox" checked={form.offers_local_delivery} onChange={check('offers_local_delivery')} /> Faço entrega local
        </label>
        {form.offers_local_delivery && (
          <div className="two-cols">
            <label>
              Raio (km)
              <input type="number" min="1" max="50" value={form.local_delivery_radius_km} onChange={text('local_delivery_radius_km')} />
            </label>
            <label>
              Taxa de entrega (R$)
              <input type="number" min="0" step="0.01" value={form.local_delivery_fee} onChange={text('local_delivery_fee')} />
            </label>
          </div>
        )}
        <label>
          Prazo de preparo (horas)
          <input type="number" min="0" value={form.handling_time_hours} onChange={text('handling_time_hours')} />
        </label>

        {error && <p className="error">{error}</p>}
        {saved && <p className="badge">Salvo!</p>}
        <button type="submit">{store ? 'Salvar alterações' : 'Criar loja'}</button>
      </form>
    </section>
  );
}
