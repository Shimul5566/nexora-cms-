import { cookies } from "next/headers";
import { NextResponse } from "next/server";

export const runtime = "nodejs";

async function forward(request: Request, path: string[]) {
  const token = (await cookies()).get("nexora_session")?.value;
  if (!token) {
    return NextResponse.json({ message: "Authentication required." }, { status: 401 });
  }

  const apiUrl = process.env.API_INTERNAL_URL ?? "http://localhost:8000/api";
  const upstreamPath = path.join("/");
  let body: string | undefined;
  if (request.method !== "GET" && request.method !== "HEAD") {
    body = await request.text();
  }

  try {
    const upstream = await fetch(`${apiUrl}/builder/${upstreamPath}`, {
      method: request.method,
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${token}`,
        ...(body ? { "Content-Type": "application/json" } : {}),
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
        return NextResponse.json({ message: "Builder API returned an invalid response." }, { status: 502 });
      }
    }
    return NextResponse.json(result, { status: upstream.status });
  } catch (error) {
    console.error("Builder API request failed.", error);
    return NextResponse.json({ message: "Builder service is unavailable." }, { status: 502 });
  }
}

export async function GET(request: Request, context: { params: Promise<{ path: string[] }> }) {
  return forward(request, (await context.params).path);
}

export async function POST(request: Request, context: { params: Promise<{ path: string[] }> }) {
  return forward(request, (await context.params).path);
}

export async function PUT(request: Request, context: { params: Promise<{ path: string[] }> }) {
  return forward(request, (await context.params).path);
}

export async function PATCH(request: Request, context: { params: Promise<{ path: string[] }> }) {
  return forward(request, (await context.params).path);
}
