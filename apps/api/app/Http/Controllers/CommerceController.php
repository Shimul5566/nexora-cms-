<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CommerceController
{
    public function publicProducts(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $products = Cache::tags([$this->tenantTag($tenantId), $this->tenantTag($tenantId, 'commerce')])->remember(
            'commerce:public-products:v1',
            now()->addMinutes(5),
            function () use ($tenantId) {
                return DB::table('products')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get([
                'id', 'name', 'slug', 'description', 'product_type', 'brand',
                'attributes', 'metadata', 'created_at',
            ])
            ->map(function ($product) use ($tenantId): object {
                $product->variants = DB::table('product_variants')
                    ->where('tenant_id', $tenantId)
                    ->where('product_id', $product->id)
                    ->where('status', 'active')
                    ->get(['id', 'sku', 'barcode', 'title', 'option_values', 'weight_grams', 'requires_shipping', 'metadata'])
                    ->map(function ($variant) use ($tenantId): object {
                        $variant->prices = DB::table('product_prices')
                            ->where('tenant_id', $tenantId)
                            ->where('variant_id', $variant->id)
                            ->where('active_from', '<=', now())
                            ->where(function ($query): void {
                                $query->whereNull('active_until')->orWhere('active_until', '>', now());
                            })
                            ->orderByDesc('active_from')
                            ->get(['currency', 'amount_minor', 'compare_at_minor']);
                        return $variant;
                    });
                return $product;
            });
            }
        );

        return response()->json(['products' => $products]);
    }

    public function createProduct(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:250'],
            'slug' => ['required', 'string', 'max:250', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['nullable', 'string'],
            'product_type' => ['sometimes', 'in:physical,digital,service'],
            'brand' => ['nullable', 'string', 'max:200'],
            'attributes' => ['sometimes', 'array'],
            'metadata' => ['sometimes', 'array'],
        ]);
        $tenantId = $request->attributes->get('nexora.tenant_id');
        if (DB::table('products')->where('tenant_id', $tenantId)->where('slug', $data['slug'])->exists()) {
            return response()->json(['message' => 'A product with this slug already exists.'], 409);
        }
        $id = (string) Str::uuid();
        $now = now();
        DB::table('products')->insert(array_merge([
            'id' => $id,
            'tenant_id' => $tenantId,
            'status' => 'draft',
            'product_type' => 'physical',
            'attributes' => '{}',
            'metadata' => '{}',
            'created_by' => $request->attributes->get('nexora.user_id'),
            'created_at' => $now,
            'updated_at' => $now,
        ], $data));

        $this->flushCommerceCache($tenantId);
        return response()->json(['product' => $this->findProduct($tenantId, $id)], 201);
    }

    public function products(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $status = $request->query('status');
        $query = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at');
        if (in_array($status, ['draft', 'active', 'archived'], true)) {
            $query->where('status', $status);
        }
        $products = $query->orderByDesc('updated_at')->get([
            'id', 'name', 'slug', 'description', 'product_type', 'status',
            'brand', 'attributes', 'metadata', 'created_at', 'updated_at',
        ]);
        return response()->json(['products' => $products]);
    }

    public function updateProduct(Request $request, string $productId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:250'],
            'slug' => ['sometimes', 'required', 'string', 'max:250', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['sometimes', 'nullable', 'string'],
            'product_type' => ['sometimes', 'in:physical,digital,service'],
            'status' => ['sometimes', 'in:draft,active,archived'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:200'],
            'attributes' => ['sometimes', 'array'],
            'metadata' => ['sometimes', 'array'],
        ]);
        foreach (['attributes', 'metadata'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = json_encode($data[$field], JSON_THROW_ON_ERROR);
            }

            private function tenantTag(string $tenantId, ?string $namespace = null): string
            {
                return 'tenant:'.$tenantId.($namespace ? ':'.$namespace : '');
            }

            private function flushCommerceCache(string $tenantId): void
            {
                Cache::tags([$this->tenantTag($tenantId), $this->tenantTag($tenantId, 'commerce')])->flush();
            }
        }
        $updated = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->where('id', $productId)
            ->whereNull('deleted_at')
            ->update(array_merge($data, ['updated_at' => now()]));
        if (! $updated) {
            return response()->json(['message' => 'Product not found.'], 404);
        }
        $this->flushCommerceCache($tenantId);
        return response()->json(['product' => $this->findProduct($tenantId, $productId)]);
    }

    private function findProduct(string $tenantId, string $productId): ?object
    {
        $product = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->where('id', $productId)
            ->whereNull('deleted_at')
            ->first();
        if (! $product) {
            return null;
        }
        $product->variants = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->orderBy('created_at')
            ->get();
        return $product;
    }

    public function createVariant(Request $request, string $productId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $product = DB::table('products')->where('tenant_id', $tenantId)->where('id', $productId)->whereNull('deleted_at')->first(['id']);
        if (! $product) {
            return response()->json(['message' => 'Product not found.'], 404);
        }
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:100'],
            'barcode' => ['nullable', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:250'],
            'option_values' => ['sometimes', 'array'],
            'weight_grams' => ['nullable', 'integer', 'min:0'],
            'requires_shipping' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
            'prices' => ['sometimes', 'array'],
            'location_id' => ['sometimes', 'uuid'],
            'quantity_on_hand' => ['sometimes', 'integer', 'min:0'],
        ]);
        $sku = trim((string) $data['sku']);
        if (DB::table('product_variants')->where('tenant_id', $tenantId)->where('sku', $sku)->exists()) {
            return response()->json(['message' => 'A variant with this SKU already exists.'], 409);
        }

        $variantId = (string) Str::uuid();
        $now = now();
        DB::transaction(function () use ($tenantId, $productId, $variantId, $data, $now, $request): void {
            DB::table('product_variants')->insert([
                'id' => $variantId,
                'tenant_id' => $tenantId,
                'product_id' => $productId,
                'sku' => trim((string) $data['sku']),
                'barcode' => $data['barcode'] ?? null,
                'title' => $data['title'] ?? null,
                'option_values' => json_encode($data['option_values'] ?? [], JSON_THROW_ON_ERROR),
                'weight_grams' => $data['weight_grams'] ?? null,
                'requires_shipping' => $data['requires_shipping'] ?? true,
                'is_default' => $data['is_default'] ?? false,
                'status' => 'active',
                'metadata' => '{}',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($data['prices'] ?? [] as $price) {
                if (! isset($price['currency'], $price['amount_minor'])) continue;
                if (! preg_match('/^[A-Z]{3}$/', (string) $price['currency']) || (int) $price['amount_minor'] < 0) continue;
                DB::table('product_prices')->insert([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'variant_id' => $variantId,
                    'currency' => strtoupper((string) $price['currency']),
                    'amount_minor' => (int) $price['amount_minor'],
                    'compare_at_minor' => isset($price['compare_at_minor']) ? (int) $price['compare_at_minor'] : null,
                    'active_from' => now(),
                ]);
            }
            if (isset($data['location_id'], $data['quantity_on_hand'])) {
                $locationExists = DB::table('inventory_locations')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $data['location_id'])
                    ->exists();
                if ($locationExists) {
                    DB::table('inventory_levels')->updateOrInsert(
                        ['tenant_id' => $tenantId, 'location_id' => $data['location_id'], 'variant_id' => $variantId],
                        ['quantity_on_hand' => (int) $data['quantity_on_hand'], 'quantity_reserved' => 0, 'updated_at' => $now]
                    );
                }
            }
        });

        $this->flushCommerceCache($tenantId);
        $variant = DB::table('product_variants')->where('tenant_id', $tenantId)->where('id', $variantId)->first();
        return response()->json(['variant' => $variant], 201);
    }

    public function adjustInventory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'location_id' => ['required', 'uuid'],
            'variant_id' => ['required', 'uuid'],
            'quantity_delta' => ['required', 'integer', 'not_in:0'],
            'reason' => ['required', 'in:receipt,sale,return,adjustment,reservation,release'],
            'reference_type' => ['nullable', 'string', 'max:50'],
            'reference_id' => ['nullable', 'uuid'],
        ]);
        $tenantId = $request->attributes->get('nexora.tenant_id');

        $result = DB::transaction(function () use ($tenantId, $data, $request): array {
            $location = DB::table('inventory_locations')
                ->where('tenant_id', $tenantId)
                ->where('id', $data['location_id'])
                ->lockForUpdate()
                ->first(['id']);
            $variant = DB::table('product_variants')
                ->where('tenant_id', $tenantId)
                ->where('id', $data['variant_id'])
                ->lockForUpdate()
                ->first(['id']);
            if (! $location || ! $variant) {
                return ['ok' => false, 'message' => 'Location or variant not found.', 'status' => 404];
            }

            $level = DB::table('inventory_levels')
                ->where('tenant_id', $tenantId)
                ->where('location_id', $data['location_id'])
                ->where('variant_id', $data['variant_id'])
                ->lockForUpdate()
                ->first();
            $onHand = $level ? (int) $level->quantity_on_hand : 0;
            $reserved = $level ? (int) $level->quantity_reserved : 0;

            $isReservation = $data['reason'] === 'reservation';
            $isRelease = $data['reason'] === 'release';
            if ($isReservation) {
                $reserved += (int) $data['quantity_delta'];
                if ($reserved < 0 || $reserved > $onHand) {
                    return ['ok' => false, 'message' => 'Insufficient available inventory.', 'status' => 409];
                }
            } elseif ($isRelease) {
                $reserved += (int) $data['quantity_delta'];
                if ($reserved < 0 || $reserved > $onHand) {
                    return ['ok' => false, 'message' => 'Invalid inventory release.', 'status' => 409];
                }
            } else {
                $onHand += (int) $data['quantity_delta'];
                if ($onHand < $reserved) {
                    return ['ok' => false, 'message' => 'Inventory adjustment would violate the reservation lock.', 'status' => 409];
                }
            }

            DB::table('inventory_levels')->updateOrInsert(
                ['tenant_id' => $tenantId, 'location_id' => $data['location_id'], 'variant_id' => $data['variant_id']],
                ['quantity_on_hand' => $onHand, 'quantity_reserved' => $reserved, 'updated_at' => now()]
            );
            DB::table('inventory_movements')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'location_id' => $data['location_id'],
                'variant_id' => $data['variant_id'],
                'quantity_delta' => (int) $data['quantity_delta'],
                'reason' => $data['reason'],
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'created_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => now(),
            ]);
            return ['ok' => true, 'quantity_on_hand' => $onHand, 'quantity_reserved' => $reserved];
        });

        if (! $result['ok']) {
            return response()->json(['message' => $result['message']], $result['status']);
        }
        $this->flushCommerceCache($tenantId);
        return response()->json(['inventory' => $result]);
    }

    public function inventoryLocations(Request $request): JsonResponse
    {
        $locations = DB::table('inventory_locations')
            ->where('tenant_id', $request->attributes->get('nexora.tenant_id'))
            ->orderBy('name')
            ->get();
        return response()->json(['locations' => $locations]);
    }

    public function createInventoryLocation(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/i'],
            'address' => ['sometimes', 'array'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $code = strtolower($data['code']);
        if (DB::table('inventory_locations')->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
            return response()->json(['message' => 'Inventory location code already exists.'], 409);
        }
        $id = (string) Str::uuid();
        DB::table('inventory_locations')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'name' => $data['name'],
            'code' => $code,
            'address' => json_encode($data['address'] ?? [], JSON_THROW_ON_ERROR),
            'active' => $data['active'] ?? true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $location = DB::table('inventory_locations')->where('tenant_id', $tenantId)->where('id', $id)->first();
        return response()->json(['location' => $location], 201);
    }

    public function cart(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $cartId = $request->header('X-Nexora-Cart-Id');
        $cart = $cartId
            ? DB::table('carts')->where('tenant_id', $tenantId)->where('id', $cartId)->first()
            : null;
        if (! $cart) {
            $cartId = (string) Str::uuid();
            $now = now();
            DB::table('carts')->insert([
                'id' => $cartId,
                'tenant_id' => $tenantId,
                'session_key_hash' => hash('sha256', $request->ip().':'.$request->header('User-Agent')),
                'currency' => 'USD',
                'status' => 'active',
                'expires_at' => $now->copy()->addDays(30),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $cart = DB::table('carts')->where('id', $cartId)->first();
        }
        $items = DB::table('cart_items')
            ->leftJoin('product_variants', 'product_variants.id', '=', 'cart_items.variant_id')
            ->leftJoin('products', 'products.id', '=', 'product_variants.product_id')
            ->where('cart_items.tenant_id', $tenantId)
            ->where('cart_items.cart_id', $cart->id)
            ->get([
                'cart_items.id', 'cart_items.variant_id', 'cart_items.quantity',
                'cart_items.price_minor', 'cart_items.currency', 'cart_items.attributes',
                'product_variants.sku', 'product_variants.title', 'products.name as product_name',
            ]);
        $subtotal = $items->sum(fn ($item) => (int) $item->price_minor * (int) $item->quantity);
        return response()->json([
            'cart' => $cart,
            'items' => $items,
            'subtotal_minor' => $subtotal,
        ], 200, ['X-Nexora-Cart-Id' => $cart->id]);
    }

    public function addCartItem(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'cart_id' => ['sometimes', 'uuid'],
            'variant_id' => ['required', 'uuid'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'attributes' => ['sometimes', 'array'],
        ]);
        $currency = strtoupper($data['currency'] ?? 'USD');
        $cartId = $data['cart_id'] ?? $request->header('X-Nexora-Cart-Id');
        $cart = null;
        if ($cartId) {
            $cart = DB::table('carts')
                ->where('tenant_id', $tenantId)
                ->where('id', $cartId)
                ->where('status', 'active')
                ->first();
        }
        if (! $cart) {
            $cartId = (string) Str::uuid();
            $now = now();
            DB::table('carts')->insert([
                'id' => $cartId,
                'tenant_id' => $tenantId,
                'session_key_hash' => hash('sha256', $request->ip().':'.$request->header('User-Agent')),
                'currency' => $currency,
                'status' => 'active',
                'expires_at' => $now->copy()->addDays(30),
                'metadata' => '{}',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $variant = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->where('id', $data['variant_id'])
            ->where('status', 'active')
            ->first(['id']);
        if (! $variant) {
            return response()->json(['message' => 'Variant not found or inactive.'], 404);
        }
        $price = DB::table('product_prices')
            ->where('tenant_id', $tenantId)
            ->where('variant_id', $variant->id)
            ->where('currency', $currency)
            ->where('active_from', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('active_until')->orWhere('active_until', '>', now());
            })
            ->orderByDesc('active_from')
            ->first(['amount_minor']);
        if (! $price) {
            return response()->json(['message' => 'No active price is configured for this currency.'], 422);
        }

        $item = DB::table('cart_items')
            ->where('tenant_id', $tenantId)
            ->where('cart_id', $cartId)
            ->where('variant_id', $variant->id)
            ->first();
        if ($item) {
            $quantity = min(100, (int) $item->quantity + (int) $data['quantity']);
            DB::table('cart_items')->where('id', $item->id)->update([
                'quantity' => $quantity,
                'price_minor' => $price->amount_minor,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('cart_items')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'cart_id' => $cartId,
                'variant_id' => $variant->id,
                'quantity' => (int) $data['quantity'],
                'price_minor' => (int) $price->amount_minor,
                'currency' => $currency,
                'attributes' => json_encode($data['attributes'] ?? [], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return response()->json(['cart_id' => $cartId, 'variant_id' => $variant->id], 201, [
            'X-Nexora-Cart-Id' => $cartId,
        ]);
    }

    public function updateCartItem(Request $request, string $itemId): JsonResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:100'],
        ]);
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $query = DB::table('cart_items')->where('tenant_id', $tenantId)->where('id', $itemId);
        $item = $query->first(['id']);
        if (! $item) {
            return response()->json(['message' => 'Cart item not found.'], 404);
        }
        if ((int) $data['quantity'] === 0) {
            $query->delete();
        } else {
            $query->update(['quantity' => (int) $data['quantity'], 'updated_at' => now()]);
        }
        return response()->json(['quantity' => (int) $data['quantity']]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'cart_id' => ['required', 'uuid'],
            'email' => ['required', 'email', 'max:254'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'discount_code' => ['nullable', 'string', 'max:100'],
            'payment_method' => ['required', 'in:stripe,paypal,local,cod'],
            'billing_address' => ['required', 'array'],
            'shipping_address' => ['required', 'array'],
        ]);

        $currency = strtoupper($data['currency'] ?? 'USD');
        $idempotencyKey = $request->header('Idempotency-Key');
        if (! $idempotencyKey) {
            return response()->json(['message' => 'Idempotency-Key is required for checkout.'], 400);
        }

        $existingPayment = DB::table('payments')
            ->where('tenant_id', $tenantId)
            ->where('idempotency_key', $idempotencyKey)
            ->first(['order_id']);
        if ($existingPayment) {
            $order = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $existingPayment->order_id)->first();
            return response()->json(['order' => $order, 'idempotent_replay' => true], 200);
        }

        $checkout = DB::transaction(function () use ($tenantId, $data, $currency, $idempotencyKey, $request): array {
            $cart = DB::table('carts')
                ->where('tenant_id', $tenantId)
                ->where('id', $data['cart_id'])
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            if (! $cart) {
                return ['ok' => false, 'status' => 404, 'message' => 'Cart not found or already converted.'];
            }

            $items = DB::table('cart_items')
                ->where('tenant_id', $tenantId)
                ->where('cart_id', $cart->id)
                ->lockForUpdate()
                ->get();
            if ($items->isEmpty()) {
                return ['ok' => false, 'status' => 422, 'message' => 'Cart is empty.'];
            }

            $subtotal = 0;
            $shipRequired = false;
            foreach ($items as $item) {
                $variant = DB::table('product_variants')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $item->variant_id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first(['id', 'requires_shipping']);
                if (! $variant) {
                    return ['ok' => false, 'status' => 409, 'message' => 'A cart item is no longer available.'];
                }
                $available = DB::table('inventory_levels')
                    ->where('tenant_id', $tenantId)
                    ->where('variant_id', $variant->id)
                    ->lockForUpdate()
                    ->get();
                $availableUnits = $available->sum(fn ($level) => max(0, (int) $level->quantity_on_hand - (int) $level->quantity_reserved));
                if ($variant->requires_shipping && $availableUnits < (int) $item->quantity) {
                    return ['ok' => false, 'status' => 409, 'message' => 'Insufficient inventory for one or more items.'];
                }
                $subtotal += (int) $item->price_minor * (int) $item->quantity;
                $shipRequired = $shipRequired || $variant->requires_shipping;
            }

            $discountMinor = 0;
            $discountCode = null;
            if (! empty($data['discount_code'])) {
                $discountCode = DB::table('discount_codes')
                    ->where('tenant_id', $tenantId)
                    ->where('code', $data['discount_code'])
                    ->where('active', true)
                    ->lockForUpdate()
                    ->first();
                if (! $discountCode) {
                    return ['ok' => false, 'status' => 422, 'message' => 'Discount code is invalid.'];
                }
                $now = now();
                if (($discountCode->starts_at && $now->lt($discountCode->starts_at)) ||
                    ($discountCode->ends_at && $now->gt($discountCode->ends_at)) ||
                    $subtotal < (int) $discountCode->minimum_subtotal_minor ||
                    ($discountCode->usage_limit !== null && (int) $discountCode->usage_count >= (int) $discountCode->usage_limit)) {
                    return ['ok' => false, 'status' => 422, 'message' => 'Discount code is not currently valid.'];
                }
                $discountMinor = $discountCode->discount_type === 'percentage'
                    ? (int) round($subtotal * (float) $discountCode->value / 100)
                    : (int) $discountCode->value;
                $discountMinor = min($discountMinor, $subtotal);
            }

            $taxMinor = (int) round(($subtotal - $discountMinor) * 0.10);
            $shippingMinor = $shipRequired ? (($subtotal - $discountMinor) >= 10000 ? 0 : 500) : 0;
            $totalMinor = $subtotal - $discountMinor + $taxMinor + $shippingMinor;
            $orderId = (string) Str::uuid();
            $now = now();
            $orderNumber = 'NX-'.$now->format('Ymd').'-'.strtoupper(Str::random(8));
            DB::table('orders')->insert([
                'id' => $orderId,
                'tenant_id' => $tenantId,
                'order_number' => $orderNumber,
                'user_id' => $request->attributes->get('nexora.user_id'),
                'cart_id' => $cart->id,
                'email' => $data['email'],
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'fulfillment_status' => 'unfulfilled',
                'currency' => $currency,
                'subtotal_minor' => $subtotal,
                'discount_minor' => $discountMinor,
                'tax_minor' => $taxMinor,
                'shipping_minor' => $shippingMinor,
                'total_minor' => $totalMinor,
                'placed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($items as $item) {
                $variant = DB::table('product_variants')->where('tenant_id', $tenantId)->where('id', $item->variant_id)->first();
                $product = $variant ? DB::table('products')->where('tenant_id', $tenantId)->where('id', $variant->product_id)->first(['name']) : null;
                $lineTotal = (int) $item->price_minor * (int) $item->quantity;
                DB::table('order_items')->insert([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'order_id' => $orderId,
                    'product_id' => $variant->product_id,
                    'variant_id' => $variant->id,
                    'sku' => $variant->sku,
                    'product_name' => $product->name ?? 'Product',
                    'variant_name' => $variant->title,
                    'quantity' => (int) $item->quantity,
                    'unit_price_minor' => (int) $item->price_minor,
                    'discount_minor' => 0,
                    'tax_minor' => 0,
                    'total_minor' => $lineTotal,
                    'product_snapshot' => json_encode(['sku' => $variant->sku, 'title' => $variant->title], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
                if ($variant->requires_shipping) {
                    $locations = DB::table('inventory_levels')
                        ->where('tenant_id', $tenantId)
                        ->where('variant_id', $variant->id)
                        ->lockForUpdate()
                        ->get();
                    foreach ($locations as $location) {
                        $available = (int) $location->quantity_on_hand - (int) $location->quantity_reserved;
                        $needed = (int) $item->quantity;
                        if ($available >= $needed) {
                            DB::table('inventory_levels')
                                ->where('tenant_id', $tenantId)
                                ->where('location_id', $location->location_id)
                                ->where('variant_id', $variant->id)
                                ->update([
                                    'quantity_reserved' => (int) $location->quantity_reserved + $needed,
                                    'updated_at' => now(),
                                ]);
                            DB::table('inventory_movements')->insert([
                                'id' => (string) Str::uuid(),
                                'tenant_id' => $tenantId,
                                'location_id' => $location->location_id,
                                'variant_id' => $variant->id,
                                'quantity_delta' => -$needed,
                                'reason' => 'reservation',
                                'reference_type' => 'order',
                                'reference_id' => $orderId,
                                'created_by' => $request->attributes->get('nexora.user_id'),
                                'created_at' => now(),
                            ]);
                            break;
                        }
                    }
                }
            }

            foreach ([['billing', $data['billing_address']], ['shipping', $data['shipping_address']]] as [$type, $address]) {
                DB::table('order_addresses')->insert([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'order_id' => $orderId,
                    'address_type' => $type,
                    'recipient_name' => $address['recipient_name'] ?? $address['name'] ?? '',
                    'company' => $address['company'] ?? null,
                    'phone' => $address['phone'] ?? null,
                    'address_line_1' => $address['address_line_1'] ?? '',
                    'address_line_2' => $address['address_line_2'] ?? null,
                    'locality' => $address['locality'] ?? $address['city'] ?? null,
                    'region' => $address['region'] ?? $address['state'] ?? null,
                    'postal_code' => $address['postal_code'] ?? null,
                    'country_code' => strtoupper($address['country_code'] ?? 'US'),
                    'created_at' => now(),
                ]);
            }

            if ($discountCode) {
                DB::table('discount_codes')->where('id', $discountCode->id)->increment('usage_count');
                DB::table('order_discounts')->insert([
                    'tenant_id' => $tenantId,
                    'order_id' => $orderId,
                    'discount_code_id' => $discountCode->id,
                    'code_snapshot' => $discountCode->code,
                    'amount_minor' => $discountMinor,
                ]);
            }

            $adapterStatus = in_array($data['payment_method'], ['cod', 'local'], true) ? 'captured' : 'pending';
            $paymentId = (string) Str::uuid();
            DB::table('payments')->insert([
                'id' => $paymentId,
                'tenant_id' => $tenantId,
                'order_id' => $orderId,
                'provider' => $data['payment_method'],
                'provider_payment_id' => null,
                'idempotency_key' => $idempotencyKey,
                'status' => $adapterStatus,
                'currency' => $currency,
                'amount_minor' => $totalMinor,
                'captured_minor' => $adapterStatus === 'captured' ? $totalMinor : 0,
                'refunded_minor' => 0,
                'metadata' => json_encode(['adapter' => $data['payment_method']], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($data['payment_method'] === 'cod') {
                DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->update([
                    'payment_status' => 'unpaid',
                    'status' => 'confirmed',
                ]);
            } elseif ($data['payment_method'] === 'local') {
                DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->update([
                    'payment_status' => 'paid',
                    'status' => 'confirmed',
                ]);
            } else {
                DB::table('payment_events')->insert([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'payment_id' => $paymentId,
                    'provider' => $data['payment_method'],
                    'provider_event_id' => 'pending-'.$idempotencyKey,
                    'event_type' => 'payment.requires_action',
                    'payload' => json_encode(['idempotency_key' => $idempotencyKey], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            }

            DB::table('carts')->where('tenant_id', $tenantId)->where('id', $cart->id)
                ->update(['status' => 'converted', 'updated_at' => now()]);
            $order = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->first();
            return ['ok' => true, 'order' => $order, 'payment_status' => $adapterStatus];
        });

        if (! $checkout['ok']) {
            return response()->json(['message' => $checkout['message']], $checkout['status']);
        }
        return response()->json([
            'order' => $checkout['order'],
            'payment_status' => $checkout['payment_status'],
            'next_action' => in_array($data['payment_method'], ['stripe', 'paypal'], true)
                ? 'redirect_to_provider'
                : 'none',
        ], 201);
    }

    public function discountCodes(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $codes = DB::table('discount_codes')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('created_at')
            ->get();
        return response()->json(['discount_codes' => $codes]);
    }

    public function createDiscountCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100', 'regex:/^[A-Z0-9_-]+$/i'],
            'discount_type' => ['required', 'in:percentage,fixed_amount'],
            'value' => ['required', 'numeric', 'min:0.0001'],
            'currency' => ['nullable', 'size:3'],
            'minimum_subtotal_minor' => ['sometimes', 'integer', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $code = strtoupper($data['code']);
        if (DB::table('discount_codes')->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
            return response()->json(['message' => 'Coupon code already exists.'], 409);
        }
        $id = (string) Str::uuid();
        DB::table('discount_codes')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'code' => $code,
            'discount_type' => $data['discount_type'],
            'value' => $data['discount_type'] === 'percentage'
                ? min(100, (float) $data['value'])
                : (float) $data['value'],
            'currency' => isset($data['currency']) ? strtoupper($data['currency']) : null,
            'minimum_subtotal_minor' => $data['minimum_subtotal_minor'] ?? 0,
            'usage_limit' => $data['usage_limit'] ?? null,
            'usage_count' => 0,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'active' => $data['active'] ?? true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->flushCommerceCache($tenantId);
        $discount = DB::table('discount_codes')->where('tenant_id', $tenantId)->where('id', $id)->first();
        return response()->json(['discount_code' => $discount], 201);
    }

    public function orders(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $query = DB::table('orders')->where('tenant_id', $tenantId);
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($paymentStatus = $request->query('payment_status')) {
            $query->where('payment_status', $paymentStatus);
        }
        $orders = $query->orderByDesc('created_at')->paginate((int) $request->query('per_page', 25));
        return response()->json($orders);
    }

    public function showOrder(Request $request, string $orderId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $order = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('id', $orderId)
            ->first();
        if (! $order) {
            return response()->json(['message' => 'Order not found.'], 404);
        }
        $order->items = DB::table('order_items')->where('tenant_id', $tenantId)->where('order_id', $orderId)->get();
        $order->addresses = DB::table('order_addresses')->where('tenant_id', $tenantId)->where('order_id', $orderId)->get();
        $order->payments = DB::table('payments')->where('tenant_id', $tenantId)->where('order_id', $orderId)->get();
        $order->shipments = DB::table('shipments')->where('tenant_id', $tenantId)->where('order_id', $orderId)->get();
        $order->discounts = DB::table('order_discounts')->where('tenant_id', $tenantId)->where('order_id', $orderId)->get();
        return response()->json(['order' => $order]);
    }

    public function updateOrder(Request $request, string $orderId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'status' => ['sometimes', 'in:pending,confirmed,processing,partially_fulfilled,fulfilled,cancelled,refunded'],
            'payment_status' => ['sometimes', 'in:unpaid,authorized,partially_paid,paid,partially_refunded,refunded,failed'],
            'fulfillment_status' => ['sometimes', 'in:unfulfilled,partially_fulfilled,fulfilled,returned'],
        ]);
        $updated = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('id', $orderId)
            ->update(array_merge($data, ['updated_at' => now()]));
        if (! $updated) {
            return response()->json(['message' => 'Order not found.'], 404);
        }
        return $this->showOrder($request, $orderId);
    }

    public function createRefund(Request $request, string $orderId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'payment_id' => ['required', 'uuid'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $payment = DB::table('payments')
            ->where('tenant_id', $tenantId)
            ->where('order_id', $orderId)
            ->where('id', $data['payment_id'])
            ->lockForUpdate()
            ->first();
        if (! $payment) {
            return response()->json(['message' => 'Payment not found for this order.'], 404);
        }
        $available = (int) $payment->captured_minor - (int) $payment->refunded_minor;
        if ((int) $data['amount_minor'] > $available) {
            return response()->json(['message' => 'Refund exceeds the unrefunded captured amount.'], 422);
        }

        $refundId = (string) Str::uuid();
        DB::transaction(function () use ($tenantId, $payment, $data, $refundId, $request): void {
            DB::table('refunds')->insert([
                'id' => $refundId,
                'tenant_id' => $tenantId,
                'payment_id' => $payment->id,
                'provider_refund_id' => 'refund-'.Str::random(24),
                'amount_minor' => (int) $data['amount_minor'],
                'reason' => $data['reason'] ?? null,
                'status' => 'succeeded',
                'created_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $refundMinor = (int) $payment->refunded_minor + (int) $data['amount_minor'];
            $capturedRefunded = $refundMinor === (int) $payment->captured_minor;
            DB::table('payments')->where('id', $payment->id)->update([
                'refunded_minor' => $refundMinor,
                'status' => $capturedRefunded ? 'refunded' : 'partially_refunded',
                'updated_at' => now(),
            ]);
            DB::table('orders')->where('tenant_id', $tenantId)->where('id', $payment->order_id)->update([
                'payment_status' => $capturedRefunded ? 'refunded' : 'partially_refunded',
                'status' => $capturedRefunded ? 'refunded' : 'confirmed',
                'updated_at' => now(),
            ]);
        });

        $refund = DB::table('refunds')->where('tenant_id', $tenantId)->where('id', $refundId)->first();
        return response()->json(['refund' => $refund], 201);
    }

    public function createShipment(Request $request, string $orderId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'carrier' => ['nullable', 'string', 'max:100'],
            'tracking_number' => ['nullable', 'string', 'max:200'],
            'tracking_url' => ['nullable', 'url', 'max:500'],
            'status' => ['sometimes', 'in:pending,shipped,in_transit,delivered,exception,returned,cancelled'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);
        $order = DB::table('orders')
            ->where('tenant_id', $tenantId)
            ->where('id', $orderId)
            ->first(['id']);
        if (! $order) {
            return response()->json(['message' => 'Order not found.'], 404);
        }

        $shipmentId = (string) Str::uuid();
        DB::transaction(function () use ($tenantId, $orderId, $shipmentId, $data): void {
            DB::table('shipments')->insert([
                'id' => $shipmentId,
                'tenant_id' => $tenantId,
                'order_id' => $orderId,
                'carrier' => $data['carrier'] ?? null,
                'tracking_number' => $data['tracking_number'] ?? null,
                'tracking_url' => $data['tracking_url'] ?? null,
                'status' => $data['status'] ?? 'pending',
                'shipped_at' => in_array($data['status'] ?? 'pending', ['shipped', 'in_transit', 'delivered'], true) ? now() : null,
                'delivered_at' => ($data['status'] ?? null) === 'delivered' ? now() : null,
                'metadata' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach ($data['items'] as $item) {
                $orderItem = DB::table('order_items')
                    ->where('tenant_id', $tenantId)
                    ->where('order_id', $orderId)
                    ->where('id', $item['order_item_id'])
                    ->first(['quantity']);
                if (! $orderItem || (int) $item['quantity'] > (int) $orderItem->quantity) {
                    throw new \RuntimeException('Shipment item quantity exceeds the order item.');
                }
                DB::table('shipment_items')->insert([
                    'tenant_id' => $tenantId,
                    'order_id' => $orderId,
                    'shipment_id' => $shipmentId,
                    'order_item_id' => $item['order_item_id'],
                    'quantity' => (int) $item['quantity'],
                ]);
            }
            DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->update([
                'fulfillment_status' => 'partially_fulfilled',
                'updated_at' => now(),
            ]);
        });

        $shipment = DB::table('shipments')->where('tenant_id', $tenantId)->where('id', $shipmentId)->first();
        return response()->json(['shipment' => $shipment], 201);
    }

    public function invoice(Request $request, string $orderId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $order = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->first();
        if (! $order) {
            return response()->json(['message' => 'Order not found.'], 404);
        }
        $order->items = DB::table('order_items')->where('tenant_id', $tenantId)->where('order_id', $orderId)->get();
        $order->addresses = DB::table('order_addresses')->where('tenant_id', $tenantId)->where('order_id', $orderId)->get();
        $order->payments = DB::table('payments')->where('tenant_id', $tenantId)->where('order_id', $orderId)->get();
        $tenant = DB::table('tenants')->where('id', $tenantId)->first(['name', 'slug']);
        return response()->json(['invoice' => [
            'invoice_number' => 'INV-'.$order->order_number,
            'issued_at' => now()->toIso8601String(),
            'seller' => $tenant,
            'order' => $order,
        ]]);
    }

    public function paymentWebhook(Request $request, string $provider): JsonResponse
    {
        $provider = strtolower($provider);
        if (! in_array($provider, ['stripe', 'paypal', 'local', 'cod'], true)) {
            return response()->json(['message' => 'Unsupported payment provider.'], 404);
        }
        $payload = $request->getContent();
        $eventId = $request->header('X-Nexora-Event-ID')
            ?? $request->header('Stripe-Event-ID')
            ?? $request->header('PayPal-Transmission-Id');
        if (! $eventId) {
            return response()->json(['message' => 'Webhook event ID is required.'], 400);
        }

        $tenantId = $request->header('X-Nexora-Tenant-Id');
        if (! $tenantId) {
            $tenantId = $request->header('X-Nexora-Tenant');
            if ($tenantId) {
                $tenant = DB::table('tenants')->where('slug', $tenantId)->where('status', 'active')->first(['id']);
                $tenantId = $tenant?->id;
            }
        }
        if (! $tenantId) {
            return response()->json(['message' => 'Tenant context is required.'], 400);
        }

        $secret = match ($provider) {
            'stripe' => env('STRIPE_WEBHOOK_SECRET'),
            'paypal' => env('PAYPAL_WEBHOOK_SECRET'),
            default => env('LOCAL_PAYMENT_WEBHOOK_SECRET'),
        };
        if (in_array($provider, ['stripe', 'paypal'], true)) {
            $signature = $request->header('Stripe-Signature') ?? $request->header('PayPal-Transmission-Sig');
            if (! $secret || ! $signature) {
                return response()->json(['message' => 'Webhook signature is missing.'], 401);
            }
            $computed = hash_hmac('sha256', $payload, $secret);
            $provided = preg_match('/^t=\d+,v1=[a-f0-9]+$/i', $signature)
                ? substr(strrchr($signature, '='), 1)
                : $signature;
            if (! hash_equals($computed, $provided)) {
                return response()->json(['message' => 'Webhook signature is invalid.'], 401);
            }
        }

        $event = json_decode($payload, true);
        if (! is_array($event)) {
            return response()->json(['message' => 'Webhook payload must be valid JSON.'], 400);
        }
        $paymentId = $event['payment_id'] ?? $event['data']['object']['metadata']['payment_id'] ?? null;
        $eventType = (string) ($event['type'] ?? $event['event_type'] ?? 'provider.event');

        $existing = DB::table('payment_events')
            ->where('tenant_id', $tenantId)
            ->where('provider', $provider)
            ->where('provider_event_id', $eventId)
            ->first(['id']);
        if ($existing) {
            return response()->json(['idempotent' => true]);
        }

        $payment = $paymentId
            ? DB::table('payments')->where('tenant_id', $tenantId)->where('id', $paymentId)->lockForUpdate()->first()
            : null;

        DB::transaction(function () use ($tenantId, $provider, $eventId, $eventType, $event, $payload, $payment): void {
            DB::table('payment_events')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'payment_id' => $payment?->id,
                'provider' => $provider,
                'provider_event_id' => $eventId,
                'event_type' => $eventType,
                'payload' => $payload,
                'processed_at' => now(),
                'created_at' => now(),
            ]);
            if (! $payment) {
                return;
            }
            $captured = str_contains(strtolower($eventType), 'capture') || str_contains(strtolower($eventType), 'succeed');
            $failed = str_contains(strtolower($eventType), 'fail') || str_contains(strtolower($eventType), 'cancel');
            $refunded = str_contains(strtolower($eventType), 'refund');
            if ($captured) {
                DB::table('payments')->where('id', $payment->id)->update([
                    'status' => 'captured',
                    'captured_minor' => $payment->amount_minor,
                    'updated_at' => now(),
                ]);
                DB::table('orders')->where('tenant_id', $tenantId)->where('id', $payment->order_id)->update([
                    'payment_status' => 'paid',
                    'status' => 'confirmed',
                    'updated_at' => now(),
                ]);
            } elseif ($refunded) {
                DB::table('payments')->where('id', $payment->id)->update([
                    'status' => 'refunded',
                    'refunded_minor' => $payment->captured_minor,
                    'updated_at' => now(),
                ]);
                DB::table('orders')->where('tenant_id', $tenantId)->where('id', $payment->order_id)->update([
                    'payment_status' => 'refunded',
                    'status' => 'refunded',
                    'updated_at' => now(),
                ]);
            } elseif ($failed) {
                DB::table('payments')->where('id', $payment->id)->update([
                    'status' => 'failed',
                    'updated_at' => now(),
                ]);
                DB::table('orders')->where('tenant_id', $tenantId)->where('id', $payment->order_id)->update([
                    'payment_status' => 'failed',
                    'updated_at' => now(),
                ]);
            }
        });

        return response()->json(['received' => true]);
    }
