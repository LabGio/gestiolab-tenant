<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Subject;
use Illuminate\Http\Request;

class ContactController extends Controller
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
        return view('contacts.create', compact('subject'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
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

        $contact = Contact::create($data);

        return redirect()->route('subjects.show', $contact->subject_id)->with('success', 'Contatto creato.');
    }

    public function show($id)
    {
        $contact = Contact::with('subject')->findOrFail($id);
        return view('contacts.show', compact('contact'));
    }

    public function edit($id)
    {
        $contact = Contact::with('subject')->findOrFail($id);
        return view('contacts.edit', compact('contact'));
    }

    public function update(Request $request, $id)
    {
        $contact = Contact::findOrFail($id);

        $data = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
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

        $subjectId = $data['subject_id'] ?? $contact->subject_id;
        return redirect()->route('subjects.show', $subjectId)->with('success', 'Contatto aggiornato.');
    }

    public function destroy($id)
    {
        $contact = Contact::findOrFail($id);
        $subjectId = $contact->subject_id;
        $contact->delete();

        if (url()->previous()) {
            return redirect()->back()->with('success', 'Contatto eliminato.');
        }

        return redirect()->route('subjects.show', $subjectId)->with('success', 'Contatto eliminato.');
    }
}
