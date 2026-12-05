import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import SignOutButton from "@/components/SignOutButton";

type SessionResponse = {
  user: { id: string; email: string; display_name: string };
  tenant_id: string;
};

type TenantResponse = {
  tenant: { id: string; name: string; slug: string; status: string };
};

export const dynamic = "force-dynamic";

export default async function DashboardPage() {
  const token = (await cookies()).get("nexora_session")?.value;
  if (!token) redirect("/login");

  const apiUrl = process.env.API_INTERNAL_URL ?? "http://localhost:8000/api";
  const headers = { Authorization: `Bearer ${token}`, Accept: "application/json" };
  const [sessionResponse, tenantResponse] = await Promise.all([
    fetch(`${apiUrl}/auth/me`, { headers, cache: "no-store" }),
    fetch(`${apiUrl}/tenant`, { headers, cache: "no-store" }),
  ]);

  if (sessionResponse.status === 401 || tenantResponse.status === 401) redirect("/login");
  if (!sessionResponse.ok || !tenantResponse.ok) {
    throw new Error("Unable to load the authenticated workspace.");
  }

  const session = (await sessionResponse.json()) as SessionResponse;
  const { tenant } = (await tenantResponse.json()) as TenantResponse;

  return (
    <main>
      <h1>{tenant.name}</h1>
      <p>Workspace: {tenant.slug}</p>
      <p>Signed in as {session.user.display_name} ({session.user.email})</p>
      <SignOutButton />
      <p>
        <a href="/dashboard/builder">Open Visual Page Builder</a>
      </p>
      <p>
        <a href="/dashboard/store">Open Commerce Administration</a>
      </p>
      <p>
        <a href="/dashboard/cms">Open Content Management</a>
      </p>
      <p>
        <a href="/dashboard/media">Open Media Library</a>
      </p>
      <p>
        <a href="/dashboard/seo">Open SEO & AI Optimization</a>
      </p>
      <p>
        <a href="/dashboard/ai-builder">Open AI Website Builder</a>
      </p>
      <p>
        <a href="/dashboard/plugins">Open Plugin & Extension Manager</a>
      </p>
      <p>
        <a href="/dashboard/seo">Open SEO & AI Optimization</a>
      </p>
    </main>
  );
}
