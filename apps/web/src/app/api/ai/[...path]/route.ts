import { cookies } from "next/headers";
import { NextResponse } from "next/server";

export const runtime = "nodejs";

export async function POST(request: Request, context: { params: Promise<{ path: string[] }> }) {
  const token = (await cookies()).get("nexora_session")?.value;
  if (!token) return NextResponse.json({ message: "Authentication required." }, { status: 401 });
  let body: unknown;
  try {
    body = await request.json();
  } catch {
    return NextResponse.json({ message: "Request body must be valid JSON." }, { status: 400 });
  }

  const aiUrl = process.env.AI_SERVICE_INTERNAL_URL ?? "http://localhost:3001";
  const path = (await context.params).path.join("/");
  try {
    const upstream = await fetch(`${aiUrl}/api/ai/${path}`, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify(body),
      cache: "no-store",
    });
    const text = await upstream.text();
    let result: unknown = {};
    if (text) result = JSON.parse(text);
    return NextResponse.json(result, { status: upstream.status });
  } catch (error) {
    console.error("AI service request failed.", error);
    return NextResponse.json({ message: "AI assistant service is unavailable." }, { status: 502 });
  }
}
