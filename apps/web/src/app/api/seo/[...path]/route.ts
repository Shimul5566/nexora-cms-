import { cookies } from "next/headers";
import { NextResponse } from "next/server";

export const runtime = "nodejs";

async function forward(request: Request, path: string[]) {
  const publicPaths = new Set(["sitemap.xml", "robots.txt", "llms.txt"]);
  const isPublic = publicPaths.has(path.join("/")) ||
    path[0] === "metadata" ||
    path[0] === "redirect";
  const token = (await cookies()).get("nexora_session")?.value;
  if (!token && !isPublic) return NextResponse.json({ message: "Authentication required." }, { status: 401 });
  const apiUrl = process.env.API_INTERNAL_URL ?? "http://localhost:8000/api";
  let body: string | undefined;
  if (request.method !== "GET" && request.method !== "HEAD") body = await request.text();
  try {
    const upstream = await fetch(`${apiUrl}/seo/${path.join("/")}`, {
      method: request.method,
      headers: {
        Accept: "application/json",
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...(isPublic ? { "X-Nexora-Tenant": process.env.NEXT_PUBLIC_TENANT_SLUG ?? "nexora" } : {}),
        ...(body ? { "Content-Type": "application/json" } : {}),
      },
      body,
      cache: "no-store",
    });
    const text = await upstream.text();
    if (isPublic) {
      const contentType = upstream.headers.get("content-type");
      if (contentType?.includes("xml") || contentType?.includes("text/plain")) {
        return new NextResponse(text, {
          status: upstream.status,
          headers: { "Content-Type": contentType },
        });
      }
    }
    let result: unknown = {};
    if (text) {
      try {
        result = JSON.parse(text);
      } catch {
        return NextResponse.json({ message: "SEO API returned an invalid response." }, { status: 502 });
      }
    }
    return NextResponse.json(result, { status: upstream.status });
  } catch (error) {
    console.error("SEO API request failed.", error);
    return NextResponse.json({ message: "SEO service is unavailable." }, { status: 502 });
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
export async function DELETE(request: Request, context: { params: Promise<{ path: string[] }> }) {
  return forward(request, (await context.params).path);
}
