<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\Customer;
use Illuminate\Http\Request;

class AddressController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $addresses = Address::with('customer')->paginate(15);
        return view('addresses.index', compact('addresses'));
    }

    public function create()
    {
        $customers = Customer::orderBy('company_name')->get();
        $countries = \Illuminate\Support\Facades\DB::table('countries')->orderBy('name')->get();
        return view('addresses.create', compact('customers', 'countries'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'address_type' => 'required|in:BILLING,SHIPPING,LEGAL,OPERATIVE',
            'recipient_name' => 'nullable|string|max:120',
            'street' => 'required|string|max:100',
            'street_number' => 'nullable|string|max:10',
            'additional_info' => 'nullable|string|max:100',
            'zip_code' => 'required|string|max:10',
            'city' => 'required|string|max:100',
            'province' => 'required|string|size:2',
            'country_code' => 'nullable|string|size:2',
            'is_default' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ]);

        $address = Address::create($data);

        return redirect()->route('customers.show', $address->customer_id)->with('success', 'Indirizzo creato.');
    }

    public function show($id)
    {
        $address = Address::with('customer')->findOrFail($id);
        return view('addresses.show', compact('address'));
    }

    public function edit($id)
    {
        $address = Address::findOrFail($id);
        $customers = Customer::orderBy('company_name')->get();
        $countries = \Illuminate\Support\Facades\DB::table('countries')->orderBy('name')->get();
        return view('addresses.edit', compact('address', 'customers', 'countries'));
    }

    public function update(Request $request, $id)
    {
        $address = Address::findOrFail($id);

        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'address_type' => 'required|in:BILLING,SHIPPING,LEGAL,OPERATIVE',
            'recipient_name' => 'nullable|string|max:120',
            'street' => 'required|string|max:100',
            'street_number' => 'nullable|string|max:10',
            'additional_info' => 'nullable|string|max:100',
            'zip_code' => 'required|string|max:10',
            'city' => 'required|string|max:100',
            'province' => 'required|string|size:2',
            'country_code' => 'nullable|string|size:2',
            'is_default' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ]);

        $address->update($data);

        $custId = $data['customer_id'] ?? $address->customer_id;
        return redirect()->route('customers.show', $custId)->with('success', 'Indirizzo aggiornato.');
    }

    public function destroy($id)
    {
        $address = Address::findOrFail($id);
        $custId = $address->customer_id;
        $address->delete();

        if (url()->previous()) {
            return redirect()->back()->with('success', 'Indirizzo eliminato.');
        }

        return redirect()->route('customers.show', $custId)->with('success', 'Indirizzo eliminato.');
    }
}
