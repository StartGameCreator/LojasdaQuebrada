<?php

namespace App\Http\Controllers\Api\Seller;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Cupons de desconto da loja. */
class CouponController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->store->coupons()->latest()->get());
    }

    public function store(Request $request): JsonResponse
    {
        $store = $request->user()->store;

        $data = $request->validate([
            'code' => [
                'required', 'alpha_dash', 'max:30',
                Rule::unique('coupons', 'code')->where('store_id', $store->id),
            ],
            ...$this->rules(),
        ]);
        $data['code'] = strtoupper($data['code']);

        return response()->json($store->coupons()->create($data), 201);
    }

    public function update(Request $request, Coupon $coupon): JsonResponse
    {
        Gate::authorize('manage', $coupon);

        $coupon->update($request->validate($this->rules(partial: true)));

        return response()->json($coupon);
    }

    public function destroy(Request $request, Coupon $coupon): JsonResponse
    {
        Gate::authorize('manage', $coupon);
        $coupon->delete();

        return response()->json(null, 204);
    }

    private function rules(bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return [
            'type' => [$req, Rule::in(['percent', 'fixed'])],
            'value' => [$req, 'numeric', 'min:0.01', 'max:100000'],
            'min_order' => ['sometimes', 'numeric', 'min:0'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
