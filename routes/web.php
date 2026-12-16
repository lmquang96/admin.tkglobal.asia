<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Dashboard;
use App\Http\Controllers\Campaign;
use App\Http\Controllers\Report;
use App\Http\Controllers\Authenticate;
use App\Http\Controllers\PaymentRequest;
use App\Http\Controllers\Category;
use App\Http\Controllers\ScanTransaction;
use App\Http\Controllers\User;
use App\Http\Controllers\Utilities;
use App\Http\Controllers\Integration;
use App\Http\Controllers\CommissionRate;
use App\Http\Controllers\Upload;

Route::get('/login', [Authenticate::class, 'login'])->name('login');
Route::post('/authenticate', [Authenticate::class, 'authenticate'])->name('authenticate');
Route::post('/logout', [Authenticate::class, 'logout'])->name('logout');

Route::prefix('uploadOrder')->group(function () {
  // Route::post('/upload', [Upload::class, 'upload']);
  
  // Route::post('/update', [Upload::class, 'update']);
});

Route::post('/upload-order', [Upload::class, 'upload']);

Route::middleware(['auth', 'verified'])->group(function () {
  Route::get('/', [Dashboard::class, 'index'])->name('dashboard');
  Route::get('/data-chart', [Dashboard::class, 'getDataChart'])->name('get-data-chart');

  Route::prefix('campaigns')->group(function (){
    Route::get('/', [Campaign::class, 'index'])->name('campaigns');
    Route::get('/create', [Campaign::class, 'create'])->name('campaign-create');
    Route::post('/store', [Campaign::class, 'store'])->name('campaign-store');
    Route::get('/{id}', [Campaign::class, 'edit'])->name('campaign-edit');
    Route::put('/{id}', [Campaign::class, 'update'])->name('campaign-update');
  });

  Route::prefix('categories')->group(function (){
    Route::get('/', [Category::class, 'index'])->name('categories');
    Route::get('/create', [Category::class, 'create'])->name('category-create');
    Route::post('/store', [Category::class, 'store'])->name('category-store');
  });

  Route::prefix('reports')->group(function (){
    Route::get('/performance', [Report::class, 'performance'])->name('report-performance');
    Route::get('/order', [Report::class, 'order'])->name('report-order');
    Route::get('/order-export', [Report::class, 'exportReportOrder'])->name('report-order-export');
    Route::get('/performance-export', [Report::class, 'exportReportPerformance'])->name('report-performance-export');
  });

  Route::prefix('payment')->group(function (){
    Route::get('/request', [PaymentRequest::class, 'index'])->name('payment-request');
    Route::post('/add-request', [PaymentRequest::class, 'addRequest'])->name('payment-add-request');
    Route::put('/update-status', [PaymentRequest::class, 'changeStatus'])->name('payment-update-status');
    Route::get('/advance-history', [PaymentRequest::class, 'advancePaymentHistory'])->name('payment-advance-history');
    Route::post('/advance-save', [PaymentRequest::class, 'advancePayment'])->name('payment-advance-save');
    Route::delete('/advance-delete/{id}', [PaymentRequest::class, 'deleteAdvancePayment'])->name('payment-advance-delete');
  });

  Route::prefix('scan-transaction')->group(function (){
    Route::get('/', [ScanTransaction::class, 'index'])->name('scan-transaction');
    Route::post('/scan', [ScanTransaction::class, 'scan'])->name('scan-transaction-scan');
  });

  Route::prefix('users')->group(function (){
    Route::get('/', [User::class, 'index'])->name('users');
    Route::get('/detail', [User::class, 'detail'])->name('user-detail');
    Route::post('/update-profile', [User::class, 'updateProfile'])->name('user-detail-update-profile');
    Route::post('/update-bank', [User::class, 'updateBank'])->name('user-detail-update-bank');
    Route::get('/payable', [User::class, 'payable'])->name('user-payable');
    Route::put('/update-id-image', [User::class, 'updateIdImage'])->name('user-update-id-image');
  });

  Route::prefix('utilities/')->group(function (){
    Route::get('/', [Utilities::class, 'view'])->name('utilities-view');
    Route::post('/shopee-upload', [Utilities::class, 'shopeeUpload'])->name('utilities-shopee-upload');
  });

  Route::prefix('integration/')->group(function (){
    Route::get('/campaign', [Integration::class, 'index'])->name('integration-campaign');
    Route::post('/campaign-save', [Integration::class, 'create'])->name('integration-campaign-save');
  });

  Route::prefix('commission-rate/')->group(function (){
    Route::get('/', [CommissionRate::class, 'index'])->name('commission-rate');
    Route::post('/', [CommissionRate::class, 'create'])->name('commission-rate-create');
  });
});
