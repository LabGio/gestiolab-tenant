<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\Ddt;
use App\Models\WorkOrder;
use App\Models\Worker;
use App\Services\CompanyService;
use App\Services\WorkOrderDdtService;
use App\Support\PolymorphicDeleteConstraint;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WorkerPortalDdtController extends Controller
{
    public function __construct(
        private readonly WorkOrderDdtService $ddtService,
        private readonly CompanyService $companyService,
    ) {
        $this->middleware('auth:worker');
    }

    public function index(WorkOrder $workOrder)
    {
        $worker = $this->authorizeWorker($workOrder);
        $workOrder->load(['workOrderable', 'ddts.items.product', 'ddts.shippingAddress']);

        return view('wo.ddts.index', compact('workOrder', 'worker'));
    }

    public function create(WorkOrder $workOrder)
    {
        $worker = $this->authorizeWorker($workOrder);
        $this->abortIfClosed($workOrder);
        $context = $this->formContext($workOrder);
        $ddt = new Ddt(['ddt_date' => now(), 'status' => 'draft']);

        return view('wo.ddts.create', compact('workOrder', 'worker', 'ddt') + $context);
    }

    public function store(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $worker = $this->authorizeWorker($workOrder);
        $this->abortIfClosed($workOrder);
        $ddt = $this->ddtService->create($workOrder, $this->validatedDdt($request));
        $this->audit('workorder.ddt.created', $workOrder, $ddt, $worker);

        return redirect()->route('wo.work-orders.ddts.edit', [$workOrder, $ddt])
            ->with('success', 'DDT creato. Puoi verificare materiali e firma destinatario.');
    }

    public function edit(WorkOrder $workOrder, Ddt $ddt)
    {
        $worker = $this->authorizeWorker($workOrder);
        $ddt = $this->ddtForWorkOrder($workOrder, $ddt);
        $this->abortIfClosed($workOrder);
        $this->abortIfInvoiced($ddt);
        $ddt->load('items.serials');
        $context = $this->formContext($workOrder);

        return view('wo.ddts.edit', compact('workOrder', 'worker', 'ddt') + $context);
    }

    public function update(Request $request, WorkOrder $workOrder, Ddt $ddt): RedirectResponse
    {
        $worker = $this->authorizeWorker($workOrder);
        $ddt = $this->ddtForWorkOrder($workOrder, $ddt);
        $this->abortIfClosed($workOrder);
        $this->abortIfInvoiced($ddt);
        $this->ddtService->update($ddt, $workOrder, $this->validatedDdt($request));
        $this->audit('workorder.ddt.updated', $workOrder, $ddt, $worker);

        return redirect()->route('wo.work-orders.ddts.edit', [$workOrder, $ddt])
            ->with('success', 'DDT aggiornato correttamente.');
    }

    public function destroy(WorkOrder $workOrder, Ddt $ddt): RedirectResponse
    {
        $worker = $this->authorizeWorker($workOrder);
        $ddt = $this->ddtForWorkOrder($workOrder, $ddt);
        $this->abortIfClosed($workOrder);
        $this->abortIfInvoiced($ddt);
        $ddtId = $ddt->id;
        try {
            $this->ddtService->delete($ddt);
        } catch (QueryException $exception) {
            if (!PolymorphicDeleteConstraint::matches($exception, ['work_orders.work_orderable.ddt'])) {
                throw $exception;
            }

            return back()->with('error', 'DDT collegato a una WorkOrder: eliminazione non consentita.');
        }
        $this->audit('workorder.ddt.deleted', $workOrder, null, $worker, ['ddt_id' => $ddtId]);

        return redirect()->route('wo.work-orders.ddts.index', $workOrder)
            ->with('success', 'DDT eliminato correttamente.');
    }

    public function pdf(WorkOrder $workOrder, Ddt $ddt)
    {
        $this->authorizeWorker($workOrder);
        $ddt = $this->ddtForWorkOrder($workOrder, $ddt);
        $ddt->load(['customer', 'shippingAddress', 'items.product', 'items.serials', 'workOrder.signature', 'workOrder.timeEntries']);
        $companyData = $this->companyService->getCompanyDataForPdf();

        return PDF::loadView('ddts.pdf', compact('ddt', 'companyData'))
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait')
            ->stream('ddt_' . ($ddt->ddt_number ?: $ddt->id) . '.pdf');
    }

    public function signatureForm(WorkOrder $workOrder, Ddt $ddt)
    {
        $worker = $this->authorizeWorker($workOrder);
        $ddt = $this->ddtForWorkOrder($workOrder, $ddt);
        $this->abortIfClosed($workOrder);
        $this->abortIfInvoiced($ddt);

        return view('wo.ddts.signature', compact('workOrder', 'worker', 'ddt'));
    }

    public function storeSignature(Request $request, WorkOrder $workOrder, Ddt $ddt): RedirectResponse
    {
        $worker = $this->authorizeWorker($workOrder);
        $ddt = $this->ddtForWorkOrder($workOrder, $ddt);
        $this->abortIfClosed($workOrder);
        $this->abortIfInvoiced($ddt);
        $data = $request->validate([
            'recipient_signature' => ['required', 'string', 'max:255'],
            'recipient_signature_data' => ['required', 'string'],
        ]);

        $this->ddtService->saveRecipientSignature($ddt, $data['recipient_signature'], $data['recipient_signature_data']);
        $this->audit('workorder.ddt.recipient_signed', $workOrder, $ddt, $worker);

        return redirect()->route('wo.work-orders.ddts.edit', [$workOrder, $ddt])
            ->with('success', 'Firma destinatario salvata.');
    }

    public function showSignatureImage(WorkOrder $workOrder, Ddt $ddt)
    {
        $this->authorizeWorker($workOrder);
        $ddt = $this->ddtForWorkOrder($workOrder, $ddt);
        abort_if(empty($ddt->recipient_signature_path), 404);
        $path = \App\Services\TenantSignatureStorage::ddt($ddt, 'recipient', (string) $ddt->recipient_signature_path);
        $disk = Storage::disk('signatures');
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), ['Cache-Control' => 'private, max-age=3600']);
    }

    private function formContext(WorkOrder $workOrder): array
    {
        $workOrder->loadMissing('workOrderable');
        $customer = $workOrder->workOrderable?->customer;
        abort_unless($customer, 422, 'La WorkOrder non ha un cliente valido per creare DDT.');

        $shippingAddresses = Address::query()
            ->where('customer_id', $customer->id)
            ->ofType('SHIPPING')
            ->orderByDesc('is_default')
            ->orderBy('address_id')
            ->get();

        return [
            'customer' => $customer,
            'shippingAddresses' => $shippingAddresses,
            'productCatalog' => $this->ddtService->catalog(),
        ];
    }

    private function validatedDdt(Request $request): array
    {
        return $request->validate([
            'ddt_date' => ['required', 'date'],
            'status' => ['required', 'in:draft,confirmed,sent,delivered'],
            'shipping_address_id' => ['nullable', 'integer', 'exists:addresses,address_id'],
            'packages_count' => ['nullable', 'integer', 'min:0'],
            'goods_appearance' => ['nullable', 'string', 'max:255'],
            'transportation_method' => ['nullable', 'string', 'max:255'],
            'freight_type' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'regex:/^\d+(\.\d{1,3})?$/'],
            'items.*.serial_ids' => ['nullable', 'array'],
            'items.*.serial_ids.*' => ['integer', 'exists:product_serials,id'],
        ]);
    }

    private function authorizeWorker(WorkOrder $workOrder): Worker
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();
        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        return $worker;
    }

    private function ddtForWorkOrder(WorkOrder $workOrder, Ddt $ddt): Ddt
    {
        return $workOrder->ddts()->whereKey($ddt->getKey())->firstOrFail();
    }

    private function abortIfClosed(WorkOrder $workOrder): void
    {
        abort_if($workOrder->isClosed(), 403, 'La WorkOrder e chiusa. I DDT restano solo consultabili.');
    }

    private function abortIfInvoiced(Ddt $ddt): void
    {
        $ddt->assertWritable();
        abort_if(!empty($ddt->invoice_id), 403, 'DDT già fatturato: modifica non consentita.');
    }

    private function audit(string $message, WorkOrder $workOrder, ?Ddt $ddt, Worker $worker, array $extra = []): void
    {
        Log::channel(config('audit.channel', 'audit'))->info($message, array_merge([
            'actor' => [
                'type' => $worker::class,
                'id' => (string) $worker->getKey(),
                'email' => $worker->email,
                'name' => $worker->name,
            ],
            'work_order_id' => (string) $workOrder->id,
            'ddt_id' => $ddt ? (string) $ddt->id : null,
            'request' => [
                'ip' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ],
        ], $extra));
    }
}
