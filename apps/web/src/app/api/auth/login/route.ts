import { NextResponse } from "next/server";

export const runtime = "nodejs";

export async function POST(request: Request) {
  let body: unknown;
  try {
    body = await request.json();
  } catch {
    return NextResponse.json({ message: "Request body must be valid JSON." }, { status: 400 });
  }

  return forwardAuth("/auth/login", body);
}

async function forwardAuth(path: string, body: unknown) {
  const apiUrl = process.env.API_INTERNAL_URL ?? "http://localhost:8000/api";
  let upstream: Response;
  try {
    upstream = await fetch(`${apiUrl}${path}`, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify(body),
      cache: "no-store",
    });
  } catch (error) {
    console.error("Authentication API request failed.", error);
    return NextResponse.json({ message: "Authentication service is unavailable." }, { status: 502 });
  }

  let result: Record<string, unknown>;
  try {
    result = (await upstream.json()) as Record<string, unknown>;
  } catch {
    return NextResponse.json({ message: "Authentication service returned an invalid response." }, { status: 502 });
  }

  const token = result.token;
  delete result.token;
  const response = NextResponse.json(result, { status: upstream.status });
  if (upstream.ok && typeof token === "string") {
    response.cookies.set("nexora_session", token, {
      httpOnly: true,
      secure: process.env.NODE_ENV === "production",
      sameSite: "strict",
      path: "/",
      maxAge: 60 * 60 * 24,
    });
  }
  return response;
}
