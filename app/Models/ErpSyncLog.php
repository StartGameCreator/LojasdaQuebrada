<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErpSyncLog extends Model
{
    protected $fillable = ['erp_connection_id', 'type', 'status', 'message', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(ErpConnection::class, 'erp_connection_id');
    }
}
