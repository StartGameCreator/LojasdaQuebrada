<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Invoice extends Model
{
    protected $fillable = [
        'order_id', 'source', 'status', 'number', 'series', 'access_key',
        'issued_at', 'pdf_path', 'xml_path', 'external_id', 'error',
    ];

    // Caminhos ficam no servidor; o cliente só sabe se há arquivo e baixa por rota autenticada.
    protected $hidden = ['pdf_path', 'xml_path'];

    protected $appends = ['has_pdf', 'has_xml'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function getHasPdfAttribute(): bool
    {
        return (bool) $this->pdf_path;
    }

    public function getHasXmlAttribute(): bool
    {
        return (bool) $this->xml_path;
    }

    /** Apaga os arquivos do disco privado. */
    public function deleteFiles(): void
    {
        foreach ([$this->pdf_path, $this->xml_path] as $path) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
        }
    }
}
