<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CommerceController;
use App\Http\Controllers\CmsController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PageBuilderController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\PluginController;
use App\Http\Controllers\AiBuilderController;
use App\Http\Controllers\TenantController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::middleware('tenant.session')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::middleware('tenant.session')->prefix('tenant')->group(function (): void {
    Route::get('/', [TenantController::class, 'show'])->middleware('permission:tenant,read');
    Route::patch('/', [TenantController::class, 'update'])->middleware('permission:tenant,update');
    Route::get('/members', [TenantController::class, 'members'])->middleware('permission:membership,read');
    Route::post('/members', [TenantController::class, 'addMember'])->middleware('permission:membership,add');
    Route::get('/roles', [TenantController::class, 'roles'])->middleware('permission:role,read');
    Route::put('/members/{membershipId}/role', [TenantController::class, 'assignRole'])
        ->whereUuid('membershipId')
        ->middleware('permission:membership,role.update');
});

Route::middleware('tenant.session')->prefix('builder')->group(function (): void {
    Route::get('/widgets', [PageBuilderController::class, 'widgets'])->middleware('permission:builder,read');
    Route::get('/pages', [PageBuilderController::class, 'pages'])->middleware('permission:builder,read');
    Route::post('/pages', [PageBuilderController::class, 'createPage'])->middleware('permission:builder,update');
    Route::get('/pages/{pageId}', [PageBuilderController::class, 'showPage'])
        ->whereUuid('pageId')
        ->middleware('permission:builder,read');
    Route::put('/pages/{pageId}', [PageBuilderController::class, 'updatePage'])
        ->whereUuid('pageId')
        ->middleware('permission:builder,update');
    Route::post('/pages/{pageId}/publish', [PageBuilderController::class, 'publishPage'])
        ->whereUuid('pageId')
        ->middleware('permission:builder,publish');
    Route::get('/pages/{pageId}/revisions', [PageBuilderController::class, 'revisions'])
        ->whereUuid('pageId')
        ->middleware('permission:builder,read');
    Route::post('/pages/{pageId}/revisions/{revisionId}/restore', [PageBuilderController::class, 'restoreRevision'])
        ->whereUuid('pageId')
        ->whereUuid('revisionId')
        ->middleware('permission:builder,update');
    Route::get('/theme', [PageBuilderController::class, 'theme'])->middleware('permission:theme,read');
    Route::put('/theme', [PageBuilderController::class, 'updateTheme'])->middleware('permission:theme,update');
    Route::get('/regions', [PageBuilderController::class, 'regions'])->middleware('permission:builder,read');
    Route::post('/regions', [PageBuilderController::class, 'upsertRegion'])->middleware('permission:builder,update');
    Route::put('/regions/{regionId}', [PageBuilderController::class, 'updateRegion'])
        ->whereUuid('regionId')
        ->middleware('permission:builder,update');
    Route::post('/regions/{regionId}/publish', [PageBuilderController::class, 'publishRegion'])
        ->whereUuid('regionId')
        ->middleware('permission:builder,publish');
});

Route::middleware('tenant.context')->prefix('store')->group(function (): void {
    Route::get('/products', [CommerceController::class, 'publicProducts']);
    Route::get('/cart', [CommerceController::class, 'cart']);
    Route::post('/cart/items', [CommerceController::class, 'addCartItem']);
    Route::patch('/cart/items/{itemId}', [CommerceController::class, 'updateCartItem'])
        ->whereUuid('itemId');
    Route::post('/checkout', [CommerceController::class, 'checkout'])
        ->middleware('throttle:10,1');
});

Route::post('/commerce/webhooks/{provider}', [CommerceController::class, 'paymentWebhook'])
    ->whereIn('provider', ['stripe', 'paypal', 'local', 'cod'])
    ->middleware('throttle:60,1');

