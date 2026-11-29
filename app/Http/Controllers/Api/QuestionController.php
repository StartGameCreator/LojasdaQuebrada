<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Perguntas e respostas dos anúncios (comprador pergunta, lojista responde). */
class QuestionController extends Controller
{
    public function __construct(private Notifier $notifier) {}

    /** Público: perguntas já respondidas do anúncio. */
    public function forProduct(Product $product): JsonResponse
    {
        return response()->json(
            $product->questions()->whereNotNull('answered_at')->with('author:id,name')->latest('answered_at')->paginate(10)
        );
    }

    public function ask(Request $request, Product $product): JsonResponse
    {
        abort_if($product->store->user_id === $request->user()->id, 422, 'Você não pode perguntar no seu próprio anúncio.');

        $data = $request->validate(['question' => ['required', 'string', 'min:5', 'max:500']]);

        $question = $product->questions()->create($data + ['user_id' => $request->user()->id]);
        $this->notifier->newQuestion($question);

        return response()->json($question, 201);
    }

    // ---- Lojista ----

    /** GET /api/seller/questions?status=unanswered|answered */
    public function inbox(Request $request): JsonResponse
    {
        $storeId = $request->user()->store->id;

        $questions = ProductQuestion::whereHas('product', fn ($q) => $q->where('store_id', $storeId))
            ->with(['product:id,title,slug', 'author:id,name'])
            ->when($request->query('status') === 'unanswered', fn ($q) => $q->whereNull('answered_at'))
            ->when($request->query('status') === 'answered', fn ($q) => $q->whereNotNull('answered_at'))
            ->oldest()
            ->paginate(20);

        return response()->json($questions);
    }

    public function answer(Request $request, ProductQuestion $question): JsonResponse
    {
        Gate::authorize('manage', $question);

        $data = $request->validate(['answer' => ['required', 'string', 'min:2', 'max:2000']]);
        $question->update($data + ['answered_at' => now()]);
        $this->notifier->questionAnswered($question);

        return response()->json($question);
    }

    public function destroy(Request $request, ProductQuestion $question): JsonResponse
    {
        Gate::authorize('manage', $question);
        $question->delete();

        return response()->json(null, 204);
    }
}
