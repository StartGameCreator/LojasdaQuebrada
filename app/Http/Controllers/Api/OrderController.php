<?php

namespace App\Http\Controllers\Api;

use App\Enums\DeliveryMethod;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Jobs\PushOrderToErp;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\Notifier;
use App\Services\OrderService;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Lado do comprador. O lojista gerencia pedidos em Seller\OrderController. */
class OrderController extends Controller
{
    public function __construct(private OrderService $orders, private PaymentService $payments, private Notifier $notifier) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(
            Order::where('buyer_id', $request->user()->id)
                ->with(['items', 'store:id,name,slug,whatsapp', 'reviews:id,order_id,product_id,rating'])
                ->latest()
                ->paginate(20)
        );
    }

    /**
     * POST /api/orders — um pedido por loja (o carrinho é dividido por vendedor no frontend).
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'exists:stores,id'],
            'delivery_method' => ['required', Rule::enum(DeliveryMethod::class)],
            'delivery_address' => ['required_if:delivery_method,local_delivery', 'nullable', 'array'],
            'coupon_code' => ['nullable', 'string', 'max:30'],
            'payment_method' => ['required', Rule::in(['pix', 'card', 'on_pickup'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $store = Store::findOrFail($data['store_id']);
        $method = DeliveryMethod::from($data['delivery_method']);

        abort_if($store->user_id === $request->user()->id, 422, 'Você não pode comprar da sua própria loja.');
        abort_if($store->vacation_mode, 422, 'Esta loja está temporariamente fora de operação.');
        $this->assertDeliveryAvailable($store, $method);
        $this->assertPaymentAvailable($store, $data['payment_method']);

        $lowStock = []; // anúncios que cruzaram o limite de estoque baixo nesta venda

        $order = DB::transaction(function () use ($data, $store, $method, $request, &$lowStock) {
            $subtotal = 0.0;
            $lines = [];

            foreach ($data['items'] as $item) {
                // lockForUpdate evita vender o mesmo último item duas vezes.
                $product = Product::where('store_id', $store->id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->find($item['product_id']);

                if (! $product || $product->stock < $item['quantity']) {
                    throw ValidationException::withMessages([
                        'items' => "Produto {$item['product_id']} indisponível ou sem estoque suficiente.",
                    ]);
                }

                // Anúncio com variações: a compra é sempre de uma variação específica.
                $variant = null;
                if ($product->variants()->exists()) {
                    $variant = ProductVariant::where('product_id', $product->id)
                        ->where('active', true)
                        ->lockForUpdate()
                        ->find($item['variant_id'] ?? 0);

                    if (! $variant || $variant->stock < $item['quantity']) {
                        throw ValidationException::withMessages([
                            'items' => "\"{$product->title}\": escolha uma variação disponível com estoque suficiente.",
                        ]);
                    }
                    $variant->setRelation('product', $product);
                    $variant->decrement('stock', $item['quantity']);
                }

                $threshold = (int) config('marketplace.low_stock_threshold');
                $crossesLimit = $product->stock > $threshold && $product->stock - $item['quantity'] <= $threshold;
                $product->decrement('stock', $item['quantity']);
                if ($crossesLimit) {
                    $lowStock[] = $product->title;
                }

                $unit = (float) ($variant ? $variant->current_price : $product->current_price);
                $subtotal += $unit * $item['quantity'];

                $lines[] = [
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'variant_label' => $variant?->label,
                    'title' => $product->title,
                    'unit_price' => $unit,
                    'quantity' => $item['quantity'],
                    'listing_type' => $product->listing_type,
                ];
            }

            // Cupom da loja
            $discount = 0.0;
            $coupon = null;
            if (! empty($data['coupon_code'])) {
                $coupon = Coupon::where('store_id', $store->id)
                    ->where('code', strtoupper($data['coupon_code']))
                    ->lockForUpdate()
                    ->first();

                $reason = $coupon ? $coupon->rejectionReason($subtotal) : 'Cupom inválido.';
                if ($reason) {
                    throw ValidationException::withMessages(['coupon_code' => $reason]);
                }

                $discount = $coupon->discountFor($subtotal);
                $coupon->increment('used_count');
            }

            $shipping = $method === DeliveryMethod::LocalDelivery ? (float) $store->local_delivery_fee : 0.0;

            $order = Order::create([
                'buyer_id' => $request->user()->id,
                'store_id' => $store->id,
                'status' => OrderStatus::Pending,
                'delivery_method' => $method,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'shipping_fee' => $shipping,
                'commission' => $this->orders->commissionFor($lines),
                'total' => $subtotal - $discount + $shipping,
                'delivery_address' => $data['delivery_address'] ?? null,
                'coupon_id' => $coupon?->id,
                'payment_method' => $data['payment_method'],
                // Pagamento online tem prazo; pagar na retirada não expira.
                'expires_at' => $data['payment_method'] === 'on_pickup'
                    ? null
                    : now()->addMinutes(config('marketplace.payment_expiry_minutes')),
            ]);

            $order->items()->createMany(array_map(
                fn (array $l) => collect($l)->except('listing_type')->all(),
                $lines
            ));

            return $order;
        });

        $this->notifier->newOrder($order);
        $this->notifier->lowStock($store, $lowStock);

        // Envio ao ERP de cada integração ativa da loja (assíncrono).
        $store->erpConnections()->where('status', 'active')->get()
            ->each(fn ($conn) => PushOrderToErp::dispatch($order, $conn)->afterCommit());

        return response()->json($order->load('items'), 201);
    }

    /** Comprador cancela enquanto o pedido ainda não foi pago/preparado. */
    public function cancel(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('buy', $order);
        abort_unless(in_array($order->status, [OrderStatus::Pending, OrderStatus::Paid], true), 422, 'Este pedido não pode mais ser cancelado.');

        return response()->json($this->orders->cancel($order, 'Cancelado pelo comprador', notify: 'seller'));
    }

    /** POST /api/stores/{store}/coupons/validate — prévia do desconto no carrinho. */
    public function validateCoupon(Request $request, Store $store): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30'],
            'subtotal' => ['required', 'numeric', 'min:0'],
        ]);

        $coupon = Coupon::where('store_id', $store->id)->where('code', strtoupper($data['code']))->first();
        $reason = $coupon ? $coupon->rejectionReason((float) $data['subtotal']) : 'Cupom inválido.';

        if ($reason) {
            throw ValidationException::withMessages(['code' => $reason]);
        }

        return response()->json(['discount' => $coupon->discountFor((float) $data['subtotal'])]);
    }

    private function assertPaymentAvailable(Store $store, string $method): void
    {
        $ok = $method === 'on_pickup'
            ? $store->accepts_pay_on_pickup
            : $this->payments->storeAcceptsOnline($store);

        if (! $ok) {
            throw ValidationException::withMessages([
                'payment_method' => 'Esta loja não aceita essa forma de pagamento.',
            ]);
        }
    }

    private function assertDeliveryAvailable(Store $store, DeliveryMethod $method): void
    {
        $ok = match ($method) {
            DeliveryMethod::Pickup => $store->offers_pickup,
            DeliveryMethod::LocalDelivery => $store->offers_local_delivery,
        };

        if (! $ok) {
            throw ValidationException::withMessages([
                'delivery_method' => 'Esta loja não oferece esse tipo de entrega.',
            ]);
        }
    }
}