Route::middleware('tenant.session')->prefix('commerce')->group(function (): void {
    Route::get('/products', [CommerceController::class, 'products'])->middleware('permission:commerce.product,read');
    Route::post('/products', [CommerceController::class, 'createProduct'])->middleware('permission:commerce.product,update');
    Route::patch('/products/{productId}', [CommerceController::class, 'updateProduct'])
        ->whereUuid('productId')
        ->middleware('permission:commerce.product,update');
    Route::post('/products/{productId}/variants', [CommerceController::class, 'createVariant'])
        ->whereUuid('productId')
        ->middleware('permission:commerce.product,update');
    Route::post('/inventory/adjust', [CommerceController::class, 'adjustInventory'])
        ->middleware('permission:commerce.inventory,update');
    Route::get('/inventory/locations', [CommerceController::class, 'inventoryLocations'])
        ->middleware('permission:commerce.inventory,read');
    Route::post('/inventory/locations', [CommerceController::class, 'createInventoryLocation'])
        ->middleware('permission:commerce.inventory,update');
    Route::get('/discount-codes', [CommerceController::class, 'discountCodes'])
        ->middleware('permission:commerce.discount,read');
    Route::post('/discount-codes', [CommerceController::class, 'createDiscountCode'])
        ->middleware('permission:commerce.discount,update');
    Route::get('/orders', [CommerceController::class, 'orders'])->middleware('permission:commerce.order,read');
    Route::get('/orders/{orderId}', [CommerceController::class, 'showOrder'])
        ->whereUuid('orderId')
        ->middleware('permission:commerce.order,read');
    Route::patch('/orders/{orderId}', [CommerceController::class, 'updateOrder'])
        ->whereUuid('orderId')
        ->middleware('permission:commerce.order,update');
    Route::post('/orders/{orderId}/refunds', [CommerceController::class, 'createRefund'])
        ->whereUuid('orderId')
        ->middleware('permission:commerce.refund,create');
    Route::post('/orders/{orderId}/shipments', [CommerceController::class, 'createShipment'])
        ->whereUuid('orderId')
        ->middleware('permission:commerce.order,update');
    Route::get('/orders/{orderId}/invoice', [CommerceController::class, 'invoice'])
        ->whereUuid('orderId')
        ->middleware('permission:commerce.order,read');
});

Route::middleware('tenant.session')->prefix('cms')->group(function (): void {
    Route::get('/content-types', [CmsController::class, 'contentTypes'])->middleware('permission:cms.type,read');
    Route::post('/content-types', [CmsController::class, 'createContentType'])->middleware('permission:cms.type,update');
    Route::get('/content-types/{typeId}', [CmsController::class, 'showContentType'])
        ->whereUuid('typeId')
        ->middleware('permission:cms.type,read');
    Route::patch('/content-types/{typeId}', [CmsController::class, 'updateContentType'])
        ->whereUuid('typeId')
        ->middleware('permission:cms.type,update');
    Route::get('/entries', [CmsController::class, 'entries'])->middleware('permission:cms.entry,read');
    Route::post('/entries', [CmsController::class, 'createEntry'])->middleware('permission:cms.entry,update');
    Route::get('/entries/{entryId}', [CmsController::class, 'showEntry'])
        ->whereUuid('entryId')
        ->middleware('permission:cms.entry,read');
    Route::patch('/entries/{entryId}', [CmsController::class, 'updateEntry'])
        ->whereUuid('entryId')
        ->middleware('permission:cms.entry,update');
    Route::post('/entries/{entryId}/publish', [CmsController::class, 'publishEntry'])
        ->whereUuid('entryId')
        ->middleware('permission:cms.entry,publish');
    Route::post('/entries/{entryId}/schedule', [CmsController::class, 'scheduleEntry'])
        ->whereUuid('entryId')
        ->middleware('permission:cms.entry,publish');
    Route::post('/entries/{entryId}/archive', [CmsController::class, 'archiveEntry'])
        ->whereUuid('entryId')
        ->middleware('permission:cms.entry,update');
    Route::delete('/entries/{entryId}', [CmsController::class, 'deleteEntry'])
        ->whereUuid('entryId')
        ->middleware('permission:cms.entry,update');
    Route::get('/entries/{entryId}/revisions', [CmsController::class, 'revisions'])
        ->whereUuid('entryId')
        ->middleware('permission:cms.entry,read');
    Route::post('/entries/{entryId}/revisions/{revisionId}/restore', [CmsController::class, 'restoreRevision'])
        ->whereUuid('entryId')
        ->whereUuid('revisionId')
        ->middleware('permission:cms.entry,update');
    Route::get('/blocks', [CmsController::class, 'blocks'])->middleware('permission:cms.block,read');
    Route::post('/blocks', [CmsController::class, 'createBlock'])->middleware('permission:cms.block,update');
    Route::patch('/blocks/{blockId}', [CmsController::class, 'updateBlock'])
        ->whereUuid('blockId')
        ->middleware('permission:cms.block,update');
    Route::delete('/blocks/{blockId}', [CmsController::class, 'deleteBlock'])
        ->whereUuid('blockId')
        ->middleware('permission:cms.block,update');
});

Route::middleware('tenant.session')->prefix('media')->group(function (): void {
    Route::get('/', [MediaController::class, 'index'])->middleware('permission:media.asset,read');
    Route::post('/', [MediaController::class, 'upload'])->middleware('permission:media.asset,update');
    Route::patch('/{assetId}', [MediaController::class, 'update'])
        ->whereUuid('assetId')
        ->middleware('permission:media.asset,update');
    Route::delete('/{assetId}', [MediaController::class, 'destroy'])
        ->whereUuid('assetId')
        ->middleware('permission:media.asset,delete');
    Route::get('/files/{assetId}', [MediaController::class, 'file'])
        ->whereUuid('assetId')
        ->middleware('permission:media.asset,read');
});

