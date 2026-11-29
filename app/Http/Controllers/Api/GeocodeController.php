<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Geocoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GeocodeController extends Controller
{
    public function __construct(private Geocoder $geocoder) {}

    /** GET /api/geocode?q=Centro, Campinas SP — público: o comprador digita um lugar em vez de usar o GPS. */
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:3', 'max:150']]);

        $point = $this->geocoder->search($data['q'].', Brasil');
        abort_if(! $point, 404, 'Não encontramos esse lugar. Tente "bairro, cidade".');

        return response()->json($point);
    }

    /** POST /api/seller/store/geocode — botão "buscar coordenadas pelo endereço" da loja. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'address' => ['nullable', 'string', 'max:255'],
            'neighborhood' => ['nullable', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'size:2'],
        ]);

        $point = $this->geocoder->forAddress($data);
        abort_if(! $point, 404, 'Não encontramos esse endereço. Confira os dados ou informe latitude/longitude.');

        return response()->json($point);
    }
}
