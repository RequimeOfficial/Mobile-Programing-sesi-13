<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel transactions menyimpan data pengajuan peminjaman buku.
     */
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled', 'borrowed', 'overdue', 'returned'])->default('pending');
            $table->dateTime('request_date');
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('pickup_deadline')->nullable();
            $table->date('borrow_date')->nullable();
            $table->date('due_date')->nullable();
            $table->date('return_date')->nullable();
            $table->unsignedTinyInteger('total_items')->default(1);
            $table->decimal('total_fine', 10, 2)->default(0);
            $table->enum('fine_status', ['none', 'unpaid', 'paid'])->default('none');
            $table->text('notes')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
