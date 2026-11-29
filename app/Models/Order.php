<?php

namespace App\Models;

use App\Enums\DeliveryMethod;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    protected $fillable = [
        'buyer_id', 'store_id', 'status', 'delivery_method',
        'subtotal', 'shipping_fee', 'discount', 'commission', 'total',
        'delivery_address', 'external_id', 'coupon_id',
        'payment_method', 'expires_at',
        'carrier', 'tracking_code', 'shipped_at', 'delivered_at', 'cancel_reason', 'label_printed_at',
    ];

    protected $appends = ['allowed_next'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'delivery_method' => DeliveryMethod::class,
            'delivery_address' => 'array',
            'subtotal' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'discount' => 'decimal:2',
            'commission' => 'decimal:2',
            'total' => 'decimal:2',
            'expires_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'label_printed_at' => 'datetime',
        ];
    }

    /**
     * Próximos status que o lojista pode aplicar (para montar os botões da tela).
     * Pedido pago online é confirmado pelo webhook: o lojista não pode "confirmar pagamento" à mão.
     */
    public function getAllowedNextAttribute(): array
    {
        $next = $this->status->allowedNext($this->delivery_method);

        if ($this->payment_method !== 'on_pickup') {
            $next = array_filter($next, fn (OrderStatus $s) => $s !== OrderStatus::Paid);
        }

        return array_values(array_map(fn (OrderStatus $s) => $s->value, $next));
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(OrderMessage::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
