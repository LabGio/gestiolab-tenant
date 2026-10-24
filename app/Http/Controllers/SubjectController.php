<?php

namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use App\Models\ReceivedInvoice;
use App\Models\Subject;
use App\Services\SubjectDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubjectController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request): View
    {
        $perPage = (int) ($request->input('per_page') ?: 10);
        $perPage = in_array($perPage, [5, 10, 25, 50], true) ? $perPage : 10;

        $trashed = (bool) $request->boolean('trashed');
        $search = trim((string) $request->input('search', ''));
        $role = (string) $request->input('role', 'all');
        $sort = (string) $request->input('sort', 'id');
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';
        $allowedSorts = ['id', 'company_name', 'roles', 'vat_number', 'email', 'phone', 'status', 'created_at'];

        $query = Subject::query();
        if ($trashed) {
            $query->onlyTrashed();
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('company_name', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%")
                    ->orWhere('vat_number', 'like', "%{$search}%")
                    ->orWhere('tax_code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('pec', 'like', "%{$search}%")
                    ->orWhere('sdi_code', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($role === 'customer') {
            $query->where('is_customer', true);
        } elseif ($role === 'supplier') {
            $query->where('is_supplier', true);
        }

        if (in_array($sort, $allowedSorts, true)) {
            if ($sort === 'roles') {
                $query->orderBy('is_customer', $direction)
                    ->orderBy('is_supplier', $direction);
            } else {
                $query->orderBy($sort, $direction);
            }
        } else {
            $query->orderByDesc('id');
        }

        $subjects = $query->paginate($perPage)->appends($request->query());

        return view('subjects.index', compact('subjects', 'trashed', 'role'));
    }

    public function create(Request $request): View
    {
        $role = (string) $request->query('role', 'all');
        $paymentMethods = PaymentMethod::query()->where('is_active', true)->orderBy('name')->get();

        return view('subjects.create', compact('role', 'paymentMethods'));
    }

    public function store(Request $request, SubjectDataService $subjectData): RedirectResponse
    {
        $validated = $subjectData->validate($request, 'subject');
        $subject = $subjectData->save($validated, 'subject');

        return redirect()->route('subjects.show', $subject)->with('success', 'Soggetto creato con successo.');
    }

    public function show(Subject $subject): View
    {
        $subject->load(['addresses', 'contacts', 'paymentMethod']);

        $lastReceivedInvoices = collect();
        if ((bool) $subject->is_supplier) {
            $lastReceivedInvoices = ReceivedInvoice::query()
                ->where('supplier_id', $subject->id)
                ->latest('invoice_date')
                ->limit(20)
                ->get(['id', 'invoice_number', 'invoice_date', 'total', 'status']);
        }

        return view('subjects.show', compact('subject', 'lastReceivedInvoices'));
    }

    public function edit(Subject $subject): View
    {
        $paymentMethods = PaymentMethod::query()->where('is_active', true)->orderBy('name')->get();

        return view('subjects.edit', compact('subject', 'paymentMethods'));
    }

    public function update(Request $request, Subject $subject, SubjectDataService $subjectData): RedirectResponse
    {
        $validated = $subjectData->validate($request, 'subject', $subject);
        $subjectData->save($validated, 'subject', $subject);

        return redirect()->route('subjects.show', $subject)->with('success', 'Soggetto aggiornato con successo.');
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        $subject->delete();

        return redirect()->route('subjects.index')->with('success', 'Soggetto eliminato con successo.');
    }

    public function restore(int $subject): RedirectResponse
    {
        $model = Subject::withTrashed()->findOrFail($subject);
        $model->restore();

        return redirect()->route('subjects.index')->with('success', 'Soggetto ripristinato con successo.');
    }
}
