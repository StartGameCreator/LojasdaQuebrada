<?php

namespace App\Services\Erp\Contracts;

/**
 * Provider de ERP que consegue emitir a nota fiscal de um pedido já enviado a ele.
 * Interface separada de ErpProvider porque nem todo ERP oferece isso.
 */
interface IssuesInvoices
{
    /**
     * Gera e transmite a nota do pedido (id do pedido NO ERP) e devolve os dados normalizados.
     *
     * @return array{number: ?string, series: ?string, access_key: ?string, pdf_url: ?string, xml_url: ?string, external_id: ?string}
     */
    public function generateInvoice(string $externalOrderId): array;
}
