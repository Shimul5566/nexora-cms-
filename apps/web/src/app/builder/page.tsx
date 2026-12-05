import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import VisualBuilder from "@/components/VisualBuilder";

export const dynamic = "force-dynamic";

export default async function BuilderPreviewPage() {
  if (process.env.NODE_ENV !== "development" && !(await cookies()).get("nexora_session")?.value) {
    redirect("/login");
  }
  return <VisualBuilder />;
}
