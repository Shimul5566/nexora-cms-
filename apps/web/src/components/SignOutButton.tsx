"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

export default function SignOutButton() {
  const router = useRouter();
  const [error, setError] = useState("");

  async function signOut() {
    setError("");
    try {
      const response = await fetch("/api/auth/logout", { method: "POST" });
      if (!response.ok) {
        setError("Unable to end the session. Please retry.");
        return;
      }
      router.replace("/login");
      router.refresh();
    } catch {
      setError("Unable to reach the authentication service. Try again shortly.");
    }
  }

  return (
    <>
      {error && <p role="alert">{error}</p>}
      <button onClick={signOut}>Sign out</button>
    </>
  );
}
