import { useCallback, useState } from 'react';

export interface Coords {
  lat: number;
  lng: number;
}

/** Pede a localização do navegador sob demanda (nunca automaticamente). */
export function useGeolocation() {
  const [coords, setCoords] = useState<Coords | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  const request = useCallback(() => {
    if (!('geolocation' in navigator)) {
      setError('Seu navegador não suporta geolocalização.');
      return;
    }
    setLoading(true);
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setCoords({ lat: pos.coords.latitude, lng: pos.coords.longitude });
        setError(null);
        setLoading(false);
      },
      () => {
        setError('Não foi possível obter sua localização.');
        setLoading(false);
      },
      { enableHighAccuracy: false, timeout: 10_000 },
    );
  }, []);

  const set = useCallback((c: Coords) => {
    setCoords(c);
    setError(null);
  }, []);

  return { coords, error, loading, request, set, clear: () => setCoords(null) };
}
