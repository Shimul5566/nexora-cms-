import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import VisualBuilder from "@/components/VisualBuilder";

export const dynamic = "force-dynamic";

export default async function BuilderPage() {
  const token = (await cookies()).get("nexora_session")?.value;
  if (!token) redirect("/login");
  return <VisualBuilder />;
}
