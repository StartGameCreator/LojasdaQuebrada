<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Preparing = 'preparing';
    case ReadyForPickup = 'ready_for_pickup';
    case OutForDelivery = 'out_for_delivery';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Aguardando pagamento',
            self::Paid => 'Pago — preparar',
            self::Preparing => 'Em preparação',
            self::ReadyForPickup => 'Pronto para retirada',
            self::OutForDelivery => 'Saiu para entrega',
            self::Completed => 'Concluído',
            self::Cancelled => 'Cancelado',
        };
    }

    /**
     * Máquina de estados: próximos status permitidos para o lojista.
     *
     * @return list<self>
     */
    public function allowedNext(DeliveryMethod $method): array
    {
        return match ($this) {
            self::Pending => [self::Paid, self::Cancelled],
            self::Paid => [self::Preparing, self::Cancelled],
            self::Preparing => [
                $method === DeliveryMethod::Pickup ? self::ReadyForPickup : self::OutForDelivery,
                self::Cancelled,
            ],
            self::ReadyForPickup, self::OutForDelivery => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    /** Status que contam como venda efetivada (receita). */
    public static function revenueValues(): array
    {
        return [
            self::Paid->value, self::Preparing->value, self::ReadyForPickup->value,
            self::OutForDelivery->value, self::Completed->value,
        ];
    }
}
