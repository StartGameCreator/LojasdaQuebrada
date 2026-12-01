<?php

namespace App\Jobs;

use App\Models\ErpConnection;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\Erp\Contracts\IssuesInvoices;
use App\Services\Erp\ErpManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Pede ao ERP da loja que emita a nota fiscal do pedido e guarda o resultado. */
class IssueInvoiceViaErp implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 120;

    public function __construct(public Order $order, public ErpConnection $erpConnection) {}

    public function handle(ErpManager $manager): void
    {
        $provider = $manager->for($this->erpConnection);

        if (! $provider instanceof IssuesInvoices) {
            throw new \RuntimeException("O ERP {$this->erpConnection->provider} não emite nota fiscal por aqui.");
        }

        $data = $provider->generateInvoice((string) $this->order->external_id);

        $invoice = Invoice::firstOrNew(['order_id' => $this->order->id]);
        $invoice->fill([
            'source' => 'erp',
            'status' => 'issued',
            'number' => $data['number'],
            'series' => $data['series'],
            'access_key' => $data['access_key'],
            'external_id' => $data['external_id'],
            'issued_at' => now(),
            'error' => null,
        ]);

        // Baixa o PDF/XML (se o ERP devolveu links) para o disco privado.
        $invoice->pdf_path = $this->download($data['pdf_url'], "invoices/{$this->order->store_id}/{$this->order->id}.pdf") ?? $invoice->pdf_path;
        $invoice->xml_path = $this->download($data['xml_url'], "invoices/{$this->order->store_id}/{$this->order->id}.xml") ?? $invoice->xml_path;
        $invoice->save();

        app(\App\Services\Notifier::class)->invoiceIssued($this->order);

        $this->erpConnection->log('invoice', 'success', "Nota do pedido #{$this->order->id} emitida", ['number' => $data['number']]);
    }

    public function failed(Throwable $e): void
    {
        Invoice::updateOrCreate(
            ['order_id' => $this->order->id],
            ['source' => 'erp', 'status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 500)],
        );
        $this->erpConnection->log('invoice', 'error', "Pedido #{$this->order->id}: {$e->getMessage()}");
    }

    private function download(?string $url, string $path): ?string
    {
        if (! $url || ! str_starts_with($url, 'http')) {
            return null;
        }

        $response = Http::timeout(30)->get($url);
        if ($response->failed() || $response->body() === '') {
            return null;
        }

        Storage::disk('local')->put($path, $response->body());

        return $path;
    }
}