Route::middleware('tenant.context')->get('/media/derivatives/{tenantId}/{assetId}/{type}', [MediaController::class, 'derivative'])
    ->whereUuid('tenantId')
    ->whereUuid('assetId')
    ->whereIn('type', ['thumbnail', 'small', 'medium', 'large', 'webp', 'avif']);

Route::middleware('tenant.context')->prefix('seo')->group(function (): void {
    Route::get('/sitemap.xml', [SeoController::class, 'sitemap']);
    Route::get('/robots.txt', [SeoController::class, 'robots']);
    Route::get('/llms.txt', [SeoController::class, 'llmsTxt']);
    Route::get('/metadata/{entityType}/{entityId}', [SeoController::class, 'publicMetadata'])
        ->whereUuid('entityId');
    Route::get('/redirect', [SeoController::class, 'resolveRedirect']);
});

Route::middleware('tenant.session')->prefix('seo')->group(function (): void {
    Route::get('/overview', [SeoController::class, 'overview'])->middleware('permission:seo.audit,read');
    Route::get('/metadata', [SeoController::class, 'listMetadata'])->middleware('permission:seo.metadata,read');
    Route::put('/metadata', [SeoController::class, 'metadata'])->middleware('permission:seo.metadata,update');
    Route::post('/audit', [SeoController::class, 'audit'])->middleware('permission:seo.audit,run');
    Route::get('/structured-data', [SeoController::class, 'structuredData'])->middleware('permission:seo.metadata,read');
    Route::put('/structured-data', [SeoController::class, 'upsertStructuredData'])->middleware('permission:seo.metadata,update');
    Route::get('/redirects', [SeoController::class, 'redirects'])->middleware('permission:seo.redirect,read');
    Route::post('/redirects', [SeoController::class, 'upsertRedirect'])->middleware('permission:seo.redirect,update');
    Route::delete('/redirects/{redirectId}', [SeoController::class, 'deleteRedirect'])
        ->whereUuid('redirectId')
        ->middleware('permission:seo.redirect,update');
    Route::get('/geo', [SeoController::class, 'geo'])->middleware('permission:geo.profile,read');
    Route::put('/geo/profiles', [SeoController::class, 'upsertGeoProfile'])->middleware('permission:geo.profile,update');
    Route::put('/geo/questions', [SeoController::class, 'upsertGeoQuestion'])->middleware('permission:geo.profile,update');
    Route::get('/llmo', [SeoController::class, 'llmo'])->middleware('permission:llmo.profile,read');
    Route::put('/llmo/profiles', [SeoController::class, 'upsertLlmoProfile'])->middleware('permission:llmo.profile,update');
    Route::post('/llmo/chunks', [SeoController::class, 'generateChunks'])->middleware('permission:llmo.profile,update');
    Route::post('/assistant', [SeoController::class, 'assistant'])->middleware('permission:aio.assistant,use');
});

Route::middleware('tenant.session')->prefix('plugins')->group(function (): void {
    Route::get('/', [PluginController::class, 'index'])->middleware('permission:plugin.manage,read');
    Route::post('/', [PluginController::class, 'install'])->middleware('permission:plugin.manage,install');
    Route::get('/{pluginId}', [PluginController::class, 'show'])
        ->whereUuid('pluginId')
        ->middleware('permission:plugin.manage,read');
    Route::patch('/{pluginId}/status', [PluginController::class, 'setStatus'])
        ->whereUuid('pluginId')
        ->middleware('permission:plugin.manage,update');
    Route::post('/{pluginId}/widgets', [PluginController::class, 'registerWidget'])
        ->whereUuid('pluginId')
        ->middleware('permission:plugin.manage,update');
    Route::post('/{pluginId}/gateways', [PluginController::class, 'registerGateway'])
        ->whereUuid('pluginId')
        ->middleware('permission:plugin.manage,update');
    Route::delete('/{pluginId}/permissions/{permissionId}', [PluginController::class, 'revokePermission'])
        ->whereUuid('pluginId')
        ->whereUuid('permissionId')
        ->middleware('permission:plugin.manage,update');
});

Route::middleware('tenant.session')->prefix('ai-builder')->group(function (): void {
    Route::get('/history', [AiBuilderController::class, 'history'])->middleware('permission:ai.builder,read');
    Route::post('/generate', [AiBuilderController::class, 'generate'])->middleware('permission:ai.builder,generate');
    Route::post('/generations/{generationId}/iterate', [AiBuilderController::class, 'iterate'])
        ->whereUuid('generationId')
        ->middleware('permission:ai.builder,generate');
    Route::post('/generations/{generationId}/apply', [AiBuilderController::class, 'apply'])
        ->whereUuid('generationId')
        ->middleware('permission:ai.builder,apply');
});
