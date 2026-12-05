import Link from "next/link";

export default function HomePage() {
  return (
    <main>
      <h1>Nexora</h1>
      <p>Your content and commerce workspace.</p>
      <nav aria-label="Account">
        <Link href="/login">Sign in</Link>{" | "}
        <Link href="/register">Create a workspace</Link>
      </nav>
    </main>
  );
}
