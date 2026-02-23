<?php

namespace App\Http\Controllers;

use App\Models\ProcessingType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProcessingTypeController extends Controller
{
    public function index(Request $request): View
    {
        $query = ProcessingType::query();

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('is_active', true);
            }
            if ($request->status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $processingTypes = $query->orderBy('name')->paginate(20)->appends($request->query());

        return view('processing-types.index', compact('processingTypes'));
    }

    public function create(): View
    {
        return view('processing-types.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:processing_types,name',
            'code' => 'nullable|string|max:50|unique:processing_types,code',
            'is_active' => 'nullable|boolean',
            'description' => 'nullable|string',
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        ProcessingType::create($data);

        return redirect()->route('processing-types.index')->with('success', 'Lavorazione creata con successo.');
    }

    public function edit(ProcessingType $processingType): View
    {
        return view('processing-types.edit', compact('processingType'));
    }

    public function update(Request $request, ProcessingType $processingType): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:processing_types,name,' . $processingType->id,
            'code' => 'nullable|string|max:50|unique:processing_types,code,' . $processingType->id,
            'is_active' => 'nullable|boolean',
            'description' => 'nullable|string',
        ]);

        $data['is_active'] = $request->boolean('is_active');

        $processingType->update($data);

        return redirect()->route('processing-types.index')->with('success', 'Lavorazione aggiornata con successo.');
    }

    public function destroy(ProcessingType $processingType): RedirectResponse
    {
        $processingType->delete();

        return redirect()->route('processing-types.index')->with('success', 'Lavorazione eliminata con successo.');
    }
}
