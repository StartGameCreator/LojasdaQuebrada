<?php

namespace App\Services;

use App\Models\Store;
use Illuminate\Support\Facades\DB;

/**
 * Reputação do lojista (inspirada nas cores do Mercado Livre), calculada dos últimos 90 dias:
 * nota média, taxa de cancelamento e taxa de perguntas respondidas.
 */
class ReputationService
{
    public function forStore(Store $store): array
    {
        $since = now()->subDays(90);

        $reviews = DB::table('reviews')->where('store_id', $store->id);
        $reviewsCount = (clone $reviews)->count();
        $rating = $reviewsCount ? round((float) (clone $reviews)->avg('rating'), 2) : null;

        $orders = DB::table('orders')->where('store_id', $store->id)->where('created_at', '>=', $since);
        $totalOrders = (clone $orders)->count();
        $cancelled = (clone $orders)->where('status', 'cancelled')->count();
        $completed = DB::table('orders')->where('store_id', $store->id)->where('status', 'completed')->count();

        $questions = DB::table('product_questions')
            ->join('products', 'products.id', '=', 'product_questions.product_id')
            ->where('products.store_id', $store->id)
            ->where('product_questions.created_at', '>=', $since);
        $questionsCount = (clone $questions)->count();
        $answered = (clone $questions)->whereNotNull('product_questions.answered_at')->count();

        $cancellationRate = $totalOrders ? round($cancelled / $totalOrders, 4) : 0.0;
        $answerRate = $questionsCount ? round($answered / $questionsCount, 4) : 1.0;

        return [
            'level' => $this->level($completed, $rating, $cancellationRate, $answerRate),
            'rating' => $rating,
            'reviews_count' => $reviewsCount,
            'completed_orders' => $completed,
            'cancellation_rate' => $cancellationRate,
            'answer_rate' => $answerRate,
        ];
    }

    private function level(int $completed, ?float $rating, float $cancellation, float $answer): string
    {
        if ($completed < 5 || $rating === null) {
            return 'new'; // ainda sem histórico suficiente
        }

        return match (true) {
            $rating >= 4.5 && $cancellation <= 0.02 && $answer >= 0.9 => 'excellent',
            $rating >= 4.0 && $cancellation <= 0.05 && $answer >= 0.7 => 'good',
            $rating >= 3.0 && $cancellation <= 0.10 => 'regular',
            default => 'attention',
        };
    }
}
