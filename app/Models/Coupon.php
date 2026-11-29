<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Coupon extends Model
{
    protected $fillable = [
        'store_id', 'code', 'type', 'value', 'min_order',
        'max_uses', 'used_count', 'starts_at', 'ends_at', 'active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_order' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'active' => 'boolean',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** Retorna null se válido, ou a mensagem do motivo da recusa. */
    public function rejectionReason(float $subtotal): ?string
    {
        return match (true) {
            ! $this->active => 'Cupom inativo.',
            $this->starts_at && $this->starts_at->isFuture() => 'Cupom ainda não está válido.',
            $this->ends_at && $this->ends_at->isPast() => 'Cupom expirado.',
            $this->max_uses !== null && $this->used_count >= $this->max_uses => 'Cupom esgotado.',
            $subtotal < (float) $this->min_order => 'Pedido abaixo do valor mínimo do cupom (R$ '.number_format($this->min_order, 2, ',', '.').').',
            default => null,
        };
    }

    public function discountFor(float $subtotal): float
    {
        $discount = $this->type === 'percent'
            ? $subtotal * ((float) $this->value / 100)
            : (float) $this->value;

        return round(min($discount, $subtotal), 2);
    }
}
