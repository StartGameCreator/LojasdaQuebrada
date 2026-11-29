<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\Geocoder;
use App\Services\ReputationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StoreController extends Controller
{
    public function __construct(private ReputationService $reputation, private Geocoder $geocoder) {}

    /** Página pública da loja, com reputação. */
    public function show(string $slug): JsonResponse
    {
        $store = Store::where('slug', $slug)->firstOrFail();

        return response()->json($store->toArray() + [
            'reputation' => $this->reputation->forStore($store),
            'accepts_online_payments' => $store->acceptsOnlinePayments(),
        ]);
    }

    /** Cria a loja do vendedor logado (uma por usuário). */
    public function create(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isSeller(), 403, 'Apenas vendedores podem criar loja.');
        abort_if($user->store()->exists(), 409, 'Você já possui uma loja.');

        $data = $this->validated($request);
        $data['slug'] = Str::slug($data['name']).'-'.Str::lower(Str::random(4));

        $data = $this->geocodeIfNeeded($data);

        return response()->json($user->store()->create($this->withLogo($request, $data)), 201);
    }

    public function update(Request $request): JsonResponse
    {
        $store = $request->user()->store;
        abort_if(! $store, 404);

        $data = $this->withLogo($request, $this->validated($request, partial: true), $store);
        $store->update($this->geocodeIfNeeded($data, $store));

        return response()->json($store->fresh());
    }

    /** Liga/desliga o modo férias (esconde todos os anúncios da vitrine). */
    public function vacation(Request $request): JsonResponse
    {
        $store = $request->user()->store;
        abort_if(! $store, 404);

        $store->update($request->validate(['vacation_mode' => ['required', 'boolean']]));

        return response()->json($store);
    }

    public function reputation(Request $request): JsonResponse
    {
        return response()->json($this->reputation->forStore($request->user()->store));
    }

    /**
     * Se o endereço mudou (ou a loja é nova) e o lojista não informou coordenadas à mão,
     * busca lat/lng pelo endereço. Falha na busca nunca impede salvar a loja.
     */
    private function geocodeIfNeeded(array $data, ?Store $store = null): array
    {
        $fields = ['address', 'neighborhood', 'city', 'state'];

        $addressChanged = $store === null || collect($fields)->contains(
            fn ($k) => array_key_exists($k, $data) && $data[$k] !== $store->{$k}
        );
        $typedByHand = isset($data['lat'], $data['lng'])
            && ($store === null || (float) $data['lat'] !== (float) $store->lat || (float) $data['lng'] !== (float) $store->lng);

        if (! $addressChanged || $typedByHand) {
            return $data;
        }

        $parts = [];
        foreach ($fields as $k) {
            $parts[$k] = $data[$k] ?? $store?->{$k};
        }

        $point = $this->geocoder->forAddress($parts);

        return $point ? [...$data, 'lat' => $point['lat'], 'lng' => $point['lng']] : $data;
    }

    private function withLogo(Request $request, array $data, ?Store $store = null): array
    {
        unset($data['logo']);

        if ($request->hasFile('logo')) {
            if ($store?->logo_path) {
                Storage::disk('public')->delete($store->logo_path);
            }
            $data['logo_path'] = $request->file('logo')->store('stores', 'public');
        }

        return $data;
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$req, 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'city' => [$req, 'string', 'max:100'],
            'state' => [$req, 'string', 'size:2'],
            'neighborhood' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'zip' => ['nullable', 'regex:/^\d{5}-?\d{3}$/'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'handling_time_hours' => ['sometimes', 'integer', 'min:0', 'max:720'],
            'accepts_pay_on_pickup' => ['sometimes', 'boolean'],
            'offers_pickup' => ['sometimes', 'boolean'],
            'offers_local_delivery' => ['sometimes', 'boolean'],
            'local_delivery_radius_km' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'local_delivery_fee' => ['sometimes', 'numeric', 'min:0'],
        ]);
    }
}
