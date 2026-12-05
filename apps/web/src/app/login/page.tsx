import AuthForm from "@/components/AuthForm";

export default function LoginPage() {
  return (
    <main>
      <h1>Sign in to Nexora</h1>
      <AuthForm mode="login" />
    </main>
  );
}
