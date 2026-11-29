<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderMessage;
use App\Models\ProductQuestion;
use App\Models\Store;
use App\Models\User;
use App\Notifications\AppNotification;
use Throwable;

/**
 * Ponto único dos avisos da plataforma (textos e destinatários).
 * Uma falha ao avisar (fila fora do ar, e-mail inválido…) nunca pode quebrar a compra: só é registrada.
 */
class Notifier
{
    public function newOrder(Order $order): void
    {
        $this->send($order->store->owner, 'order.new', "Novo pedido #{$order->id}", "Você recebeu um pedido de R$ ".$this->money($order->total).'.', '/vendedor/vendas');
    }

    /** Pagamento online aprovado: avisa o lojista (preparar) e o comprador (confirmação). */
    public function orderPaid(Order $order): void
    {
        $this->send($order->store->owner, 'order.paid', "Pedido #{$order->id} pago", 'O pagamento foi confirmado. Já pode preparar o pedido.', '/vendedor/vendas');
        $this->send($order->buyer, 'order.status', "Pagamento do pedido #{$order->id} confirmado", 'Recebemos seu pagamento. A loja já foi avisada.', '/compras');
    }

    /** Mudança de status feita pelo lojista → avisa o comprador. */
    public function orderStatus(Order $order): void
    {
        $text = match ($order->status) {
            OrderStatus::Paid => ['Pagamento confirmado', 'A loja confirmou o recebimento do pagamento.'],
            OrderStatus::Preparing => ['Pedido em preparação', 'A loja começou a preparar seu pedido.'],
            OrderStatus::ReadyForPickup => ['Pedido pronto para retirada', 'Você já pode retirar seu pedido na loja.'],
            OrderStatus::OutForDelivery => ['Pedido saiu para entrega', 'Seu pedido está a caminho.'],
            OrderStatus::Completed => ['Pedido concluído', 'Gostou? Avalie sua compra em "Minhas compras".'],
            default => null,
        };

        if ($text) {
            $this->send($order->buyer, 'order.status', "Pedido #{$order->id}: {$text[0]}", $text[1], '/compras');
        }
    }

    /** @param 'buyer'|'seller' $to quem deve ser avisado do cancelamento */
    public function orderCancelled(Order $order, string $to): void
    {
        $user = $to === 'seller' ? $order->store->owner : $order->buyer;
        $url = $to === 'seller' ? '/vendedor/vendas' : '/compras';

        $this->send($user, 'order.status', "Pedido #{$order->id} cancelado", $order->cancel_reason ?: 'O pedido foi cancelado.', $url);
    }

    public function newQuestion(ProductQuestion $question): void
    {
        $product = $question->product;
        $this->send($product->store->owner, 'question.new', 'Nova pergunta no seu anúncio', "“{$question->question}” — {$product->title}", '/vendedor/perguntas');
    }

    public function questionAnswered(ProductQuestion $question): void
    {
        $product = $question->product;
        $this->send($question->author, 'question.answered', 'Sua pergunta foi respondida', "{$product->title}: {$question->answer}", "/produto/{$product->slug}");
    }

    /** Mensagem pós-venda → avisa o outro participante da conversa. */
    public function newMessage(OrderMessage $message): void
    {
        $order = $message->order;
        $fromBuyer = $message->user_id === $order->buyer_id;

        $this->send(
            $fromBuyer ? $order->store->owner : $order->buyer,
            'message.new',
            "Nova mensagem no pedido #{$order->id}",
            mb_strimwidth($message->body, 0, 140, '…'),
            $fromBuyer ? '/vendedor/vendas' : '/compras',
        );
    }

    public function invoiceIssued(Order $order): void
    {
        $this->send($order->buyer, 'invoice.issued', "Nota fiscal do pedido #{$order->id}", 'A nota fiscal já está disponível em "Minhas compras".', '/compras');
    }

    /** @param list<string> $titles anúncios cujo estoque acabou de ficar baixo */
    public function lowStock(Store $store, array $titles): void
    {
        if ($titles === []) {
            return;
        }

        $list = implode(', ', array_slice($titles, 0, 3)).(count($titles) > 3 ? ' e outros' : '');
        $this->send($store->owner, 'stock.low', 'Estoque baixo', "Repor: {$list}.", '/vendedor/anuncios');
    }

    private function send(?User $user, string $kind, string $title, string $body, string $url): void
    {
        if (! $user) {
            return;
        }

        try {
            $user->notify(new AppNotification($kind, $title, $body, $url));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function money(string|float $value): string
    {
        return number_format((float) $value, 2, ',', '.');
    }
}
