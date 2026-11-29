<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Store extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'name', 'slug', 'description', 'logo_path',
        'city', 'state', 'neighborhood', 'address', 'zip', 'lat', 'lng',
        'offers_pickup', 'offers_local_delivery',
        'local_delivery_radius_km', 'local_delivery_fee',
        'vacation_mode', 'whatsapp', 'handling_time_hours', 'accepts_pay_on_pickup',
    ];

    protected $appends = ['logo_url'];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'offers_pickup' => 'boolean',
            'offers_local_delivery' => 'boolean',
            'vacation_mode' => 'boolean',
            'accepts_pay_on_pickup' => 'boolean',
            'local_delivery_fee' => 'decimal:2',
        ];
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function paymentAccounts(): HasMany
    {
        return $this->hasMany(StorePaymentAccount::class);
    }

    /** A loja tem conta ativa para receber Pix/cartão? */
    public function acceptsOnlinePayments(): bool
    {
        return $this->paymentAccounts()->where('active', true)->exists();
    }

    public function erpConnections(): HasMany
    {
        return $this->hasMany(ErpConnection::class);
    }
}
