<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Converte endereço em coordenadas (lat/lng) para a busca "perto de mim". Nunca lança: devolve null. */
class Geocoder
{
    /**
     * Tenta do mais específico para o mais geral (rua → bairro → cidade), pois o OpenStreetMap
     * nem sempre conhece o número da rua.
     *
     * @param array{address?: ?string, neighborhood?: ?string, city?: ?string, state?: ?string} $parts
     * @return array{lat: float, lng: float}|null
     */
    public function forAddress(array $parts): ?array
    {
        $city = trim((string) ($parts['city'] ?? ''));
        $state = trim((string) ($parts['state'] ?? ''));
        if ($city === '') {
            return null;
        }

        $place = "{$city}".($state !== '' ? " - {$state}" : '').', Brasil';
        $attempts = array_filter([
            trim(($parts['address'] ?? '').', '.($parts['neighborhood'] ?? '').', '.$place, ', '),
            trim(($parts['neighborhood'] ?? '').', '.$place, ', '),
            $place,
        ]);

        foreach (array_unique($attempts) as $query) {
            if ($point = $this->search($query)) {
                return ['lat' => $point['lat'], 'lng' => $point['lng']];
            }
        }

        return null;
    }

    /** @return array{lat: float, lng: float, label: string}|null */
    public function search(string $query): ?array
    {
        $query = trim((string) preg_replace('/\s+/', ' ', $query));
        if (mb_strlen($query) < 3) {
            return null;
        }

        // Só resultados positivos entram no cache (Cache::remember ignora null).
        return Cache::remember(
            'geocode:'.sha1(mb_strtolower($query)),
            now()->addDays(config('geocoding.cache_days')),
            fn () => $this->lookup($query),
        );
    }

    private function lookup(string $query): ?array
    {
        try {
            return match (config('geocoding.provider')) {
                'google' => $this->google($query),
                default => $this->nominatim($query),
            };
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private function nominatim(string $query): ?array
    {
        $response = Http::withHeaders(['User-Agent' => config('geocoding.user_agent')])
            ->timeout(8)
            ->get('https://nominatim.openstreetmap.org/search', [
                'q' => $query,
                'format' => 'jsonv2',
                'limit' => 1,
                'countrycodes' => 'br',
            ]);

        $hit = $response->successful() ? $response->json('0') : null;

        return $hit ? ['lat' => (float) $hit['lat'], 'lng' => (float) $hit['lon'], 'label' => (string) ($hit['display_name'] ?? $query)] : null;
    }

    private function google(string $query): ?array
    {
        $response = Http::timeout(8)->get('https://maps.googleapis.com/maps/api/geocode/json', [
            'address' => $query,
            'region' => 'br',
            'key' => config('geocoding.google_key'),
        ]);

        $hit = $response->successful() && $response->json('status') === 'OK' ? $response->json('results.0') : null;

        return $hit
            ? ['lat' => (float) $hit['geometry']['location']['lat'], 'lng' => (float) $hit['geometry']['location']['lng'], 'label' => (string) ($hit['formatted_address'] ?? $query)]
            : null;
    }
}
