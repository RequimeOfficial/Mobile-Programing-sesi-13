<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Pelanggaran aturan bisnis (kuota penuh, stok habis, status tidak sesuai, dll).
 * Otomatis dibalas JSON 422 dengan pesan yang bisa langsung ditampilkan di aplikasi.
 */
class BusinessException extends Exception
{
    public function __construct(string $message, private readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $this->getMessage()], $this->status);
    }
}
