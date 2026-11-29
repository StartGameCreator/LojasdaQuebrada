<?php

namespace App\Services\Erp\Contracts;

use App\Models\Order;
use App\Services\Erp\DTO\ErpProduct;

interface ErpProvider
{
    /** Identificador usado em rotas e no banco: "bling", "tiny"... */
    public function key(): string;

    /**
     * Retorna uma página de produtos do ERP. Lista vazia = fim da paginação.
     *
     * @return list<ErpProduct>
     */
    public function fetchProducts(int $page): array;

    /** Atualiza o estoque de um produto no ERP. */
    public function updateStock(string $externalId, int $quantity): void;

    /** Envia um pedido de Lojas da Quebrada para o ERP. Retorna o id do pedido no ERP. */
    public function pushOrder(Order $order): string;

    /**
     * Interpreta um webhook recebido e devolve eventos normalizados:
     * [['type' => 'stock'|'product', 'external_id' => '123'], ...]
     *
     * @return list<array{type: string, external_id: string}>
     */
    public function parseWebhook(array $payload): array;

    /** Retorna credenciais renovadas se o token expirou/vai expirar; null se nada mudou. */
    public function refreshCredentials(): ?array;
}
