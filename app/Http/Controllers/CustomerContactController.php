<?php

namespace App\Http\Controllers;

use App\Models\CustomerContact;
use App\Models\Customer;
use Illuminate\Http\Request;

class CustomerContactController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $contacts = CustomerContact::with('customer')->paginate(15);
        return view('customer_contacts.index', compact('contacts'));
    }

    public function create()
    {
        $customers = Customer::orderBy('company_name')->get();
        return view('customer_contacts.create', compact('customers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'contact_type' => 'nullable|in:PRIMARY,SECONDARY,BILLING,TECHNICAL',
            'first_name' => 'required|string|max:50',
            'last_name' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'phone' => 'nullable|string|max:20',
            'mobile' => 'nullable|string|max:20',
            'position' => 'nullable|string|max:200',
            'is_default' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ]);

        $contact = CustomerContact::create($data);

        return redirect()->route('customers.show', $contact->customer_id)->with('success', 'Contatto creato.');
    }

    public function show($id)
    {
        $contact = CustomerContact::with('customer')->findOrFail($id);
        return view('customer_contacts.show', compact('contact'));
    }

    public function edit($id)
    {
        $contact = CustomerContact::findOrFail($id);
        $customers = Customer::orderBy('company_name')->get();
        return view('customer_contacts.edit', compact('contact', 'customers'));
    }

    public function update(Request $request, $id)
    {
        $contact = CustomerContact::findOrFail($id);

        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'contact_type' => 'nullable|in:PRIMARY,SECONDARY,BILLING,TECHNICAL',
            'first_name' => 'required|string|max:50',
            'last_name' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'phone' => 'nullable|string|max:20',
            'mobile' => 'nullable|string|max:20',
            'position' => 'nullable|string|max:200',
            'is_default' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ]);

        $contact->update($data);

        $custId = $data['customer_id'] ?? $contact->customer_id;
        return redirect()->route('customers.show', $custId)->with('success', 'Contatto aggiornato.');
    }

    public function destroy($id)
    {
        $contact = CustomerContact::findOrFail($id);
        $custId = $contact->customer_id;
        $contact->delete();

        if (url()->previous()) {
            return redirect()->back()->with('success', 'Contatto eliminato.');
        }

        return redirect()->route('customers.show', $custId)->with('success', 'Contatto eliminato.');
    }
}
