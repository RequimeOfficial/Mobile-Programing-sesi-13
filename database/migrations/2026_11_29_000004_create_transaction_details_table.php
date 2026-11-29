<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rincian buku yang dipinjam pada setiap transaksi.
     */
    public function up(): void
    {
        Schema::create('transaction_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->unsignedTinyInteger('quantity')->default(1);
            $table->dateTime('returned_at')->nullable();
            $table->enum('return_condition', ['baik', 'rusak', 'hilang'])->nullable();
            $table->unsignedInteger('late_days')->default(0);
            $table->decimal('late_fine', 10, 2)->default(0);
            $table->decimal('damage_fine', 10, 2)->default(0);
            $table->decimal('subtotal_fine', 10, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_details');
    }
};
