<?php

namespace App\Http\Controllers\Api\Seller;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\ReputationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** "Resumo" do lojista: vendas, pendências e alertas dos últimos 30 dias. */
class DashboardController extends Controller
{
    public function __invoke(Request $request, ReputationService $reputation): JsonResponse
    {
        $store = $request->user()->store;
        $days = 30;
        $from = now()->subDays($days - 1)->startOfDay();
        $revenueStatuses = OrderStatus::revenueValues();

        $orders = DB::table('orders')
            ->where('store_id', $store->id)
            ->where('created_at', '>=', $from)
            ->whereIn('status', $revenueStatuses)
            ->get(['total', 'commission', 'created_at']);

        $revenue = (float) $orders->sum('total');
        $commission = (float) $orders->sum('commission');

        // Série diária completa (dias sem venda aparecem com zero).
        $byDay = $orders->groupBy(fn ($o) => substr($o->created_at, 0, 10));
        $daily = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $from->copy()->addDays($i)->format('Y-m-d');
            $group = $byDay->get($date, collect());
            $daily[] = ['date' => $date, 'revenue' => round((float) $group->sum('total'), 2), 'orders' => $group->count()];
        }

        $topProducts = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.store_id', $store->id)
            ->where('orders.created_at', '>=', $from)
            ->whereIn('orders.status', $revenueStatuses)
            ->selectRaw('order_items.product_id, order_items.title, SUM(order_items.quantity) as quantity, SUM(order_items.quantity * order_items.unit_price) as revenue')
            ->groupBy('order_items.product_id', 'order_items.title')
            ->orderByDesc('quantity')
            ->limit(5)
            ->get();

        $statusCounts = DB::table('orders')
            ->where('store_id', $store->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return response()->json([
            'period_days' => $days,
            'revenue' => round($revenue, 2),
            'commission' => round($commission, 2),
            'net' => round($revenue - $commission, 2),
            'orders_count' => $orders->count(),
            'avg_ticket' => $orders->count() ? round($revenue / $orders->count(), 2) : 0,
            'status_counts' => $statusCounts,
            'to_ship' => ($statusCounts[OrderStatus::Paid->value] ?? 0) + ($statusCounts[OrderStatus::Preparing->value] ?? 0),
            'daily' => $daily,
            'top_products' => $topProducts,
            'low_stock' => Product::where('store_id', $store->id)
                ->where('status', 'active')
                ->where('stock', '<=', config('marketplace.low_stock_threshold'))
                ->orderBy('stock')
                ->limit(8)
                ->get(['id', 'title', 'stock']),
            'unanswered_questions' => DB::table('product_questions')
                ->join('products', 'products.id', '=', 'product_questions.product_id')
                ->where('products.store_id', $store->id)
                ->whereNull('product_questions.answered_at')
                ->count(),
            'reputation' => $reputation->forStore($store),
        ]);
    }
}
