<?php

namespace App\Http\Controllers;

use App\Models\ProductCategory;
use Illuminate\Http\Request;

class ProductCategoryController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $categories = ProductCategory::with('parent')->orderBy('name')->get();
        return view('product_categories.index', compact('categories'));
    }

    public function create()
    {
        $parents = $this->categoryTreeOptions();
        return view('product_categories.create', compact('parents'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:product_categories,name',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:product_categories,id',
        ]);

        ProductCategory::create($data);

        return redirect()->route('product-categories.index')->with('success', 'Categoria creata con successo.');
    }

    public function edit($id)
    {
        $category = ProductCategory::findOrFail($id);
        $parents = $this->categoryTreeOptions($id);
        return view('product_categories.edit', compact('category', 'parents'));
    }

    private function categoryTreeOptions(?int $excludeId = null): array
    {
        $query = ProductCategory::select('id', 'name', 'parent_id')->orderBy('name');

        if (!is_null($excludeId)) {
            $query->where('id', '!=', $excludeId);
        }

        $all = $query->get();
        $byParent = $all->groupBy('parent_id');
        $options = [];

        $appendChildren = function ($parentId, string $prefix = '') use (&$appendChildren, $byParent, &$options): void {
            foreach ($byParent->get($parentId, collect()) as $category) {
                $options[$category->id] = $prefix . $category->name;
                $appendChildren($category->id, $prefix . '>> ');
            }
        };

        $appendChildren(null);
        $appendChildren(0);

        return $options;
    }

    public function update(Request $request, $id)
    {
        $category = ProductCategory::findOrFail($id);

        $data = $request->validate([
            'name' => "required|string|max:255|unique:product_categories,name,{$id}",
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:product_categories,id',
        ]);

        $category->update($data);

        return redirect()->route('product-categories.index')->with('success', 'Categoria aggiornata con successo.');
    }

    public function destroy($id)
    {
        $category = ProductCategory::findOrFail($id);
        $category->delete();

        return redirect()->route('product-categories.index')->with('success', 'Categoria eliminata.');
    }
}
