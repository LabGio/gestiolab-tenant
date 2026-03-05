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
        $parents = ProductCategory::orderBy('name')->pluck('name', 'id');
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
        $parents = ProductCategory::where('id', '!=', $id)->orderBy('name')->pluck('name', 'id');
        return view('product_categories.edit', compact('category', 'parents'));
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
