<?php

namespace App\Http\Controllers\Api\Seller;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Relatórios em CSV (abre direto no Excel): vendas, estoque e financeiro por período. */
class ReportController extends Controller
{
    private const PAYMENT = ['pix' => 'Pix', 'card' => 'Cartão', 'on_pickup' => 'Na retirada/entrega'];

    /** GET /api/seller/reports/sales?from=&to=&status= — uma linha por pedido. */
    public function sales(Request $request): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $request->validate(['status' => ['nullable', 'in:'.implode(',', array_column(OrderStatus::cases(), 'value'))]]);
        $storeId = $request->user()->store->id;

        $orders = Order::where('store_id', $storeId)
            ->whereBetween('created_at', [$from, $to])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->with(['items', 'buyer:id,name', 'invoice']);

        $rows = (function () use ($orders) {
            foreach ($orders->orderBy('id')->lazyById(500) as $o) {
                yield [
                    $o->id,
                    $o->created_at->format('d/m/Y H:i'),
                    $o->status->label(),
                    $o->buyer?->name,
                    $o->items->map(fn ($i) => "{$i->quantity}x {$i->title}".($i->variant_label ? " ({$i->variant_label})" : ''))->implode('; '),
                    $o->delivery_method->value === 'pickup' ? 'Retirada' : 'Entrega local',
                    self::PAYMENT[$o->payment_method] ?? $o->payment_method,
                    Csv::money($o->subtotal),
                    Csv::money($o->discount),
                    Csv::money($o->shipping_fee),
                    Csv::money($o->total),
                    Csv::money($o->commission),
                    Csv::money((float) $o->total - (float) $o->commission),
                    $o->invoice?->number,
                    $o->tracking_code,
                    $o->cancel_reason,
                ];
            }
        })();

        return Csv::download(
            "vendas_{$from->format('Ymd')}_{$to->format('Ymd')}.csv",
            ['Pedido', 'Data', 'Status', 'Comprador', 'Itens', 'Entrega', 'Pagamento', 'Subtotal', 'Desconto', 'Frete', 'Total', 'Comissão', 'Líquido', 'Nota fiscal', 'Rastreio', 'Motivo do cancelamento'],
            $rows,
        );
    }

    /** GET /api/seller/reports/products — estoque e desempenho; uma linha por anúncio (ou por variação). */
    public function products(Request $request): StreamedResponse
    {
        $products = Product::where('store_id', $request->user()->store->id)->with('variants');

        $rows = (function () use ($products) {
            foreach ($products->orderBy('id')->lazyById(500) as $p) {
                $base = [
                    $p->id,
                    $p->title,
                    $p->status === 'active' ? 'Ativo' : 'Pausado',
                    $p->listing_type === 'premium' ? 'Premium' : 'Clássico',
                ];
                $tail = [$p->sold_count, $p->views_count];

                if ($p->variants->isEmpty()) {
                    yield [...$base, $p->sku, '', Csv::money($p->price), $p->on_sale ? Csv::money($p->promo_price) : '', $p->stock, ...$tail];
                    continue;
                }

                foreach ($p->variants as $v) {
                    yield [...$base, $v->sku ?: $p->sku, $v->label, Csv::money($v->price ?? $p->price), $p->on_sale && ! $v->price ? Csv::money($p->promo_price) : '', $v->stock, ...$tail];
                }
            }
        })();

        return Csv::download(
            'estoque_'.now()->format('Ymd').'.csv',
            ['ID', 'Título', 'Status', 'Tipo', 'SKU', 'Variação', 'Preço', 'Preço promocional', 'Estoque', 'Vendidos (anúncio)', 'Visitas (anúncio)'],
            $rows,
        );
    }

    /** GET /api/seller/reports/financial?from=&to= — uma linha por dia (só pedidos pagos em diante). */
    public function financial(Request $request): StreamedResponse
    {
        [$from, $to] = $this->period($request);

        $days = DB::table('orders')
            ->where('store_id', $request->user()->store->id)
            ->whereBetween('created_at', [$from, $to])
            ->whereIn('status', OrderStatus::revenueValues())
            ->selectRaw('DATE(created_at) as day, COUNT(*) as orders, SUM(subtotal) as subtotal, SUM(discount) as discount, SUM(shipping_fee) as shipping, SUM(total) as total, SUM(commission) as commission')
            ->groupBy('day')
            ->orderBy('day')
            ->cursor();

        $rows = (function () use ($days) {
            foreach ($days as $d) {
                yield [
                    CarbonImmutable::parse($d->day)->format('d/m/Y'),
                    $d->orders,
                    Csv::money($d->subtotal),
                    Csv::money($d->discount),
                    Csv::money($d->shipping),
                    Csv::money($d->total),
                    Csv::money($d->commission),
                    Csv::money((float) $d->total - (float) $d->commission),
                ];
            }
        })();

        return Csv::download(
            "financeiro_{$from->format('Ymd')}_{$to->format('Ymd')}.csv",
            ['Dia', 'Pedidos', 'Subtotal', 'Descontos', 'Frete', 'Total', 'Comissão', 'Líquido'],
            $rows,
        );
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = CarbonImmutable::parse($data['to'] ?? now())->endOfDay();
        $from = CarbonImmutable::parse($data['from'] ?? $to->subDays(29))->startOfDay();

        abort_if($from->diffInDays($to) > 366, 422, 'O período máximo é de 1 ano.');

        return [$from, $to];
    }
}
