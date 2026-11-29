<?php

namespace App\Services\Erp\Providers;

use App\Models\Order;
use App\Services\Erp\Contracts\ErpProvider;
use App\Services\Erp\Contracts\IssuesInvoices;
use App\Services\Erp\DTO\ErpProduct;
use App\Services\Erp\Exceptions\ErpException;
use Illuminate\Support\Facades\Http;

/**
 * Tiny ERP API v2 (autenticação por token). Credenciais esperadas: ['token' => ...]
 *
 * Observação: o Tiny também possui API v3 com OAuth2. Se a conta do lojista usar a v3,
 * crie um TinyV3Provider seguindo o modelo do BlingProvider e registre em config/erp.php.
 */
class TinyProvider implements ErpProvider, IssuesInvoices
{
    public function __construct(private array $credentials) {}

    public function key(): string
    {
        return 'tiny';
    }

    /** @return array<string, mixed> */
    private function call(string $endpoint, array $params = []): array
    {
        $response = Http::asForm()
            ->timeout(30)
            ->retry(2, 500, throw: false)
            ->post(config('erp.tiny.base_url')."/{$endpoint}", array_merge($params, [
                'token' => $this->credentials['token'] ?? '',
                'formato' => 'JSON',
            ]));

        if ($response->failed()) {
            throw ErpException::requestFailed('tiny', $response->status(), $response->body());
        }

        $retorno = $response->json('retorno', []);

        // Tiny responde HTTP 200 mesmo em erro; o status real vem no corpo.
        if (($retorno['status'] ?? 'OK') === 'Erro') {
            $msg = $retorno['erros'][0]['erro'] ?? 'Erro desconhecido';
            // "A consulta não retornou registros" = fim da paginação, não é falha.
            if (($retorno['codigo_erro'] ?? null) == 20) {
                return ['produtos' => []];
            }
            throw new ErpException("[tiny] {$msg}");
        }

        return $retorno;
    }

    public function fetchProducts(int $page): array
    {
        $retorno = $this->call('produtos.pesquisa.php', ['pesquisa' => '', 'pagina' => $page]);

        $products = [];
        foreach ($retorno['produtos'] ?? [] as $row) {
            $p = $row['produto'];

            $stock = $this->call('produto.obter.estoque.php', ['id' => $p['id']]);

            $products[] = new ErpProduct(
                externalId: (string) $p['id'],
                title: $p['nome'],
                price: (float) ($p['preco'] ?? 0),
                stock: (int) ($stock['produto']['saldo'] ?? 0),
                sku: $p['codigo'] ?? null,
                active: ($p['situacao'] ?? 'A') === 'A',
            );
        }

        return $products;
    }

    public function updateStock(string $externalId, int $quantity): void
    {
        $this->call('produto.atualizar.estoque.php', [
            'estoque' => json_encode(['estoque' => [
                'idProduto' => $externalId,
                'tipo' => 'B', // balanço
                'quantidade' => $quantity,
                'observacoes' => 'Atualizado por Lojas da Quebrada',
            ]]),
        ]);
    }

    public function pushOrder(Order $order): string
    {
        $order->loadMissing(['items.product', 'buyer']);

        $retorno = $this->call('pedido.incluir.php', [
            'pedido' => json_encode(['pedido' => [
                'data_pedido' => $order->created_at->format('d/m/Y'),
                'numero_pedido_ecommerce' => (string) $order->id,
                'cliente' => ['nome' => $order->buyer->name],
                'itens' => $order->items->map(fn ($i) => ['item' => [
                    'codigo' => $i->product->sku,
                    'descricao' => $i->title,
                    'unidade' => 'UN',
                    'quantidade' => $i->quantity,
                    'valor_unitario' => (float) $i->unit_price,
                ]])->all(),
                'valor_frete' => (float) $order->shipping_fee,
            ]]),
        ]);

        return (string) ($retorno['registros']['registro']['id'] ?? '');
    }

    public function parseWebhook(array $payload): array
    {
        // Tiny (notificações de estoque): { "tipo": "estoque", "dados": { "idProduto": "123" } }
        $id = $payload['dados']['idProduto'] ?? $payload['dados']['id'] ?? null;
        if (! $id) {
            return [];
        }

        $type = ($payload['tipo'] ?? '') === 'estoque' ? 'stock' : 'product';

        return [['type' => $type, 'external_id' => (string) $id]];
    }

    /**
     * Emissão de NF-e pelo Tiny (API v2): gerar.nota.fiscal.pedido, nota.fiscal.obter e nota.fiscal.obter.link.
     * ATENÇÃO: nomes de campos escritos a partir da documentação pública; validar numa conta de teste.
     */
    public function generateInvoice(string $externalOrderId): array
    {
        $generated = $this->call('gerar.nota.fiscal.pedido.php', ['id' => $externalOrderId, 'modelo' => 'NFe']);
        $nfId = $generated['registros']['registro']['idNotaFiscal'] ?? $generated['nota_fiscal']['id'] ?? null;
        if (! $nfId) {
            throw new ErpException('[tiny] a API não devolveu o id da nota fiscal gerada.');
        }

        $nf = $this->call('nota.fiscal.obter.php', ['id' => $nfId])['nota_fiscal'] ?? [];
        $link = $this->call('nota.fiscal.obter.link.php', ['id' => $nfId])['link_nfe'] ?? null;

        return [
            'number' => isset($nf['numero']) ? (string) $nf['numero'] : null,
            'series' => isset($nf['serie']) ? (string) $nf['serie'] : null,
            'access_key' => $nf['chave_acesso'] ?? null,
            'pdf_url' => $link,
            'xml_url' => null,
            'external_id' => (string) $nfId,
        ];
    }

    public function refreshCredentials(): ?array
    {
        return null; // token estático, nada a renovar
    }
}
