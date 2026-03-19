<?php

namespace App\Http\Controllers;

use App\Models\DdtFreightType;
use App\Models\DdtGoodsAppearance;
use App\Models\DdtReason;
use App\Models\DdtTransportationMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DdtOptionController extends Controller
{
    public function index(): View
    {
        $sections = [
            [
                'type' => 'goods-appearances',
                'title' => 'Aspetto beni',
                'items' => DdtGoodsAppearance::query()->orderBy('sort_order')->orderBy('name')->get(),
            ],
            [
                'type' => 'transportation-methods',
                'title' => 'Mezzo di trasporto',
                'items' => DdtTransportationMethod::query()->orderBy('sort_order')->orderBy('name')->get(),
            ],
            [
                'type' => 'freight-types',
                'title' => 'Porto',
                'items' => DdtFreightType::query()->orderBy('sort_order')->orderBy('name')->get(),
            ],
            [
                'type' => 'reasons',
                'title' => 'Causale',
                'items' => DdtReason::query()->orderBy('sort_order')->orderBy('name')->get(),
            ],
        ];

        return view('ddt-options.index', compact('sections'));
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        [$modelClass, $table] = $this->resolveType($type);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique($table, 'name')],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $isDefault = $request->boolean('is_default');
        $isActive = $isDefault ? true : $request->boolean('is_active', true);

        $item = $modelClass::create([
            'name' => trim((string) $data['name']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $isActive,
            'is_default' => $isDefault,
        ]);

        $this->syncDefaultOption($item, $isDefault);

        return redirect()->route('ddt-options.index')->with('success', 'Opzione DDT creata con successo.');
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        [$modelClass, $table] = $this->resolveType($type);

        $item = $modelClass::query()->findOrFail($id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique($table, 'name')->ignore($item->id)],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $isDefault = $request->boolean('is_default');
        $isActive = $isDefault ? true : $request->boolean('is_active');

        $item->update([
            'name' => trim((string) $data['name']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $isActive,
            'is_default' => $isDefault,
        ]);

        $this->syncDefaultOption($item, $isDefault);

        return redirect()->route('ddt-options.index')->with('success', 'Opzione DDT aggiornata con successo.');
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        [$modelClass] = $this->resolveType($type);

        $item = $modelClass::query()->findOrFail($id);
        $item->delete();

        return redirect()->route('ddt-options.index')->with('success', 'Opzione DDT eliminata con successo.');
    }

    private function resolveType(string $type): array
    {
        return match ($type) {
            'goods-appearances' => [DdtGoodsAppearance::class, 'ddt_goods_appearances'],
            'transportation-methods' => [DdtTransportationMethod::class, 'ddt_transportation_methods'],
            'freight-types' => [DdtFreightType::class, 'ddt_freight_types'],
            'reasons' => [DdtReason::class, 'ddt_reasons'],
            default => abort(404),
        };
    }

    private function syncDefaultOption(object $item, bool $isDefault): void
    {
        if (! $isDefault) {
            return;
        }

        $item::query()
            ->whereKeyNot($item->id)
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }
}
