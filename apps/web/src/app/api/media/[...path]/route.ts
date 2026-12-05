import { cookies } from "next/headers";
import { NextResponse } from "next/server";

export const runtime = "nodejs";

async function forward(request: Request, path: string[]) {
  const token = (await cookies()).get("nexora_session")?.value;
  if (!token) return NextResponse.json({ message: "Authentication required." }, { status: 401 });
  const apiUrl = process.env.API_INTERNAL_URL ?? "http://localhost:8000/api";
  let body: BodyInit | undefined;
  if (request.method !== "GET" && request.method !== "HEAD") body = await request.arrayBuffer();
  try {
    const upstream = await fetch(`${apiUrl}/media/${path.join("/")}`, {
      method: request.method,
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${token}`,
        ...(request.headers.get("content-type")
          ? { "Content-Type": request.headers.get("content-type") as string }
          : {}),
      },
      body,
      cache: "no-store",
    });
    if (path[0] === "files" && upstream.ok && upstream.headers.get("content-type")) {
      return new NextResponse(await upstream.arrayBuffer(), {
        status: upstream.status,
        headers: { "Content-Type": upstream.headers.get("content-type") ?? "application/octet-stream" },
      });
    }
    const text = await upstream.text();
    let result: unknown = {};
    if (text) {
      try { result = JSON.parse(text); } catch {
        return NextResponse.json({ message: "Media API returned an invalid response." }, { status: 502 });
      }
    }
    return NextResponse.json(result, { status: upstream.status });
  } catch (error) {
    console.error("Media API request failed.", error);
    return NextResponse.json({ message: "Media service is unavailable." }, { status: 502 });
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
export async function DELETE(request: Request, context: { params: Promise<{ path: string[] }> }) {
  return forward(request, (await context.params).path);
}
