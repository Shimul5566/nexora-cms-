import { cookies } from "next/headers";
import { NextResponse } from "next/server";

export const runtime = "nodejs";

export async function POST() {
  const cookieStore = await cookies();
  const token = cookieStore.get("nexora_session")?.value;
  if (!token) return NextResponse.json({ message: "Signed out." });

  const apiUrl = process.env.API_INTERNAL_URL ?? "http://localhost:8000/api";
  let upstream: Response;
  try {
    upstream = await fetch(`${apiUrl}/auth/logout`, {
      method: "POST",
      headers: { Authorization: `Bearer ${token}`, Accept: "application/json" },
      cache: "no-store",
    });
  } catch (error) {
    console.error("Logout API request failed.", error);
    return NextResponse.json({ message: "Unable to revoke the session." }, { status: 502 });
  }

  if (!upstream.ok && upstream.status !== 401) {
    return NextResponse.json({ message: "Unable to revoke the session." }, { status: upstream.status });
  }

  const response = NextResponse.json({ message: "Signed out." });
  response.cookies.set("nexora_session", "", {
    httpOnly: true,
    secure: process.env.NODE_ENV === "production",
    sameSite: "strict",
    path: "/",
    maxAge: 0,
  });
  return response;
}
