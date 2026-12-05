"use client";

import { useEffect, useState, type FormEvent } from "react";

type Product = {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  product_type: string;
  status: string;
  brand: string | null;
};

type Discount = {
  id: string;
  code: string;
  discount_type: "percentage" | "fixed_amount";
  value: number;
  active: boolean;
};

type Order = {
  id: string;
  order_number: string;
  status: string;
  payment_status: string;
  fulfillment_status: string;
  total_minor: number;
  currency: string;
};

export default function StoreAdmin() {
  const [tab, setTab] = useState<"products" | "inventory" | "discounts" | "orders">("products");
  const [products, setProducts] = useState<Product[]>([]);
  const [discounts, setDiscounts] = useState<Discount[]>([]);
  const [orders, setOrders] = useState<Order[]>([]);
  const [message, setMessage] = useState("");
  const [locations, setLocations] = useState<Array<{ id: string; name: string; code: string }>>([]);

  useEffect(() => {
    void loadAll();
  }, []);

  async function loadAll() {
    const [productsResponse, discountsResponse, ordersResponse, locationsResponse] = await Promise.all([
      fetch("/api/commerce/products"),
      fetch("/api/commerce/discount-codes"),
      fetch("/api/commerce/orders"),
      fetch("/api/commerce/inventory/locations"),
    ]);
    if (productsResponse.ok) setProducts(((await productsResponse.json()) as { products: Product[] }).products);
    if (discountsResponse.ok) setDiscounts(((await discountsResponse.json()) as { discount_codes: Discount[] }).discount_codes);
    if (ordersResponse.ok) setOrders(((await ordersResponse.json()) as { data: Order[] }).data ?? []);
    if (locationsResponse.ok) setLocations(((await locationsResponse.json()) as { locations: Array<{ id: string; name: string; code: string }> }).locations);
  }

  async function createProduct(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/commerce/products", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        name: form.get("name"),
        slug: form.get("slug"),
        description: form.get("description"),
        product_type: form.get("product_type"),
        brand: form.get("brand"),
        attributes: {},
        metadata: {},
      }),
    });
    const result = (await response.json()) as { message?: string };
    setMessage(response.ok ? "Product created." : result.message ?? "Product creation failed.");
    if (response.ok) await loadAll();
  }

  async function createVariant(event: FormEvent<HTMLFormElement>, productId: string) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch(`/api/commerce/products/${productId}/variants`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        sku: form.get("sku"),
        title: form.get("title"),
        weight_grams: form.get("weight_grams") ? Number(form.get("weight_grams")) : null,
        requires_shipping: form.get("requires_shipping") === "on",
        is_default: form.get("is_default") === "on",
        option_values: {},
        prices: [{
          currency: String(form.get("currency") ?? "USD").toUpperCase(),
          amount_minor: Number(form.get("amount_minor") ?? 0),
          compare_at_minor: form.get("compare_at_minor") ? Number(form.get("compare_at_minor")) : null,
        }],
      }),
    });
    const result = (await response.json()) as { message?: string };
    setMessage(response.ok ? "Variant and price created." : result.message ?? "Variant creation failed.");
    if (response.ok) await loadAll();
  }

  async function adjustInventory(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/commerce/inventory/adjust", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        location_id: form.get("location_id"),
        variant_id: form.get("variant_id"),
        quantity_delta: Number(form.get("quantity_delta")),
        reason: form.get("reason"),
        reference_type: "admin",
      }),
    });
    const result = (await response.json()) as { message?: string };
    setMessage(response.ok ? "Inventory updated." : result.message ?? "Inventory update failed.");
  }

  async function createLocation(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/commerce/inventory/locations", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        name: form.get("location_name"),
        code: form.get("location_code"),
        address: {},
        active: true,
      }),
    });
    const result = (await response.json()) as { message?: string };
    setMessage(response.ok ? "Inventory location created." : result.message ?? "Location creation failed.");
    if (response.ok) await loadAll();
  }

  async function createDiscount(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const response = await fetch("/api/commerce/discount-codes", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        code: form.get("code"),
        discount_type: form.get("discount_type"),
        value: Number(form.get("value")),
        currency: form.get("currency") || null,
        minimum_subtotal_minor: Number(form.get("minimum_subtotal_minor") ?? 0),
        usage_limit: form.get("usage_limit") ? Number(form.get("usage_limit")) : null,
        active: true,
      }),
    });
    const result = (await response.json()) as { message?: string };
    setMessage(response.ok ? "Discount created." : result.message ?? "Discount creation failed.");
    if (response.ok) await loadAll();
  }

  async function updateOrder(orderId: string, status: string) {
    const response = await fetch(`/api/commerce/orders/${orderId}`, {
      method: "PATCH",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ status }),
    });
    setMessage(response.ok ? "Order updated." : "Order update failed.");
    if (response.ok) await loadAll();
  }

  async function viewInvoice(orderId: string) {
    const response = await fetch(`/api/commerce/orders/${orderId}/invoice`);
    if (!response.ok) {
      setMessage("Invoice unavailable.");
      return;
    }
    const result = (await response.json()) as {
      invoice: { invoice_number: string; order: { total_minor: number; currency: string } };
    };
    setMessage(`${result.invoice.invoice_number}: ${result.invoice.order.currency} ${(result.invoice.order.total_minor / 100).toFixed(2)}`);
  }

  async function refundOrder(orderId: string) {
    const detailResponse = await fetch(`/api/commerce/orders/${orderId}`);
    if (!detailResponse.ok) {
      setMessage("Unable to load order payment details.");
      return;
    }
    const detail = (await detailResponse.json()) as {
      order: {
        payments: Array<{ id: string; captured_minor: number; refunded_minor: number }>;
        currency: string;
      };
    };
    const payment = detail.order.payments[0];
    if (!payment) {
      setMessage("This order has no payment record.");
      return;
    }
    const available = payment.captured_minor - payment.refunded_minor;
    const amount = window.prompt(`Refund in minor units (available ${available})`);
    if (!amount) return;
    const response = await fetch(`/api/commerce/orders/${orderId}/refunds`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ payment_id: payment.id, amount_minor: Number(amount), reason: "Admin refund" }),
    });
    setMessage(response.ok ? "Refund recorded." : "Refund failed.");
    if (response.ok) await loadAll();
  }

  async function createShipment(orderId: string) {
    const trackingNumber = window.prompt("Tracking number (optional)", "") ?? "";
    const carrier = window.prompt("Carrier (optional)", "") ?? "";
    const detailResponse = await fetch(`/api/commerce/orders/${orderId}`);
    if (!detailResponse.ok) {
      setMessage("Unable to load order items.");
      return;
    }
    const detail = (await detailResponse.json()) as { order: { items: Array<{ id: string; quantity: number }> } };
    const items = detail.order.items.map((item) => ({ order_item_id: item.id, quantity: item.quantity }));
    const response = await fetch(`/api/commerce/orders/${orderId}/shipments`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ carrier: carrier || null, tracking_number: trackingNumber || null, status: "pending", items }),
    });
    setMessage(response.ok ? "Shipment created." : "Shipment creation failed.");
  }

  return (
    <main className="store-admin">
      <header><h1>Commerce</h1>{message && <p role="status">{message}</p>}</header>
      <nav className="tabs" aria-label="Commerce sections">
        {(["products", "inventory", "discounts", "orders"] as const).map((item) => (
          <button type="button" key={item} onClick={() => setTab(item)} className={tab === item ? "active" : ""}>
            {item[0].toUpperCase() + item.slice(1)}
          </button>
        ))}
      </nav>

      {tab === "products" && (
        <section>
          <h2>Create product</h2>
          <form onSubmit={createProduct} className="grid-form">
            <label>Name<input name="name" required /></label>
            <label>Slug<input name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*" /></label>
            <label>Type<select name="product_type" defaultValue="physical"><option>physical</option><option>digital</option><option>service</option></select></label>
            <label>Brand<input name="brand" /></label>
            <label className="wide">Description<textarea name="description" /></label>
            <button type="submit">Create draft</button>
          </form>
          <h2>Catalog</h2>
          {products.map((product) => (
            <article key={product.id} className="product-row">
              <div><strong>{product.name}</strong><p>{product.slug} / {product.product_type} / {product.status}</p></div>
              <form onSubmit={(event) => void createVariant(event, product.id)} className="variant-form">
                <input name="sku" aria-label="SKU" placeholder="SKU" required />
                <input name="title" aria-label="Variant title" placeholder="Variant title" />
                <input name="currency" aria-label="Currency" defaultValue="USD" maxLength={3} required />
                <input name="amount_minor" aria-label="Price in minor units" type="number" min={0} required placeholder="Price minor units" />
                <input name="compare_at_minor" aria-label="Compare-at price" type="number" min={0} placeholder="Compare at" />
                <input name="weight_grams" aria-label="Weight grams" type="number" min={0} placeholder="Weight g" />
                <label><input name="requires_shipping" type="checkbox" defaultChecked /> Shipping</label>
                <label><input name="is_default" type="checkbox" /> Default</label>
                <button type="submit">Add variant</button>
              </form>
            </article>
          ))}
        </section>
      )}

      {tab === "inventory" && (
        <section>
          <h2>Inventory adjustment</h2>
          <form onSubmit={createLocation} className="grid-form">
            <label>Location name<input name="location_name" required /></label>
            <label>Location code<input name="location_code" required pattern="[A-Za-z0-9-]+" /></label>
            <button type="submit">Create location</button>
          </form>
          {locations.length > 0 && (
            <ul>{locations.map((location) => <li key={location.id}><strong>{location.name}</strong> — {location.code} ({location.id})</li>)}</ul>
          )}
          <form onSubmit={adjustInventory} className="grid-form">
            <label>Location ID<input name="location_id" required /></label>
            <label>Variant ID<input name="variant_id" required /></label>
            <label>Quantity delta<input name="quantity_delta" type="number" required /></label>
            <label>Reason<select name="reason"><option>receipt</option><option>sale</option><option>return</option><option>adjustment</option><option>reservation</option><option>release</option></select></label>
            <button type="submit">Apply adjustment</button>
          </form>
        </section>
      )}

      {tab === "discounts" && (
        <section>
          <h2>Coupon & discount engine</h2>
          <form onSubmit={createDiscount} className="grid-form">
            <label>Code<input name="code" required pattern="[A-Za-z0-9_-]+" /></label>
            <label>Type<select name="discount_type"><option value="percentage">Percentage</option><option value="fixed_amount">Fixed minor amount</option></select></label>
            <label>Value<input name="value" type="number" min="0.0001" step="0.0001" required /></label>
            <label>Currency<input name="currency" maxLength={3} /></label>
            <label>Minimum subtotal<input name="minimum_subtotal_minor" type="number" min={0} defaultValue={0} /></label>
            <label>Usage limit<input name="usage_limit" type="number" min={1} /></label>
            <button type="submit">Create discount</button>
          </form>
          <ul>{discounts.map((discount) => <li key={discount.id}><strong>{discount.code}</strong> — {discount.discount_type} / {discount.value} / {discount.active ? "active" : "inactive"}</li>)}</ul>
        </section>
      )}

      {tab === "orders" && (
        <section>
          <h2>Orders</h2>
          {orders.map((order) => (
            <article key={order.id} className="order-row">
              <div><strong>{order.order_number}</strong><p>{order.currency} {(order.total_minor / 100).toFixed(2)} · {order.status} · {order.payment_status}</p></div>
              <select aria-label={`Status for ${order.order_number}`} defaultValue={order.status} onChange={(event) => void updateOrder(order.id, event.target.value)}>
                <option>pending</option><option>confirmed</option><option>processing</option><option>partially_fulfilled</option><option>fulfilled</option><option>cancelled</option><option>refunded</option>
              </select>
              <div className="order-actions">
                <button type="button" onClick={() => void viewInvoice(order.id)}>Invoice</button>
                <button type="button" onClick={() => void refundOrder(order.id)}>Refund</button>
                <button type="button" onClick={() => void createShipment(order.id)}>Ship</button>
              </div>
            </article>
          ))}
        </section>
      )}

      <style jsx>{`
        .store-admin { max-width:1120px; margin:0 auto; padding:24px; font-family:Inter,system-ui,sans-serif; }
        header { display:flex; align-items:center; justify-content:space-between; }
        .tabs { display:flex; gap:8px; margin-bottom:20px; }
        button, input, select, textarea { box-sizing:border-box; padding:8px; }
        .tabs button.active { background:#1d4ed8; color:white; }
        .grid-form { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; }
        .grid-form label { display:grid; gap:5px; }
        .wide { grid-column:1/-1; }
        .product-row,.order-row { display:flex; justify-content:space-between; gap:16px; border:1px solid #dbe2ea; border-radius:10px; padding:12px; margin:10px 0; }
        .variant-form { display:grid; grid-template-columns:repeat(3,minmax(120px,1fr)); gap:8px; max-width:720px; }
        @media(max-width:760px){ .grid-form,.variant-form{grid-template-columns:1fr}.product-row,.order-row{display:grid} }
      `}</style>
    </main>
  );
}
