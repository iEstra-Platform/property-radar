<?php

use App\Modules\Administration\Presentation\CatalogAdminController as AdminController;
use App\Modules\Administration\Presentation\CatalogBulkController;
use App\Modules\Catalog\Presentation\HomeLocationsController;
use App\Modules\Catalog\Presentation\LookupController;
use App\Modules\Catalog\Presentation\MediaController;
use App\Modules\Geography\Presentation\ResolveHomeCity;
use App\Modules\Marketplace\Presentation\PublicMarketplaceController;
use App\Modules\PropertyRadar\Presentation\DiscoveryController as PublicController;
use App\Support\Http\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::get('catalog/lookups/{resource}', LookupController::class)->whereIn('resource', ['types', 'sources', 'features', 'locations']);
Route::get('catalog/settings', fn () => ApiResponse::success(['map' => config('catalog.map')]));
Route::get('catalog/home-locations', HomeLocationsController::class);
Route::post('catalog/resolve-home-city', ResolveHomeCity::class)->middleware('throttle:60,1');
Route::prefix('properties')->group(function () {
    Route::get('/', [PublicController::class, 'index']);
    Route::get('map', [PublicController::class, 'map']);
    Route::get('comparison', [PublicController::class, 'comparison']);
    Route::get('media/{id}/{size}', [MediaController::class, 'image'])->whereUlid('id');
    Route::get('listings/{id}/price-history', [PublicController::class, 'history'])->whereUlid('id');
    Route::middleware(['auth:sanctum', 'identity.session', 'verified'])->group(function () {
        Route::post('listings/{id}/inquiries', [PublicMarketplaceController::class, 'inquire'])->whereUlid('id')->middleware('throttle:security');
        Route::get('saved', [PublicController::class, 'saved']);
        Route::post('{id}/save', [PublicController::class, 'save'])->whereUlid('id')->middleware('throttle:security');
        Route::delete('{id}/save', [PublicController::class, 'unsave'])->whereUlid('id')->middleware('throttle:security');
        Route::post('listings/{id}/report', [PublicController::class, 'report'])->whereUlid('id')->middleware('throttle:security');
    });
    Route::get('{slug}/media', [PublicController::class, 'media']);
    Route::get('{slug}/offers', [PublicController::class, 'offers']);
    Route::get('{slug}', [PublicController::class, 'show']);
});
Route::prefix('admin/catalog')->middleware(['auth:sanctum', 'identity.session', 'verified', 'administrator', 'permission:catalog.read'])->group(function () {
    Route::get('lookups/{resource}', LookupController::class);
    Route::get('batches/{id}', [CatalogBulkController::class, 'show']);
    Route::post('batches', [CatalogBulkController::class, 'store'])->middleware(['permission:catalog.bulk', 'permission:catalog.manage', 'recent-auth']);
    Route::post('listings/{id}/transition', [AdminController::class, 'transition'])->middleware(['permission:catalog.manage', 'recent-auth']);
    Route::post('listings/{id}/verify', [AdminController::class, 'verify'])->middleware(['permission:catalog.verify', 'recent-auth']);
    Route::post('reports/{id}/review', [AdminController::class, 'review'])->middleware(['permission:catalog.verify', 'recent-auth']);
    Route::post('properties/{id}/media', [MediaController::class, 'upload'])->middleware(['permission:catalog.manage', 'recent-auth']);
    Route::delete('media/{id}', [MediaController::class, 'remove'])->middleware(['permission:catalog.manage', 'recent-auth']);
    Route::get('media/{id}/{size}', [MediaController::class, 'image']);
    Route::get('{resource}', [AdminController::class, 'index'])->whereIn('resource', ['properties', 'listings', 'foreclosures', 'auctions', 'property-types', 'locations', 'listing-verification', 'reported-listings', 'listing-history', 'sources', 'features']);
    Route::get('{resource}/{id}', [AdminController::class, 'show'])->whereUlid('id');
    // Owning actions independently authorize catalog.manage or catalog.taxonomy for the whitelisted resource.
    $writable = ['properties', 'listings', 'foreclosures', 'property-types', 'sources', 'features', 'locations'];
    Route::post('{resource}', [AdminController::class, 'save'])->whereIn('resource', $writable)->middleware('recent-auth');
    Route::put('{resource}/{id}', [AdminController::class, 'save'])->whereIn('resource', $writable)->whereUlid('id')->middleware('recent-auth');
    Route::delete('{resource}/{id}', [AdminController::class, 'remove'])->whereIn('resource', ['properties', 'locations'])->whereUlid('id')->middleware('recent-auth');
});
