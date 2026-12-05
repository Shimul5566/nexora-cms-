"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";

const navigation = [
  { label: "Overview", href: "/dashboard", icon: "▦" },
  { label: "Pages & Posts", href: "/dashboard/cms", icon: "▤" },
  { label: "Visual Builder", href: "/dashboard/builder", icon: "✳" },
  { label: "Products & Orders", href: "/dashboard/store", icon: "▣" },
  { label: "AI Site Generator", href: "/dashboard/ai-builder", icon: "✧" },
  { label: "SEO / GEO / LLMO", href: "/dashboard/seo", icon: "⌕" },
];

export default function DashboardShell({ children }: { children: ReactNode }) {
  const pathname = usePathname();
  const [collapsed, setCollapsed] = useState(false);
  const [theme, setTheme] = useState<"light" | "dark">("light");

  useEffect(() => {
    setCollapsed(window.localStorage.getItem("nexora-sidebar-collapsed") === "true");
    const savedTheme = window.localStorage.getItem("nexora-theme");
    const nextTheme = savedTheme === "dark" ? "dark" : "light";
    setTheme(nextTheme);
    document.documentElement.dataset.theme = nextTheme;
  }, []);

  function toggleTheme() {
    const nextTheme = theme === "light" ? "dark" : "light";
    setTheme(nextTheme);
    document.documentElement.dataset.theme = nextTheme;
    window.localStorage.setItem("nexora-theme", nextTheme);
  }

  function toggleSidebar() {
    const nextCollapsed = !collapsed;
    setCollapsed(nextCollapsed);
    window.localStorage.setItem("nexora-sidebar-collapsed", String(nextCollapsed));
  }

  return (
    <div className="workspace-shell">
      <aside className={`workspace-sidebar${collapsed ? " collapsed" : ""}`}>
        <div className="workspace-brand-row">
          <Link className="brand-lockup" href="/dashboard" aria-label="Nexora dashboard">
            <span className="brand-mark">n</span><span>Nexora</span>
          </Link>
        </div>
        <p className="workspace-label">WORKSPACE</p>
        <nav className="workspace-nav" aria-label="Workspace navigation">
          {navigation.map((item) => {
            const active = item.href === "/dashboard" ? pathname === item.href : pathname.startsWith(item.href);
            return (
              <Link className={active ? "active" : ""} href={item.href} key={item.href} title={collapsed ? item.label : undefined}>
                <span className="nav-icon" aria-hidden="true">{item.icon}</span><span>{item.label}</span>
              </Link>
            );
          })}
        </nav>
        <div className="workspace-bottom">
          <p className="workspace-label">PREFERENCES</p>
          <nav className="workspace-nav" aria-label="Preferences">
            <Link className={pathname.startsWith("/dashboard/settings") ? "active" : ""} href="/dashboard/settings" title={collapsed ? "Settings" : undefined}>
              <span className="nav-icon" aria-hidden="true">⚙</span><span>Settings</span>
            </Link>
          </nav>
          <div className="upgrade-card sidebar-bottom-copy">
            <strong>Make more with Nexora</strong>
            <p>Unlock powerful tools to help your business grow.</p>
            <Link href="/dashboard/settings">Explore plans <span aria-hidden="true">→</span></Link>
          </div>
          <div className="workspace-user">
            <span className="user-avatar">JD</span>
            <span className="sidebar-bottom-copy"><strong>Jordan Davis</strong><small>Workspace owner</small></span>
          </div>
        </div>
      </aside>

      <div className="workspace-main">
        <header className="workspace-topbar">
          <div className="topbar-left">
            <button type="button" className="sidebar-toggle" onClick={toggleSidebar} aria-label={collapsed ? "Expand sidebar" : "Collapse sidebar"}>{collapsed ? "☰" : "☷"}</button>
            <div className="workspace-breadcrumb">Workspace <span> / </span> <strong>{pathname === "/dashboard" ? "Overview" : navigation.find((item) => item.href === pathname)?.label ?? "Workspace"}</strong></div>
          </div>
          <div className="topbar-actions">
            <div className="workspace-search"><span aria-hidden="true">⌕</span><span>Search anything...</span><span className="search-shortcut">⌘ K</span></div>
            <button type="button" className="topbar-button" aria-label={`Switch to ${theme === "light" ? "dark" : "light"} mode`} onClick={toggleTheme}>{theme === "light" ? "☾" : "☀"}</button>
            <button type="button" className="topbar-button" aria-label="Notifications">♧</button>
            <span className="user-avatar">JD</span>
          </div>
        </header>
        <div className="workspace-content">{children}</div>
      </div>
    </div>
  );
}
