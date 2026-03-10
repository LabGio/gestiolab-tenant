<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AddressController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        return redirect()->route('subjects.index');
    }

    public function create(Request $request)
    {
        $subjectId = (int) ($request->query('subject_id', $request->query('customer_id')) ?: 0);
        if ($subjectId <= 0) {
            return redirect()->route('subjects.index')->with('error', 'Seleziona prima un\'anagrafica.');
        }

        $subject = Subject::findOrFail($subjectId);
        $countries = \Illuminate\Support\Facades\DB::table('countries')->orderBy('name')->get();
        $addressTypes = Address::addressTypeLabels();
        return view('addresses.create', compact('subject', 'countries', 'addressTypes'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'address_types' => ['required', 'array', 'min:1'],
            'address_types.*' => ['required', Rule::in(Address::allowedAddressTypes())],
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

        $data['address_type'] = $data['address_types'];
        unset($data['address_types']);

        $address = Address::create($data);

        return redirect()->route('subjects.show', $address->subject_id)->with('success', 'Indirizzo creato.');
    }

    public function show($id)
    {
        $address = Address::with('subject')->findOrFail($id);
        return view('addresses.show', compact('address'));
    }

    public function edit($id)
    {
        $address = Address::with('subject')->findOrFail($id);
        $countries = \Illuminate\Support\Facades\DB::table('countries')->orderBy('name')->get();
        $addressTypes = Address::addressTypeLabels();
        return view('addresses.edit', compact('address', 'countries', 'addressTypes'));
    }

    public function update(Request $request, $id)
    {
        $address = Address::findOrFail($id);

        $data = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'address_types' => ['required', 'array', 'min:1'],
            'address_types.*' => ['required', Rule::in(Address::allowedAddressTypes())],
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

        $data['address_type'] = $data['address_types'];
        unset($data['address_types']);

        $address->update($data);

        $subjectId = $data['subject_id'] ?? $address->subject_id;
        return redirect()->route('subjects.show', $subjectId)->with('success', 'Indirizzo aggiornato.');
    }

    public function destroy($id)
    {
        $address = Address::findOrFail($id);
        $subjectId = $address->subject_id;
        $address->delete();

        if (url()->previous()) {
            return redirect()->back()->with('success', 'Indirizzo eliminato.');
        }

        return redirect()->route('subjects.show', $subjectId)->with('success', 'Indirizzo eliminato.');
    }
}
