<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ErpConnection extends Model
{
    protected $fillable = [
        'store_id', 'provider', 'credentials', 'settings',
        'status', 'token_expires_at', 'last_synced_at',
    ];

    // Nunca expor credenciais em JSON/API.
    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'token_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ErpSyncLog::class);
    }

    public function log(string $type, string $status, ?string $message = null, ?array $payload = null): ErpSyncLog
    {
        return $this->logs()->create(compact('type', 'status', 'message', 'payload'));
    }
}
