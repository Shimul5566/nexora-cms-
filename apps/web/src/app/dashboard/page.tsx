import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import DashboardOverview from "@/components/DashboardOverview";

export const dynamic = "force-dynamic";

type SessionResponse = {
  user: { id: string; email: string; display_name: string };
  tenant_id: string;
};

type TenantResponse = {
  tenant: { id: string; name: string; slug: string; status: string };
};

export default async function DashboardPage() {
  if (process.env.NODE_ENV === "development") {
    return <DashboardOverview />;
  }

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
  return <DashboardOverview workspaceName={tenant.name || session.user.display_name} />;
}
