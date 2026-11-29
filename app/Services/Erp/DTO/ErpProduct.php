<?php

namespace App\Services\Erp\DTO;

/**
 * Formato neutro de produto: cada provider traduz o payload do ERP para este DTO,
 * e o resto do sistema nunca conhece detalhes de Bling/Tiny.
 */
final readonly class ErpProduct
{
    public function __construct(
        public string $externalId,
        public string $title,
        public float $price,
        public int $stock,
        public ?string $sku = null,
        public ?string $description = null,
        public bool $active = true,
    ) {}
}
