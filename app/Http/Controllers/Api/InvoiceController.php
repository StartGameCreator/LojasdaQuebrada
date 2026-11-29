<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Jobs\IssueInvoiceViaErp;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\Erp\Contracts\IssuesInvoices;
use App\Services\Erp\ErpManager;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Nota fiscal do pedido: lojista anexa/emite, comprador e lojista baixam. */
class InvoiceController extends Controller
{
    public function __construct(private Notifier $notifier) {}

    /** GET /api/orders/{order}/invoice — null se ainda não há nota. */
    public function show(Order $order): JsonResponse
    {
        Gate::authorize('participate', $order);

        return response()->json($order->invoice);
    }

    /** GET /api/orders/{order}/invoice/{type}  (type = pdf | xml) */
    public function download(Order $order, string $type): StreamedResponse
    {
        Gate::authorize('participate', $order);
        abort_unless(in_array($type, ['pdf', 'xml'], true), 404);

        $invoice = $order->invoice;
        $path = $invoice?->{"{$type}_path"};
        abort_unless($path && Storage::disk('local')->exists($path), 404, 'Arquivo não disponível.');

        return Storage::disk('local')->download($path, "nota-fiscal-pedido-{$order->id}.{$type}");
    }

    /** POST /api/seller/orders/{order}/invoice (multipart) — anexa/atualiza a nota emitida fora da plataforma. */
    public function store(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('manage', $order);
        $this->assertInvoiceable($order);

        $data = $request->validate([
            'number' => ['required', 'string', 'max:20'],
            'series' => ['nullable', 'string', 'max:5'],
            'access_key' => ['nullable', 'digits:44'],
            'issued_at' => ['nullable', 'date'],
            'pdf' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            'xml' => ['nullable', 'file', 'mimetypes:text/xml,application/xml,text/plain', 'max:5120'],
        ]);

        $invoice = Invoice::firstOrNew(['order_id' => $order->id]);

        foreach (['pdf', 'xml'] as $type) {
            if ($request->hasFile($type)) {
                if ($invoice->{"{$type}_path"}) {
                    Storage::disk('local')->delete($invoice->{"{$type}_path"});
                }
                $invoice->{"{$type}_path"} = $request->file($type)->storeAs(
                    "invoices/{$order->store_id}",
                    "{$order->id}.{$type}",
                    'local',
                );
            }
        }

        $invoice->fill([
            'source' => 'manual',
            'status' => 'issued',
            'number' => $data['number'],
            'series' => $data['series'] ?? null,
            'access_key' => $data['access_key'] ?? null,
            'issued_at' => $data['issued_at'] ?? now(),
            'error' => null,
        ])->save();

        $this->notifier->invoiceIssued($order);

        return response()->json($invoice, 201);
    }

    /** POST /api/seller/orders/{order}/invoice/issue — pede ao ERP (em segundo plano) que emita a nota. */
    public function issue(Request $request, Order $order, ErpManager $manager): JsonResponse
    {
        Gate::authorize('manage', $order);
        $this->assertInvoiceable($order);

        if (! $order->external_id) {
            throw ValidationException::withMessages(['order' => 'Este pedido ainda não foi enviado ao ERP. Aguarde a sincronização.']);
        }

        $connection = $order->store->erpConnections()->where('status', 'active')->get()
            ->first(fn ($c) => $manager->for($c) instanceof IssuesInvoices);

        if (! $connection) {
            throw ValidationException::withMessages(['order' => 'Nenhum ERP conectado emite nota fiscal. Anexe a nota manualmente.']);
        }

        $invoice = Invoice::updateOrCreate(
            ['order_id' => $order->id],
            ['source' => 'erp', 'status' => 'processing', 'error' => null],
        );

        IssueInvoiceViaErp::dispatch($order, $connection);

        return response()->json($invoice, 202);
    }

    public function destroy(Order $order): JsonResponse
    {
        Gate::authorize('manage', $order);

        if ($invoice = $order->invoice) {
            $invoice->deleteFiles();
            $invoice->delete();
        }

        return response()->json(null, 204);
    }

    private function assertInvoiceable(Order $order): void
    {
        if (! in_array($order->status->value, OrderStatus::revenueValues(), true)) {
            throw ValidationException::withMessages(['order' => 'Só é possível emitir nota de pedidos pagos.']);
        }
    }
}
