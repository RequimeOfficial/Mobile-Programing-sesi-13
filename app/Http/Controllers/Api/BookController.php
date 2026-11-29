<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookResource;
use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Katalog & CRUD buku (tabel items).
 */
class BookController extends Controller
{
    /**
     * GET /api/books
     * Query: search, category_id, available (1/0), year, sort (latest|title|popular), per_page
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'category_id' => ['nullable', 'integer'],
            'available' => ['nullable', 'boolean'],
            'year' => ['nullable', 'integer'],
            'sort' => ['nullable', 'in:latest,title,popular'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Item::with('category')
            ->search($request->query('search'))
            ->when(! $request->user()->isAdmin(), fn ($q) => $q->where('is_active', true))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('year'), fn ($q) => $q->where('publish_year', $request->integer('year')))
            ->when($request->has('available'), fn ($q) => $request->boolean('available')
                ? $q->where('available_stock', '>', 0)
                : $q->where('available_stock', 0));

        match ($request->query('sort', 'latest')) {
            'title' => $query->orderBy('title'),
            'popular' => $query->withCount('transactionDetails')->orderByDesc('transaction_details_count'),
            default => $query->latest(),
        };

        $books = $query->paginate($request->integer('per_page', 15))->withQueryString();

        return $this->paginated(BookResource::collection($books), $books, 'Daftar buku berhasil dimuat.');
    }

    /** GET /api/books/{book} */
    public function show(Request $request, Item $book): JsonResponse
    {
        if (! $book->is_active && ! $request->user()->isAdmin()) {
            return $this->error('Data tidak ditemukan.', 404);
        }

        return $this->success(new BookResource($book->load('category')), 'Detail buku berhasil dimuat.');
    }

    /** POST /api/books (admin, multipart bila menyertakan field cover) */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());

        $data['code'] = Item::generateCode();
        $data['available_stock'] = $data['stock'];
        unset($data['cover']);
        if ($request->hasFile('cover')) {
            $data['cover_image'] = $request->file('cover')->store('covers', 'public');
        }

        $book = Item::create($data);

        return $this->success(new BookResource($book->load('category')), 'Buku berhasil ditambahkan.', 201);
    }

    /** PUT /api/books/{book} (admin). Untuk upload sampul sekaligus, kirim POST + _method=PUT. */
    public function update(Request $request, Item $book): JsonResponse
    {
        $data = $request->validate($this->rules(true));

        if (array_key_exists('stock', $data)) {
            $onLoan = $book->stock - $book->available_stock;
            if ($data['stock'] < $onLoan) {
                return $this->error("Stok tidak boleh kurang dari {$onLoan} karena buku sedang dipinjam/dipesan.", 422);
            }
            $data['available_stock'] = $data['stock'] - $onLoan;
        }
        unset($data['cover']);
        if ($request->hasFile('cover')) {
            $data['cover_image'] = $this->replaceCover($book, $request);
        }

        $book->update($data);

        return $this->success(new BookResource($book->fresh('category')), 'Buku berhasil diperbarui.');
    }

    /** POST /api/books/{book}/cover (admin, multipart field: cover) */
    public function uploadCover(Request $request, Item $book): JsonResponse
    {
        $request->validate(['cover' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        $book->update(['cover_image' => $this->replaceCover($book, $request)]);

        return $this->success(new BookResource($book->fresh('category')), 'Gambar sampul berhasil diunggah.');
    }

    /** DELETE /api/books/{book} (admin) — soft delete, ditolak bila sedang dipinjam. */
    public function destroy(Item $book): JsonResponse
    {
        if ($book->isBorrowed()) {
            return $this->error('Buku tidak dapat dihapus karena sedang dipinjam atau diajukan anggota.', 409);
        }
        $book->delete();

        return $this->success(null, 'Buku berhasil dihapus.');
    }

    private function rules(bool $updating = false): array
    {
        $req = $updating ? ['sometimes', 'required'] : ['required'];
        $opt = $updating ? ['sometimes', 'nullable'] : ['nullable'];

        return [
            'category_id' => [...$req, 'integer', 'exists:categories,id'],
            'title' => [...$req, 'string', 'max:200'],
            'author' => [...$req, 'string', 'max:150'],
            'isbn' => [...$opt, 'string', 'max:20'],
            'publisher' => [...$opt, 'string', 'max:150'],
            'publish_year' => [...$opt, 'integer', 'min:1900', 'max:'.now()->year],
            'pages' => [...$opt, 'integer', 'min:1', 'max:65000'],
            'description' => [...$opt, 'string'],
            'stock' => [...$req, 'integer', 'min:0', 'max:9999'],
            'shelf_location' => [...$opt, 'string', 'max:50'],
            'is_active' => [...($updating ? ['sometimes'] : ['nullable']), 'boolean'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    private function replaceCover(Item $book, Request $request): string
    {
        if ($book->cover_image) {
            Storage::disk('public')->delete($book->cover_image);
        }

        return $request->file('cover')->store('covers', 'public');
    }
}
