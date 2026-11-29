<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    /** GET /api/categories?search= */
    public function index(Request $request): JsonResponse
    {
        $categories = Category::withCount('items')
            ->when($request->query('search'), fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
            ->orderBy('name')->get();

        return $this->success(CategoryResource::collection($categories)->resolve(), 'Daftar kategori berhasil dimuat.');
    }

    /** GET /api/categories/{category} */
    public function show(Category $category): JsonResponse
    {
        return $this->success(new CategoryResource($category->loadCount('items')));
    }

    /** POST /api/categories (admin) */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:categories,name'],
            'description' => ['nullable', 'string'],
            'icon' => ['nullable', 'string', 'max:255'],
        ]);
        $data['slug'] = $this->uniqueSlug($data['name']);

        $category = Category::create($data);

        return $this->success(new CategoryResource($category->loadCount('items')), 'Kategori berhasil ditambahkan.', 201);
    }

    /** PUT /api/categories/{category} (admin) */
    public function update(Request $request, Category $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category->id)],
            'description' => ['sometimes', 'nullable', 'string'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
        if (isset($data['name']) && $data['name'] !== $category->name) {
            $data['slug'] = $this->uniqueSlug($data['name'], $category->id);
        }

        $category->update($data);

        return $this->success(new CategoryResource($category->loadCount('items')), 'Kategori berhasil diperbarui.');
    }

    /** DELETE /api/categories/{category} (admin) — ditolak bila masih punya buku. */
    public function destroy(Category $category): JsonResponse
    {
        if ($category->items()->withTrashed()->exists()) {
            return $this->error('Kategori tidak dapat dihapus karena masih memiliki data buku.', 409);
        }
        $category->delete();

        return $this->success(null, 'Kategori berhasil dihapus.');
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 2;
        while (Category::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
