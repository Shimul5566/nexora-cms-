import { NextResponse } from "next/server";

export const runtime = "nodejs";

async function forward(request: Request, path: string[]) {
  const apiUrl = process.env.API_INTERNAL_URL ?? "http://localhost:8000/api";
  const tenant = process.env.NEXT_PUBLIC_TENANT_SLUG ?? "nexora";
  const method = request.method;
  let body: string | undefined;
  if (method !== "GET" && method !== "HEAD") {
    const contentType = request.headers.get("content-type") ?? "";
    if (contentType.includes("application/x-www-form-urlencoded")) {
      const form = await request.formData();
      body = JSON.stringify(Object.fromEntries(form.entries()));
    } else {
      body = await request.text();
    }
  }

  try {
    const upstream = await fetch(`${apiUrl}/store/${path.join("/")}`, {
      method,
      headers: {
        Accept: "application/json",
        "X-Nexora-Tenant": tenant,
        ...(body ? { "Content-Type": "application/json" } : {}),
        ...(request.headers.get("x-nexora-cart-id")
          ? { "X-Nexora-Cart-Id": request.headers.get("x-nexora-cart-id") as string }
          : {}),
        ...(request.headers.get("idempotency-key")
          ? { "Idempotency-Key": request.headers.get("idempotency-key") as string }
          : {}),
      },
      body,
      cache: "no-store",
    });
    const text = await upstream.text();
    let result: unknown = {};
    if (text) {
      try {
        result = JSON.parse(text);
      } catch {
        return NextResponse.json({ message: "Store API returned an invalid response." }, { status: 502 });
      }
    }
    const response = NextResponse.json(result, { status: upstream.status });
    const cartId = upstream.headers.get("x-nexora-cart-id");
    if (cartId) response.headers.set("X-Nexora-Cart-Id", cartId);
    return response;
  } catch (error) {
    console.error("Store API request failed.", error);
    return NextResponse.json({ message: "Store service is unavailable." }, { status: 502 });
  }
}

export async function GET(request: Request, context: { params: Promise<{ path: string[] }> }) {
  return forward(request, (await context.params).path);
}

export async function POST(request: Request, context: { params: Promise<{ path: string[] }> }) {
  return forward(request, (await context.params).path);
}

export async function PATCH(request: Request, context: { params: Promise<{ path: string[] }> }) {
  return forward(request, (await context.params).path);
}
