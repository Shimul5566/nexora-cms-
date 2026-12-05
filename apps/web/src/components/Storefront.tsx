"use client";

import Link from "next/link";
import { useEffect, useState, type FormEvent } from "react";

type Product = {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  product_type: string;
  brand: string | null;
  variants: Array<{
    id: string;
    sku: string;
    title: string | null;
    prices?: Array<{ currency: string; amount_minor: number; compare_at_minor: number | null }>;
  }>;
};

type CartItem = {
  id: string;
  variant_id: string;
  quantity: number;
  price_minor: number;
  currency: string;
  sku: string;
  title: string | null;
  product_name: string;
};

export default function Storefront() {
  const [products, setProducts] = useState<Product[]>([]);
  const [cartId, setCartId] = useState("");
  const [items, setItems] = useState<CartItem[]>([]);
  const [subtotal, setSubtotal] = useState(0);
  const [message, setMessage] = useState("");
  const [checkoutResult, setCheckoutResult] = useState<Record<string, unknown> | null>(null);

  useEffect(() => {
    const storedCart = window.localStorage.getItem("nexora_cart_id");
    if (storedCart) {
      setCartId(storedCart);
      void refreshCart(storedCart);
    }
    void fetch("/api/store/products")
      .then((response) => response.json())
      .then((result: { products?: Product[] }) => setProducts(result.products ?? []))
      .catch(() => setMessage("Unable to load the catalog."));
  }, []);

  async function refreshCart(id = cartId) {
    if (!id) return;
    const response = await fetch("/api/store/cart", {
      headers: { "X-Nexora-Cart-Id": id },
      cache: "no-store",
    });
    if (!response.ok) return;
    const result = (await response.json()) as { items: CartItem[]; subtotal_minor: number; cart: { id: string } };
    setCartId(result.cart.id);
    setItems(result.items);
    setSubtotal(result.subtotal_minor);
    window.localStorage.setItem("nexora_cart_id", result.cart.id);
  }

  async function addToCart(variantId: string) {
    setMessage("");
    const response = await fetch("/api/store/cart/items", {
      method: "POST",
      headers: { "Content-Type": "application/json", ...(cartId ? { "X-Nexora-Cart-Id": cartId } : {}) },
      body: JSON.stringify({ variant_id: variantId, quantity: 1, currency: "USD" }),
    });
    const result = (await response.json()) as { cart_id?: string; message?: string };
    if (!response.ok) {
      setMessage(result.message ?? "Unable to add item.");
      return;
    }
    if (result.cart_id) {
      setCartId(result.cart_id);
      window.localStorage.setItem("nexora_cart_id", result.cart_id);
      await refreshCart(result.cart_id);
    }
  }

  async function updateQuantity(item: CartItem, quantity: number) {
    const response = await fetch(`/api/store/cart/items/${item.id}`, {
      method: "PATCH",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ quantity }),
    });
    if (response.ok) await refreshCart();
  }

  async function checkout(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!cartId) return;
    const form = new FormData(event.currentTarget);
    const address = {
      recipient_name: form.get("name"),
      phone: form.get("phone"),
      address_line_1: form.get("address"),
      locality: form.get("city"),
      region: form.get("region"),
      postal_code: form.get("postal_code"),
      country_code: form.get("country"),
    };
    const response = await fetch("/api/store/checkout", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "X-Nexora-Cart-Id": cartId,
        "Idempotency-Key": crypto.randomUUID(),
      },
      body: JSON.stringify({
        cart_id: cartId,
        email: form.get("email"),
        currency: "USD",
        discount_code: form.get("discount_code") || null,
        payment_method: form.get("payment_method"),
        billing_address: address,
        shipping_address: address,
      }),
    });
    const result = (await response.json()) as Record<string, unknown> & { message?: string };
    if (!response.ok) {
      setMessage(typeof result.message === "string" ? result.message : "Checkout failed.");
      return;
    }
    setCheckoutResult(result);
    setItems([]);
    setSubtotal(0);
    setCartId("");
    window.localStorage.removeItem("nexora_cart_id");
  }

  return (
    <main className="storefront">
      <header>
        <h1>Nexora Store</h1>
        <Link href="/dashboard/store">Commerce admin</Link>
      </header>
      {message && <p role="status">{message}</p>}
      {checkoutResult && (
        <section className="checkout-success" role="status">
          <h2>Order placed</h2>
          <p>Order {(checkoutResult.order as { order_number?: string } | undefined)?.order_number ?? ""}</p>
        </section>
      )}
      <div className="store-layout">
        <section className="catalog">
          {products.length === 0 ? <p>No active products are available yet.</p> : products.map((product) => (
            <article key={product.id}>
              <h2>{product.name}</h2>
              <p>{product.description ?? "No description."}</p>
              <small>{product.product_type}{product.brand ? ` / ${product.brand}` : ""}</small>
              {product.variants[0]?.prices?.[0] && (
                <p><strong>{product.variants[0].prices[0].currency} {(product.variants[0].prices[0].amount_minor / 100).toFixed(2)}</strong></p>
              )}
              {product.variants.length ? (
                <button type="button" onClick={() => void addToCart(product.variants[0].id)}>
                  Add {product.variants[0].title ?? product.variants[0].sku} to cart
                </button>
              ) : <small>Configuration pending</small>}
            </article>
          ))}
        </section>

        <aside className="cart">
          <h2>Cart</h2>
          {items.length === 0 ? <p>Your cart is empty.</p> : (
            <>
              {items.map((item) => (
                <div className="cart-item" key={item.id}>
                  <div><strong>{item.product_name}</strong><small>{item.title ?? item.sku}</small></div>
                  <input
                    aria-label={`Quantity for ${item.product_name}`}
                    type="number"
                    min={0}
                    max={100}
                    value={item.quantity}
                    onChange={(event) => void updateQuantity(item, Number(event.target.value))}
                  />
                  <strong>{item.currency} {(item.price_minor * item.quantity / 100).toFixed(2)}</strong>
                </div>
              ))}
              <p className="subtotal">Subtotal: USD {(subtotal / 100).toFixed(2)}</p>
              <form onSubmit={checkout} className="checkout">
                <h3>Guest or registered checkout</h3>
                <input name="name" placeholder="Full name" required />
                <input name="email" type="email" placeholder="Email" required />
                <input name="phone" placeholder="Phone" />
                <input name="address" placeholder="Address" required />
                <input name="city" placeholder="City" required />
                <input name="region" placeholder="Region / state" />
                <input name="postal_code" placeholder="Postal code" required />
                <input name="country" defaultValue="US" pattern="[A-Z]{2}" maxLength={2} required />
                <input name="discount_code" placeholder="Discount code" />
                <select name="payment_method" defaultValue="cod">
                  <option value="cod">Cash on delivery</option>
                  <option value="local">Local test payment</option>
                  <option value="stripe">Stripe</option>
                  <option value="paypal">PayPal</option>
                </select>
                <button type="submit">Place order</button>
              </form>
            </>
          )}
        </aside>
      </div>

      <style jsx>{`
        .storefront { max-width:1120px; margin:0 auto; padding:24px; font-family:Inter,system-ui,sans-serif; }
        header { display:flex; align-items:center; justify-content:space-between; }
        .store-layout { display:grid; grid-template-columns:minmax(0,1fr) 360px; gap:24px; }
        .catalog { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); align-content:start; gap:16px; }
        .catalog article { border:1px solid #dbe2ea; border-radius:12px; padding:18px; }
        .cart { border:1px solid #dbe2ea; border-radius:12px; padding:16px; align-self:start; }
        .cart-item { display:grid; grid-template-columns:1fr 70px auto; gap:8px; align-items:center; border-bottom:1px solid #edf2f7; padding:10px 0; }
        .cart-item small { display:block; }
        .subtotal { font-weight:700; }
        .checkout { display:grid; gap:8px; }
        input,select,button { box-sizing:border-box; padding:9px; }
        .checkout-success { border:1px solid #86efac; background:#f0fdf4; padding:12px; border-radius:8px; }
        @media(max-width:800px){ .store-layout{grid-template-columns:1fr}.cart{order:-1}.cart-item{grid-template-columns:1fr 60px} }
      `}</style>
    </main>
  );
}
