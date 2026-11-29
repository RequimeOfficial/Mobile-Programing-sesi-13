<?php

namespace App\Providers;

use App\Models\Item;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Nama parameter route mengikuti istilah aplikasi: {book} = items, {loan} = transactions
        Route::model('book', Item::class);
        Route::model('loan', Transaction::class);

        Carbon::setLocale(config('app.locale'));
    }
}
